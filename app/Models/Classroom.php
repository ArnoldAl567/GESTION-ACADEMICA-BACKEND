<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Classroom extends Model
{
    use HasFactory;

    protected $fillable = ['year', 'grade', 'section', 'capacity', 'room_number'];

    protected function casts(): array
    {
        return ['room_number' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Classroom $aula) {
            if ($aula->room_number === null) {
                $aula->room_number = static::sugerirNumero((int) $aula->year, (int) $aula->grade);
            }
        });
    }

    public static function sugerirNumero(int $anio, int $grado): int
    {
        // Las altas realizadas en una transacción reservan la secuencia por año y grado.
        if (DB::transactionLevel() > 0) {
            DB::select('SELECT pg_advisory_xact_lock(80404, ?)', [$anio * 10 + $grado]);
        }
        $ocupados = static::where('year', $anio)->where('grade', $grado)->pluck('room_number')->all();
        for ($numero = $grado * 100 + 1; $numero <= $grado * 100 + 99; $numero++) {
            if (! in_array($numero, $ocupados, true)) {
                return $numero;
            }
        }

        throw ValidationException::withMessages(['room_number' => 'No quedan números de aula disponibles para este grado y año.']);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(TeacherAssignment::class)->where('status', 'Activo');
    }
}
