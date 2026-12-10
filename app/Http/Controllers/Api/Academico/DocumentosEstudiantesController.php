<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Api\Academico\Compartido\ControladorCrudInstitucional;
use App\Http\Solicitudes\Academico\DocumentoEstudianteSolicitud;
use App\Models\StudentDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Servicios\Academico\AlmacenArchivosServicio;

class DocumentosEstudiantesController extends ControladorCrudInstitucional
{
    protected const RECURSO = 'student-documents';

    protected const MODELO = StudentDocument::class;

    protected const RELACIONES = ['student:id,name,dni', 'attachment'];

    protected const COLUMNA_BUSQUEDA = 'type';

    public function store(DocumentoEstudianteSolicitud $request): JsonResponse
    {
        return $this->guardar($request, $request->validated());
    }

    public function update(DocumentoEstudianteSolicitud $request, int $id): JsonResponse
    {
        return $this->guardar($request, $request->validated(), $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->autorizarEscritura($request);
        $path = StudentDocument::findOrFail($id)->attachment?->path;
        $response = parent::destroy($request, $id);
        if ($path) {
            app(AlmacenArchivosServicio::class)->delete($path);
        }

        return $response;
    }
}
