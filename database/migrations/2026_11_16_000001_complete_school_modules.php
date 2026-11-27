<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->json('permissions')->nullable());
        Schema::table('school_settings', fn (Blueprint $table) => $table->string('logo_path')->nullable());
        Schema::table('learning_activities', fn (Blueprint $table) => $table->boolean('visible_to_families')->default(false));
        Schema::table('student_observations', fn (Blueprint $table) => $table->boolean('visible_to_families')->default(false));
        Schema::create('academic_files', function (Blueprint $table) {
            $table->id();
            $table->string('title', 180);
            $table->string('folder', 120)->nullable();
            $table->string('filename');
            $table->string('path')->unique();
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->foreignId('classroom_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('student_document_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('visible_to_families')->default(false);
            $table->timestamps();
        });

        $base = ['dashboard' => ['view'], 'communications' => ['view', 'receipt'], 'events' => ['view'], 'assistant' => ['view']];
        $perfiles = [
            'director' => ['Director', $base + [
                'attendance' => ['view'], 'reports' => ['view', 'export'], 'tracking' => ['view', 'export'],
                'students' => ['view'], 'guardians' => ['view'], 'teachers' => ['view'], 'personnel' => ['view'],
                'enrollment' => ['view'], 'grades' => ['view'], 'schedule' => ['view'], 'drive' => ['view'],
            ]],
            'coordinador' => ['Coordinador', $base + [
                'teacherAssignments' => ['view', 'create', 'update', 'delete'], 'classrooms' => ['view'],
                'academicCalendar' => ['view'], 'courses' => ['view', 'create', 'update'], 'teachers' => ['view'],
                'planning' => ['view', 'create', 'update', 'delete'], 'evaluations' => ['view'],
                'tracking' => ['view', 'export'], 'schedule' => ['view'], 'attendance' => ['view'],
                'enrollment' => ['view'], 'reports' => ['view', 'export'], 'drive' => ['view'],
            ]],
            'auxiliar' => ['Auxiliar', $base + [
                'attendance' => ['view', 'update'], 'students' => ['view'], 'enrollment' => ['view'], 'schedule' => ['view'],
                'conduct' => ['view', 'create', 'update'],
            ]],
            'secretaria' => ['Secretaría', $base + [
                'students' => ['view', 'create', 'update'], 'guardians' => ['view', 'create', 'update'],
                'enrollment' => ['view', 'create', 'update', 'activate'], 'personnel' => ['view'],
                'reports' => ['view', 'export'], 'drive' => ['view', 'create', 'update'],
            ]],
        ];
        foreach ($perfiles as $codigo => [$nombre, $permisos]) {
            DB::table('roles')->insertOrIgnore([
                'code' => $codigo,
                'name' => $nombre,
                'description' => 'Perfil institucional con permisos configurables.',
                'scope' => 'admin',
                'icon' => 'badge',
                'active' => true,
                'system' => false,
                'permissions' => json_encode($permisos),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (DB::table('roles')->whereNotNull('permissions')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('users')->whereColumn('users.role', 'roles.code'))->exists()) {
            throw new RuntimeException('Reasigna las cuentas con permisos personalizados antes de revertir la migración.');
        }
        DB::table('roles')->whereIn('code', ['director', 'coordinador', 'auxiliar', 'secretaria'])
            ->where('description', 'Perfil institucional con permisos configurables.')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('users')->whereColumn('users.role', 'roles.code'))->delete();
        Schema::dropIfExists('academic_files');
        Schema::table('student_observations', fn (Blueprint $table) => $table->dropColumn('visible_to_families'));
        Schema::table('learning_activities', fn (Blueprint $table) => $table->dropColumn('visible_to_families'));
        Schema::table('school_settings', fn (Blueprint $table) => $table->dropColumn('logo_path'));
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('permissions'));
    }
};
