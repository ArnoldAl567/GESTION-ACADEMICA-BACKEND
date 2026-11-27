<?php

namespace App\Http\Solicitudes\Academico;

class ObservacionEstudianteSolicitud extends SolicitudAcademica
{
    public function rules(): array
    {
        return [
            'enrollment_id' => ['required', 'exists:enrollments,id'],
            'academic_period_id' => ['required', 'exists:academic_periods,id'],
            'type' => ['required', 'in:Académica,Conductual,Tutoría,Reconocimiento,Incidencia,Falta'],
            'observation' => ['required', 'string', 'max:4000'],
            'observed_on' => ['required', 'date'],
            'action_taken' => ['nullable', 'string', 'max:4000'],
            'visible_to_families' => ['sometimes', 'boolean'],
            'follow_up_on' => ['nullable', 'date', 'after_or_equal:observed_on'],
            'status' => ['sometimes', 'required', 'in:Registrado,En seguimiento,Resuelto'],
        ];
    }
}
