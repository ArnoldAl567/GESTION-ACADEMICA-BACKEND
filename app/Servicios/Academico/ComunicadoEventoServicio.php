<?php

namespace App\Servicios\Academico;

use App\Models\AcademicEvent;
use App\Models\Communication;
use Illuminate\Support\Facades\DB;

class ComunicadoEventoServicio
{
    public function sincronizar(AcademicEvent $evento, int $autorId): void
    {
        $comunicado = Communication::firstOrNew(['academic_event_id' => $evento->id]);
        $cambio = $comunicado->exists;
        $comunicado->fill([
            'type' => 'Comunicado',
            'subject' => $evento->title,
            'body' => implode("\n", array_filter([
                'Calendario y eventos · '.$evento->type,
                'Estado: '.$evento->status,
                'Inicio: '.$evento->starts_at->format('d/m/Y H:i'),
                $evento->ends_at ? 'Fin: '.$evento->ends_at->format('d/m/Y H:i') : null,
                'Dirigido a toda la comunidad educativa.',
                $evento->description,
            ])),
            'audience' => 'all',
            'classroom_id' => null,
            'author_id' => $comunicado->author_id ?? $autorId,
            'draft' => false,
        ]);
        // Las modificaciones vuelven a mostrarse sin leer, incluso si el aviso se archivó.
        if (! $comunicado->exists || $comunicado->isDirty()) {
            $comunicado->published_at = now();
            $comunicado->save();
            if ($cambio) {
                DB::table('communication_user')->where('communication_id', $comunicado->id)
                    ->update(['read_at' => null, 'archived' => false]);
            }
        }
    }
}
