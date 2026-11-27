<?php

namespace App\Http\Solicitudes\Academico;

class ActividadAprendizajeSolicitud extends SolicitudAcademica
{
    public function rules(): array
    {
        return [
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'academic_period_id' => ['required', 'integer', 'exists:academic_periods,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'type' => ['required', 'in:Planificación,Tarea,Actividad,Material'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:8000'],
            'materials' => ['nullable', 'string', 'max:4000'],
            'visible_to_families' => ['sometimes', 'boolean'],
            'scheduled_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:scheduled_on'],
            'status' => ['required', 'in:Planificada,En curso,Completada,Cancelada'],
        ];
    }
}
