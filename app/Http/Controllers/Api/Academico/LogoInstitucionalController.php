<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Servicios\Academico\AlmacenArchivosServicio;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LogoInstitucionalController extends Controller
{
    public function __construct(private AlmacenArchivosServicio $almacen) {}

    public function estado(): JsonResponse
    {
        $ruta = DB::table('school_settings')->where('id', 1)->value('logo_path');

        return response()->json(['logotipo' => $ruta ? hash('sha256', $ruta) : null]);
    }

    public function mostrar(): StreamedResponse
    {
        $ruta = DB::table('school_settings')->where('id', 1)->value('logo_path');
        abort_unless($ruta && $this->almacen->exists($ruta), 404);

        return $this->almacen->response($ruta, null, ['Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function guardar(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:max_width=2000,max_height=2000'],
        ]);
        $ruta = $this->almacen->store($request->file('file'), 'institucion');
        abort_unless($ruta, 503, 'No se pudo almacenar el logo.');
        try {
            $anterior = DB::transaction(function () use ($ruta) {
                $configuracion = DB::table('school_settings')->where('id', 1)->lockForUpdate()->first();
                abort_unless($configuracion, 422, 'Guarda primero los datos de la institución.');
                DB::table('school_settings')->where('id', 1)->update(['logo_path' => $ruta]);

                return $configuracion->logo_path;
            });
        } catch (\Throwable $exception) {
            $this->almacen->delete($ruta);
            throw $exception;
        }
        if ($anterior) {
            $this->almacen->delete($anterior);
        }

        return $this->estado();
    }
}
