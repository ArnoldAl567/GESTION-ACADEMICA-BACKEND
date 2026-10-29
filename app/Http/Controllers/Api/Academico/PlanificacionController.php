<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Api\Academico\Compartido\ControladorCrudInstitucional;
use App\Http\Solicitudes\Academico\ActividadAprendizajeSolicitud;
use App\Models\AcademicPeriod;
use App\Models\Classroom;
use App\Models\LearningActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PlanificacionController extends ControladorCrudInstitucional
{
    protected const RECURSO = 'learning-activities';

    protected const MODELO = LearningActivity::class;

    protected const RELACIONES = ['classroom', 'academicPeriod', 'course'];

    protected const COLUMNA_BUSQUEDA = 'title';

    protected const ESCRITURA_PERSONAL = true;

    public function store(ActividadAprendizajeSolicitud $request): JsonResponse
    {
        $data = $request->validated();
        $this->validar($request, $data);

        return $this->guardar($request, [...$data, 'recorded_by' => $request->user()->id]);
    }

    public function update(ActividadAprendizajeSolicitud $request, int $id): JsonResponse
    {
        $existing = LearningActivity::findOrFail($id);
        $this->validar($request, $existing->toArray());
        $data = $request->validated();
        $this->validar($request, $data);

        return $this->guardar($request, $data, $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->validar($request, LearningActivity::findOrFail($id)->toArray());

        return parent::destroy($request, $id);
    }

    private function validar(Request $request, array $data): void
    {
        $room = Classroom::findOrFail($data['classroom_id']);
        $period = AcademicPeriod::with('academicYear')->findOrFail($data['academic_period_id']);
        $this->access->classroom($request->user(), $room->id);
        $this->access->grade($request->user(), (int) $data['course_id'], $room->id, $period->id);
        if ($period->status === 'Cerrado' || (int) $period->academicYear->year !== (int) $room->year
            || ! $room->courses()->whereKey($data['course_id'])->exists()
            || $data['scheduled_on'] < $period->starts_on->toDateString() || $data['scheduled_on'] > $period->ends_on->toDateString()) {
            throw ValidationException::withMessages(['academic_period_id' => 'Selecciona un periodo abierto, un curso del aula y una fecha dentro del periodo.']);
        }
    }
}
