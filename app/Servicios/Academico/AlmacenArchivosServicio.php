<?php

namespace App\Servicios\Academico;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AlmacenArchivosServicio
{
    private array $descargas = [];

    public function store(UploadedFile $file, string $directorio): string|false
    {
        if (! $this->nube()) {
            return $file->store($directorio, 'local');
        }
        $ruta = $directorio.'/'.Str::uuid().'.'.$file->extension();
        $this->ejecutar('put', $ruta, $file->getRealPath(), $file->getMimeType());

        return $ruta;
    }

    public function delete(string $ruta): bool
    {
        if (! $this->nube()) {
            return Storage::disk('local')->delete($ruta);
        }
        $this->ejecutar('delete', $ruta);
        return true;
    }

    public function exists(string $ruta): bool
    {
        return $this->nube() ? $this->descargar($ruta) !== null : Storage::disk('local')->exists($ruta);
    }

    public function path(string $ruta): string
    {
        if (! $this->nube()) {
            return Storage::disk('local')->path($ruta);
        }
        $archivo = $this->descargar($ruta);
        abort_unless($archivo, 404);

        return $archivo;
    }

    public function response(string $ruta, ?string $nombre = null, array $headers = [], string $disposicion = 'inline'): StreamedResponse
    {
        if (! $this->nube()) {
            return Storage::disk('local')->response($ruta, $nombre, $headers, $disposicion);
        }
        $archivo = $this->path($ruta);
        $headers['Content-Type'] ??= File::mimeType($archivo) ?: 'application/octet-stream';

        return response()->streamDownload(function () use ($archivo) {
            $stream = fopen($archivo, 'rb');
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $nombre ?? basename($ruta), $headers, $disposicion);
    }

    private function nube(): bool
    {
        return config('archivos.driver') === 'vercel-blob';
    }

    private function descargar(string $ruta): ?string
    {
        if (array_key_exists($ruta, $this->descargas)) {
            return $this->descargas[$ruta];
        }
        $directorio = storage_path('framework/cache/academic-blobs');
        File::ensureDirectoryExists($directorio, 0700);
        $temporal = $directorio.'/'.Str::uuid();
        try {
            $resultado = $this->ejecutar('get', $ruta, $temporal);
            if (! ($resultado['found'] ?? false)) {
                return $this->descargas[$ruta] = null;
            }
            register_shutdown_function(fn () => File::delete($temporal));

            return $this->descargas[$ruta] = $temporal;
        } catch (\Throwable $exception) {
            File::delete($temporal);
            throw $exception;
        }
    }

    private function ejecutar(string $operacion, string $ruta, ?string $archivo = null, ?string $mime = null): array
    {
        $argumentos = [config('archivos.node'), base_path('scripts/blob-storage.mjs'), $operacion, $ruta];
        if ($archivo !== null) {
            $argumentos[] = $archivo;
        }
        if ($mime !== null) {
            $argumentos[] = $mime;
        }
        $resultado = Process::timeout(60)->env(['BLOB_READ_WRITE_TOKEN' => config('archivos.blob_token')])->run($argumentos);
        abort_unless($resultado->successful(), 503, 'El almacenamiento de documentos no está disponible. Inténtalo de nuevo.');

        return json_decode($resultado->output(), true, 512, JSON_THROW_ON_ERROR);
    }
}
