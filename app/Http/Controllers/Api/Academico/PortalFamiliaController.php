<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Controller;
use App\Models\LearningActivity;
use App\Models\StudentObservation;
use App\Services\AcademicAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalFamiliaController extends Controller
{
    public function __construct(private AcademicAccess $acceso) {}

    public function mostrar(Request $request): JsonResponse
    {
        $usuario = $request->user();
        abort_unless($usuario->accessScope() === 'padre', 403);
        $datos = $request->validate(['year' => ['required', 'integer', 'between:2020,2100']]);
        $matriculas = $this->acceso->enrollments($usuario)->where('status', 'Activo')->where('year', $datos['year'])
            ->with('student:id,name', 'classroom:id,grade,section')->get();
        $tareas = LearningActivity::whereIn('classroom_id', $matriculas->pluck('classroom_id'))
            ->where('visible_to_families', true)->where('status', '!=', 'Cancelada')
            ->whereIn('type', ['Tarea', 'Actividad', 'Material'])->with('course:id,name')
            ->select('id', 'classroom_id', 'course_id', 'type', 'title', 'description', 'materials', 'scheduled_on', 'due_on', 'status')
            ->latest('scheduled_on')->get()->groupBy('classroom_id');
        $observaciones = StudentObservation::whereIn('enrollment_id', $matriculas->pluck('id'))
            ->where('visible_to_families', true)
            ->select('id', 'enrollment_id', 'type', 'observation', 'observed_on', 'action_taken', 'follow_up_on', 'status')
            ->latest('observed_on')->get()->groupBy('enrollment_id');

        return response()->json(['data' => $matriculas->map(fn ($matricula) => [
            'id' => $matricula->id,
            'alumna' => $matricula->student,
            'aula' => $matricula->classroom,
            'tareas' => $tareas->get($matricula->classroom_id, []),
            'observaciones' => $observaciones->get($matricula->id, []),
        ])]);
    }
}
