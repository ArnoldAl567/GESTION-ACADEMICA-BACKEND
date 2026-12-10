<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Controller;
use App\Models\ArchivoAcademico;
use App\Models\CarpetaAcademica;
use App\Models\StudentDocument;
use App\Models\User;
use App\Services\AcademicAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use App\Servicios\Academico\AlmacenArchivosServicio;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArchivosAcademicosController extends Controller
{
    public function __construct(private AcademicAccess $acceso, private AlmacenArchivosServicio $almacen) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'folder' => ['nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $consulta = $this->drive($request->user())->with('classroom:id,grade,section,year');
        $carpetas = (clone $consulta)->whereNotNull('folder')->distinct()->orderBy('folder')->pluck('folder');
        $alcancesCarpetas = collect();
        $usuario = $request->user();
        if ($usuario->accessScope() !== 'padre') {
            $alcancesCarpetas = $this->carpetasVisibles($usuario)->get(['id', 'name', 'classroom_id', 'created_by'])
                ->map(fn (CarpetaAcademica $carpeta) => $carpeta->toArray() + [
                    'can_manage' => $this->puedeAdministrarCarpeta($usuario, $carpeta),
                ]);
            $carpetas = $carpetas->merge($alcancesCarpetas->pluck('name'))->unique()->sort()->values();
        }
        $consulta->when($filtros['folder'] ?? null, fn ($q, $folder) => $q->where('folder', $folder))
            ->when($filtros['q'] ?? null, fn ($q, $termino) => $q->where('title', 'ilike', '%'.$termino.'%'));

        $pagina = $consulta->latest('id')->paginate($filtros['per_page'] ?? 30);
        $pagina->through(fn (ArchivoAcademico $item) => $item->toArray() + [
            'can_manage' => $usuario->accessScope() === 'admin' || $item->uploaded_by === $usuario->id,
        ]);

        return response()->json($pagina->toArray() + ['folders' => $carpetas, 'folder_scopes' => $alcancesCarpetas]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->metadatos($request);
        $request->validate(['file' => $this->reglasArchivo()]);
        $this->destino($request->user(), $datos);
        $archivo = DB::transaction(function () use ($request, $datos) {
            $this->registrarCarpetaDeArchivo($request->user(), $datos);

            return $this->guardar($request->file('file'), $datos + ['uploaded_by' => $request->user()->id]);
        });

        return response()->json(['data' => $archivo], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $archivo = $this->drive($request->user())->findOrFail($id);
        $this->autorizarEdicion($request->user(), $archivo);
        $datos = $this->metadatos($request);
        $this->destino($request->user(), $datos);
        DB::transaction(function () use ($request, $datos, $archivo) {
            $this->registrarCarpetaDeArchivo($request->user(), $datos);
            $archivo->update($datos);
        });

        return response()->json(['data' => $archivo]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $archivo = $this->drive($request->user())->findOrFail($id);
        $this->autorizarEdicion($request->user(), $archivo);
        $archivo->delete();
        $this->almacen->delete($archivo->path);

        return response()->json(['message' => 'Archivo eliminado.']);
    }

    public function crearCarpeta(Request $request): JsonResponse
    {
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:120', 'not_regex:/[\\\\\/\x00-\x1F]/u', 'not_in:.,..'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
        ], ['name.required' => 'Escribe el nombre de la carpeta.', 'name.not_regex' => 'El nombre no puede contener barras ni caracteres de control.']);
        $datos += ['classroom_id' => null];
        $this->destino($request->user(), $datos);
        try {
            $carpeta = DB::transaction(fn () => CarpetaAcademica::create($datos + ['created_by' => $request->user()->id]));
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['name' => 'Ya existe una carpeta con ese nombre en este alcance.']);
        }

        return response()->json(['data' => $carpeta, 'message' => 'Carpeta creada.'], 201);
    }

    public function eliminarCarpeta(Request $request, int $id): JsonResponse
    {
        $usuario = $request->user();
        $this->acceso->staff($usuario);

        DB::transaction(function () use ($usuario, $id) {
            $carpeta = $this->carpetasVisibles($usuario)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($this->puedeAdministrarCarpeta($usuario, $carpeta), 403);

            $contieneArchivos = ArchivoAcademico::whereNull('student_document_id')
                ->where('folder', $carpeta->name)
                ->where('classroom_id', $carpeta->classroom_id)
                ->exists();
            abort_if($contieneArchivos, 409, 'La carpeta contiene archivos. Muévelos o retíralos antes de eliminarla.');
            $carpeta->delete();
        });

        return response()->json(['message' => 'Carpeta eliminada.']);
    }

    private function carpetasVisibles(User $usuario): Builder
    {
        $consulta = CarpetaAcademica::query();
        if ($usuario->accessScope() === 'docente') {
            $consulta->where(fn (Builder $aulas) => $aulas->whereNull('classroom_id')
                ->orWhereIn('classroom_id', $this->acceso->classroomIds($usuario)));
        }

        return $consulta;
    }

    private function puedeAdministrarCarpeta(User $usuario, CarpetaAcademica $carpeta): bool
    {
        return $usuario->accessScope() === 'admin'
            || ($carpeta->classroom_id !== null && $carpeta->created_by === $usuario->id);
    }

    private function registrarCarpetaDeArchivo(User $usuario, array $datos): void
    {
        if (! empty($datos['folder'])) {
            CarpetaAcademica::lockForUpdate()->firstOrCreate(
                ['name' => $datos['folder'], 'classroom_id' => $datos['classroom_id']],
                ['created_by' => $usuario->id],
            );
        }
    }

    public function archivoDrive(Request $request, int $id): StreamedResponse
    {
        return $this->entregar($request, $this->drive($request->user())->findOrFail($id));
    }

    public function adjuntarFicha(Request $request, int $id): JsonResponse
    {
        $this->acceso->admin($request->user());
        $request->validate(['file' => $this->reglasArchivo()]);
        $archivo = DB::transaction(function () use ($request, $id) {
            $documento = $this->documento($request->user(), $id)->lockForUpdate()->firstOrFail();
            $anterior = ArchivoAcademico::where('student_document_id', $id)->first();
            $nuevo = $this->guardar($request->file('file'), [
                'title' => $documento->type,
                'student_document_id' => $id,
                'uploaded_by' => $request->user()->id,
            ], $anterior);

            return $nuevo;
        });

        return response()->json(['data' => $archivo], 201);
    }

    public function archivoFicha(Request $request, int $id): StreamedResponse
    {
        $this->documento($request->user(), $id)->firstOrFail();

        return $this->entregar($request, ArchivoAcademico::where('student_document_id', $id)->firstOrFail());
    }

    private function drive(User $usuario): Builder
    {
        $consulta = ArchivoAcademico::whereNull('student_document_id');
        if ($usuario->accessScope() === 'padre') {
            $aulas = $this->acceso->enrollments($usuario)->where('status', 'Activo')->select('classroom_id');

            return $consulta->where('visible_to_families', true)
                ->where(fn ($q) => $q->whereNull('classroom_id')->orWhereIn('classroom_id', $aulas));
        }
        if ($usuario->accessScope() === 'docente') {
            $consulta->where(fn ($q) => $q->whereNull('classroom_id')->orWhereIn('classroom_id', $this->acceso->classroomIds($usuario)));
        }

        return $consulta;
    }

    private function documento(User $usuario, int $id): Builder
    {
        return StudentDocument::whereKey($id)->whereIn('student_id', $this->acceso->students($usuario)->select('students.id'));
    }

    private function reglasArchivo(): array
    {
        return ['required', 'file', 'max:2048', 'mimes:pdf,png,jpg,jpeg,webp,txt,docx,xlsx,pptx', 'extensions:pdf,png,jpg,jpeg,webp,txt,docx,xlsx,pptx'];
    }

    private function metadatos(Request $request): array
    {
        $datos = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'folder' => ['nullable', 'string', 'max:120'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'visible_to_families' => ['required', 'boolean'],
        ]);

        return $datos + ['folder' => null, 'classroom_id' => null];
    }

    private function destino(User $usuario, array $datos): void
    {
        $this->acceso->staff($usuario);
        if ($usuario->accessScope() === 'docente') {
            abort_unless($datos['classroom_id'], 422, 'Selecciona un aula para compartir el archivo.');
            $this->acceso->classroom($usuario, (int) $datos['classroom_id']);
        }
    }

    private function autorizarEdicion(User $usuario, ArchivoAcademico $archivo): void
    {
        abort_unless($usuario->accessScope() === 'admin' || $archivo->uploaded_by === $usuario->id, 403);
    }

    private function guardar(UploadedFile $file, array $datos, ?ArchivoAcademico $anterior = null): ArchivoAcademico
    {
        $ruta = $this->almacen->store($file, 'archivos-academicos');
        abort_unless($ruta, 503, 'No se pudo almacenar el archivo.');
        $rutaAnterior = $anterior?->path;
        try {
            $archivo = $anterior ?? new ArchivoAcademico;
            $archivo->fill($datos + [
                'filename' => mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?: 'archivo', 0, 250),
                'path' => $ruta,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ])->save();
            if ($rutaAnterior) {
                DB::afterCommit(fn () => $this->almacen->delete($rutaAnterior));
            }

            return $archivo;
        } catch (\Throwable $exception) {
            $this->almacen->delete($ruta);
            throw $exception;
        }
    }

    private function entregar(Request $request, ArchivoAcademico $archivo): StreamedResponse
    {
        abort_unless($this->almacen->exists($archivo->path), 404);
        $vistaPrevia = $request->boolean('preview') && in_array($archivo->mime, ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'text/plain'], true);

        return $this->almacen->response($archivo->path, $archivo->filename, [
            'Content-Type' => $archivo->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ], $vistaPrevia ? 'inline' : 'attachment');
    }
}
