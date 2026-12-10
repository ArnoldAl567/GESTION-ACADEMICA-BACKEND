<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\User;
use App\Servicios\Academico\NivelesLogroServicio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class AcademicReports
{
    public function __construct(
        private AcademicAccess $access,
        private AcademicSummary $summary,
        private NivelesLogroServicio $niveles,
        private AcademicPermissions $permissions,
    ) {}

    /** @param array<string, mixed> $filters */
    public function generar(User $user, array $filters): array
    {
        abort_unless($user->active, 401);

        $type = $filters['type'];
        $this->permissions->authorize($user, $type === 'academic' ? 'grades' : $type);
        $year = (int) $filters['year'];
        $period = (int) $filters['period'];
        $grade = (int) ($filters['grade'] ?? 0);
        $classroomId = (int) ($filters['classroom_id'] ?? 0);

        if ($classroomId) {
            $classroom = Classroom::findOrFail($classroomId);
            $this->access->classroom($user, $classroomId);
            if ((int) $classroom->year !== $year || ($grade && (int) $classroom->grade !== $grade)) {
                throw ValidationException::withMessages(['classroom_id' => 'El aula no corresponde al año y grado seleccionados.']);
            }
        }

        $enrollments = $this->access->enrollments($user)->where('year', $year)
            ->when($classroomId, fn (Builder $query) => $query->where('classroom_id', $classroomId))
            ->when($grade && ! $classroomId, fn (Builder $query) => $query->whereHas('classroom', fn (Builder $room) => $room->where('grade', $grade)));
        $enrollmentIds = (clone $enrollments)->pluck('id');

        $result = match ($type) {
            'academic' => $this->academic($user, $enrollmentIds, $year, $period),
            'attendance' => $this->attendance($enrollmentIds, $year, $period),
            'students' => $this->students($user, $enrollments, $year, $grade, $classroomId),
            'enrollment' => $this->enrollment($enrollments),
            'teachers' => $this->teachers($user, $year, $grade, $classroomId),
        };

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $result['rows'] = array_values(array_filter($result['rows'], fn (array $row) => mb_stripos(implode(' ', array_map('strval', $row)), $query) !== false));
        }

        return [
            ...$result,
            'type' => $type,
            'year' => $year,
            'period' => $period,
            'total' => count($result['rows']),
            'filters' => ['grade' => $grade ?: null, 'classroom_id' => $classroomId ?: null, 'q' => $query],
            'summary' => $this->summary->dashboard($user, $year, $period),
        ];
    }

    private function academic(User $user, $enrollmentIds, int $year, int $period): array
    {
        $courseIds = $this->access->courses($user)->pluck('id');
        $rows = Grade::whereIn('enrollment_id', $enrollmentIds)->where('period', $period)
            ->whereIn('course_id', $courseIds)
            ->with(['enrollment.student', 'enrollment.classroom', 'course'])
            ->orderBy('enrollment_id')->get()
            ->map(fn ($grade) => [$grade->enrollment->student->name, $grade->enrollment->classroom->grade, $grade->enrollment->classroom->section, $grade->course->name, $grade->period, $grade->score, '', '']);

        $niveles = $this->niveles->consulta($enrollmentIds)
            ->join('academic_years as y', 'y.id', '=', 'p.academic_year_id')
            ->join('enrollments as e', 'e.id', '=', 'n.enrollment_id')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('classrooms as a', 'a.id', '=', 'e.classroom_id')
            ->where('y.year', $year)->where('p.number', $period)->whereIn('curso.id', $courseIds)
            ->addSelect('s.name as student', 'a.grade', 'a.section')->orderBy('s.name')->orderBy('curso.name')->get()
            ->map(fn ($nivel) => [$nivel->student, $nivel->grade, $nivel->section, $nivel->course, $nivel->period_number, '', $nivel->competency, $nivel->level]);

        return [
            'columns' => ['Estudiante', 'Grado', 'Sección', 'Curso', 'Periodo', 'Nota numérica', 'Competencia', 'Nivel de logro'],
            'rows' => $niveles->concat($rows)->values()->all(),
        ];
    }

    private function attendance($enrollmentIds, int $year, int $period): array
    {
        $academicPeriod = AcademicPeriod::where('number', $period)
            ->whereHas('academicYear', fn (Builder $query) => $query->where('year', $year))->first();
        $rows = $academicPeriod
            ? Attendance::whereIn('enrollment_id', $enrollmentIds)
                ->whereBetween('date', [$academicPeriod->starts_on->toDateString(), $academicPeriod->ends_on->toDateString()])
                ->with(['enrollment.student', 'enrollment.classroom'])->orderByDesc('date')->get()
                ->map(fn ($attendance) => [
                    $attendance->enrollment->student->name,
                    $attendance->enrollment->classroom->grade,
                    $attendance->enrollment->classroom->section,
                    $attendance->date,
                    match ($attendance->status) {
                        'P' => 'Presente', 'F' => 'Falta', 'T' => 'Tardanza', 'J' => 'Justificado', default => $attendance->status
                    },
                ])->all()
            : [];

        return ['columns' => ['Estudiante', 'Grado', 'Sección', 'Fecha', 'Estado'], 'rows' => $rows];
    }

    private function students(User $user, Builder $enrollments, int $year, int $grade, int $classroomId): array
    {
        $students = $this->access->students($user)
            ->when($grade || $classroomId || $user->accessScope() !== 'admin', fn (Builder $query) => $query->whereIn('id', (clone $enrollments)->select('student_id')))
            ->with(['enrollments' => fn ($query) => $query->where('year', $year)->with('classroom')])
            ->orderBy('name')->get();

        return [
            'columns' => ['Estudiante', 'DNI', 'Apoderado', 'Teléfono', 'Estado', 'Matrícula'],
            'rows' => $students->map(function ($student) use ($classroomId, $grade) {
                $enrollment = $student->enrollments->first(fn ($item) => (! $classroomId || $item->classroom_id === $classroomId)
                    && (! $grade || (int) $item->classroom->grade === $grade));

                return [$student->name, $student->dni, $student->guardian, $student->phone, $student->status, $enrollment?->status ?? 'Sin matrícula'];
            })->all(),
        ];
    }

    private function enrollment(Builder $enrollments): array
    {
        return [
            'columns' => ['Matrícula', 'Estudiante', 'Año', 'Grado', 'Sección', 'Fecha', 'Estado'],
            'rows' => $enrollments->with(['student', 'classroom'])->orderBy('id')->get()
                ->map(fn ($item) => [$item->id, $item->student->name, $item->year, $item->classroom->grade, $item->classroom->section, $item->enrolled_at, $item->status])->all(),
        ];
    }

    private function teachers(User $user, int $year, int $grade, int $classroomId): array
    {
        $assigned = fn ($query) => $query->where('status', 'Activo')
            ->whereHas('classroom', fn (Builder $room) => $room->where('year', $year)
                ->when($grade, fn (Builder $q) => $q->where('grade', $grade))
                ->when($classroomId, fn (Builder $q) => $q->whereKey($classroomId)));
        $teachers = $this->access->teachers($user)
            ->when($grade || $classroomId, fn (Builder $query) => $query->whereHas('assignments', $assigned))
            ->with(['assignments' => fn ($query) => $assigned($query)->with('classroom')])
            ->orderBy('name')->get();

        return [
            'columns' => ['Docente', 'Correo', 'Aula asignada', 'Cursos', 'Horas semanales', 'Estado'],
            'rows' => $teachers->map(function ($teacher) {
                $assignments = $teacher->assignments;
                $rooms = $assignments->map(fn ($item) => $item->classroom->grade.'° '.$item->classroom->section)->unique()->join(', ');

                $uniqueCourses = $assignments->unique(fn ($item) => $item->classroom_id.'-'.$item->course_id);

                return [$teacher->name, $teacher->email, $rooms ?: 'Sin aula asignada', $uniqueCourses->count(), $uniqueCourses->sum('weekly_hours'), $teacher->status];
            })->all(),
        ];
    }
}
