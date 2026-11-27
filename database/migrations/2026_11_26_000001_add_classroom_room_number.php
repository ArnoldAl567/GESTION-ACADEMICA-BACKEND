<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classrooms', fn (Blueprint $table) => $table->unsignedSmallInteger('room_number')->nullable());
        $secuencias = [];
        foreach (DB::table('classrooms')->orderBy('year')->orderBy('grade')->orderBy('section')->orderBy('id')->get() as $aula) {
            $grupo = $aula->year.'-'.$aula->grade;
            $secuencias[$grupo] = ($secuencias[$grupo] ?? 0) + 1;
            if ($secuencias[$grupo] > 99) {
                throw new RuntimeException('El grado '.$aula->grade.' del año '.$aula->year.' supera los 99 números disponibles.');
            }
            DB::table('classrooms')->where('id', $aula->id)->update(['room_number' => $aula->grade * 100 + $secuencias[$grupo]]);
        }
        Schema::table('classrooms', function (Blueprint $table) {
            $table->unsignedSmallInteger('room_number')->nullable(false)->change();
            $table->unique(['year', 'room_number'], 'classrooms_year_room_number_unique');
        });
        DB::statement('ALTER TABLE classrooms ADD CONSTRAINT classrooms_room_number_grade CHECK (room_number BETWEEN grade * 100 + 1 AND grade * 100 + 99)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE classrooms DROP CONSTRAINT classrooms_room_number_grade');
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropUnique('classrooms_year_room_number_unique');
            $table->dropColumn('room_number');
        });
    }
};
