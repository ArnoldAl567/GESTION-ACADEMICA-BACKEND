<?php

namespace App\Http\Solicitudes\Academico;

use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use Illuminate\Validation\ValidationException;

class EventoAcademicoSolicitud extends SolicitudAcademica
{
    protected function prepareForValidation(): void
    {
        // La edición conserva el año del evento para no trasladar su historial.
        $yearId = $this->route('id')
            ? AcademicEvent::findOrFail($this->route('id'))->academic_year_id
            : AcademicYear::where('status', 'Activo')->value('id');
        if (! $yearId) {
            throw ValidationException::withMessages(['academic_year_id' => 'Activa un año académico antes de registrar eventos.']);
        }
        $this->merge(['academic_year_id' => $yearId, 'classroom_id' => null]);
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'classroom_id' => ['nullable', 'exists:classrooms,id'],
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', 'in:Evaluación,Reunión,Feriado,Actividad escolar,Fecha importante'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'description' => ['nullable', 'string', 'max:4000'],
            'status' => ['required', 'in:Programado,Realizado,Cancelado'],
        ];
    }
}
