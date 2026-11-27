<?php

namespace App\Servicios\Academico;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NivelesLogroServicio
{
    public function consulta(iterable $matriculas): Builder
    {
        return DB::table('competency_levels as n')
            ->join('competencies as c', 'c.id', '=', 'n.competency_id')
            ->join('courses as curso', 'curso.id', '=', 'c.course_id')
            ->join('academic_periods as p', 'p.id', '=', 'n.academic_period_id')
            ->whereIn('n.enrollment_id', $matriculas)
            ->select(
                'n.enrollment_id', 'n.competency_id', 'n.academic_period_id', 'n.level', 'n.conclusion',
                'c.name as competency', 'curso.id as course_id', 'curso.name as course',
                'p.number as period_number', 'p.name as period_name'
            );
    }

    public function evolucion(iterable $matriculas, int $anioId, bool $soloCerrados): Collection
    {
        return $this->consulta($matriculas)->where('p.academic_year_id', $anioId)
            ->when($soloCerrados, fn (Builder $query) => $query->where('p.status', 'Cerrado'))
            ->orderBy('p.number')->orderBy('curso.name')->orderBy('c.name')
            ->get()->groupBy('enrollment_id');
    }
}
