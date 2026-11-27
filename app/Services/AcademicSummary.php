<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AcademicSummary
{
    public function __construct(private AcademicAccess $access, private AcademicPermissions $permissions) {}

    public function dashboard(User $user, int $year, int $period): array
    {
        $mostrarNotas = $this->permissions->allows($user, 'grades') && ($user->accessScope() !== 'padre' || AcademicPeriod::where('number', $period)
            ->where('status', 'Cerrado')->whereHas('academicYear', fn (Builder $q) => $q->where('year', $year))->exists());
        $mostrarAsistencia = $this->permissions->allows($user, 'attendance');
        $enrollments = $this->access->enrollments($user)->where('year', $year)->with([
            'student', 'classroom',
            'attendances' => fn ($q) => $q->when(! $mostrarAsistencia, fn ($records) => $records->whereRaw('1 = 0')),
            'grades' => fn ($q) => $q->where('period', $period)
                ->when(! $mostrarNotas, fn ($grades) => $grades->whereRaw('1 = 0')),
        ])->get();
        $active = $enrollments->where('status', 'Activo');
        $grades = $active->flatMap->grades;
        if ($user->accessScope() === 'docente') {
            $courseIds = $this->access->courses($user)->pluck('id')->all();
            $grades = $grades->whereIn('course_id', $courseIds);
        }
        $attendance = $active->flatMap->attendances;
        $present = $attendance->whereIn('status', ['P', 'T'])->count();
        $messages = $this->access->communications($user)->where('draft', false)->whereDoesntHave('readers', fn (Builder $q) => $q->where('users.id', $user->id)->whereNotNull('read_at'))->count();
        $distribution = collect(range(1, 6))->map(fn ($grade) => ['grade' => $grade, 'total' => $active->filter(fn ($e) => (int) $e->classroom->grade === $grade)->count()])->all();
        $performance = collect(range(1, 6))->map(function ($grade) use ($active, $grades) {
            $ids = $active->filter(fn ($e) => (int) $e->classroom->grade === $grade)->pluck('id');

            return ['grade' => $grade, 'average' => round((float) $grades->whereIn('enrollment_id', $ids)->avg('score'), 2)];
        })->all();
        $weekly = $attendance->groupBy('date')->sortKeys()->map(fn ($rows, $date) => ['date' => $date, 'present' => $rows->whereIn('status', ['P', 'T'])->count(), 'absent' => $rows->where('status', 'F')->count(), 'total' => $rows->count()])->values()->take(-7)->values()->all();
        $trend = $enrollments->groupBy(fn ($e) => substr($e->enrolled_at, 0, 7))->sortKeys()->map(fn ($rows, $month) => ['month' => $month, 'total' => $rows->count()])->values()->all();
        $alerts = $active->map(function ($e) use ($grades) {
            $studentGrades = $grades->where('enrollment_id', $e->id);
            $avg = $studentGrades->avg('score');
            $rate = $e->attendances->count() ? 100 * $e->attendances->whereIn('status', ['P', 'T'])->count() / $e->attendances->count() : null;

            return ['student' => $e->student->name, 'average' => $avg === null ? null : round($avg, 2), 'attendance' => $rate === null ? null : round($rate, 1), 'classroom' => $e->classroom->grade.'° '.$e->classroom->section];
        })->filter(fn ($r) => ($r['average'] !== null && $r['average'] < 10.5) || ($r['attendance'] !== null && $r['attendance'] < 80))->values()->all();

        return [
            'students' => $enrollments->pluck('student_id')->unique()->count(),
            'teachers' => $this->access->teachers($user)->where('status', 'Activo')->count(),
            'enrollments' => $active->count(),
            'pending' => $enrollments->where('status', 'Pendiente')->count(),
            'cancelled' => $enrollments->where('status', 'Cancelado')->count(),
            'attendance' => $attendance->count() ? round(100 * $present / $attendance->count(), 1) : 0,
            'average' => round((float) $grades->avg('score'), 2),
            'unread' => $messages,
            'distribution' => $distribution,
            'performance' => $performance,
            'weekly' => $weekly,
            'trend' => $trend,
            'alerts' => $this->permissions->allows($user, 'students') ? $alerts : [],
            'activity' => $this->permissions->allows($user, 'enrollment') && $this->permissions->allows($user, 'students')
                ? $enrollments->sortByDesc('updated_at')->take(6)->map(fn ($e) => ['description' => 'Matrícula: '.$e->student->name.' — '.$e->status, 'date' => $e->updated_at->toIso8601String()])->values()->all()
                : [],
        ];
    }
}
