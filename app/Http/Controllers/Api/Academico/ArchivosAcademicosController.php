<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Controller;
use App\Models\ArchivoAcademico;
use App\Models\StudentDocument;
use App\Models\User;
use App\Services\AcademicAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArchivosAcademicosController extends Controller
{
    public function __construct(private AcademicAccess $acceso) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'folder' => ['nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $consulta = $this->drive($request->user())->with('classroom:id,grade,section,year');
        $carpetas = (clone $consulta)->whereNotNull('folder')->distinct()->orderBy('folder')->pluck('folder');
        $consulta->when($filtros['folder'] ?? null, fn ($q, $folder) => $q->where('folder', $folder))
            ->when($filtros['q'] ?? null, fn ($q, $termino) => $q->where('title', 'ilike', '%'.$termino.'%'));

        $pagina = $consulta->latest('id')->paginate($filtros['per_page'] ?? 30);
        $usuario = $request->user();
        $pagina->through(fn (ArchivoAcademico $item) => $item->toArray() + [
            'can_manage' => $usuario->accessScope() === 'admin' || $item->uploaded_by === $usuario->id,
        ]);

        return response()->json($pagina->toArray() + ['folders' => $carpetas]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->metadatos($request);
        $request->validate(['file' => $this->reglasArchivo()]);
        $this->destino($request->user(), $datos);
        $archivo = $this->guardar($request->file('file'), $datos + ['uploaded_by' => $request->user()->id]);

        return response()->json(['data' => $archivo], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $archivo = $this->drive($request->user())->findOrFail($id);
        $this->autorizarEdicion($request->user(), $archivo);
        $datos = $this->metadatos($request);
        $this->destino($request->user(), $datos);
        $archivo->update($datos);

        return response()->json(['data' => $archivo]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $archivo = $this->drive($request->user())->findOrFail($id);
        $this->autorizarEdicion($request->user(), $archivo);
        $archivo->delete();
        Storage::disk('local')->delete($archivo->path);

        return response()->json(['message' => 'Archivo eliminado.']);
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
        $ruta = $file->store('archivos-academicos', 'local');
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
                DB::afterCommit(fn () => Storage::disk('local')->delete($rutaAnterior));
            }

            return $archivo;
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($ruta);
            throw $exception;
        }
    }

    private function entregar(Request $request, ArchivoAcademico $archivo): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($archivo->path), 404);
        $vistaPrevia = $request->boolean('preview') && in_array($archivo->mime, ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'text/plain'], true);

        return Storage::disk('local')->response($archivo->path, $archivo->filename, [
            'Content-Type' => $archivo->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ], $vistaPrevia ? 'inline' : 'attachment');
    }
}
