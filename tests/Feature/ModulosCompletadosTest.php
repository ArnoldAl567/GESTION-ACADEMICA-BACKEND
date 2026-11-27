<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\Classroom;
use App\Models\Competency;
use App\Models\Enrollment;
use App\Models\LearningActivity;
use App\Models\StudentDocument;
use App\Models\StudentObservation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModulosCompletadosTest extends TestCase
{
    use RefreshDatabase;

    public function test_logo_can_be_replaced_by_administration_and_served_to_the_login_page(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $archivo = UploadedFile::fake()->image('escudo.png', 96, 96);
        $this->actingAs(User::where('role', 'docente')->firstOrFail())
            ->postJson('/api/v1/settings/logo', ['file' => $archivo])->assertForbidden();
        $version = $this->actingAs(User::where('role', 'admin')->firstOrFail())
            ->postJson('/api/v1/settings/logo', ['file' => $archivo])->assertOk()->json('logotipo');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/branding')->assertOk()->assertJsonPath('logotipo', $version);
        $this->get('/api/v1/branding/logo')->assertOk()->assertHeader('content-type', 'image/png');
    }

    public function test_drive_and_student_attachments_enforce_file_visibility_on_download(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $admin = User::where('role', 'admin')->firstOrFail();
        $matricula = $this->matriculaFamiliar();
        $familia = User::findOrFail($matricula->student->guardian_user_id);
        $otraAula = Classroom::where('year', 2026)->whereKeyNot($matricula->classroom_id)->firstOrFail();
        $this->actingAs($admin);
        $compartido = $this->postJson('/api/v1/academic-drive', [
            'title' => 'Guía de lectura',
            'folder' => 'Lectura',
            'classroom_id' => $matricula->classroom_id,
            'visible_to_families' => true,
            'file' => UploadedFile::fake()->createWithContent('guia.txt', 'Material de lectura.'),
        ])->assertCreated()->json('data.id');
        $interno = $this->postJson('/api/v1/academic-drive', [
            'title' => 'Documento interno', 'visible_to_families' => false,
            'file' => UploadedFile::fake()->createWithContent('interno.txt', 'Uso interno.'),
        ])->assertCreated()->json('data.id');
        $otraSeccion = $this->postJson('/api/v1/academic-drive', [
            'title' => 'Otra sección', 'visible_to_families' => true, 'classroom_id' => $otraAula->id,
            'file' => UploadedFile::fake()->createWithContent('otro.txt', 'Otra sección.'),
        ])->assertCreated()->json('data.id');
        $documento = StudentDocument::create(['type' => 'Constancia', 'status' => 'Vigente', 'student_id' => $matricula->student_id]);
        $this->postJson('/api/v1/student-document-files/'.$documento->id, [
            'file' => UploadedFile::fake()->createWithContent('constancia.txt', 'Constancia.'),
        ])->assertCreated();

        $this->actingAs($familia)->getJson('/api/v1/academic-drive')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $compartido)->assertJsonPath('folders.0', 'Lectura');
        $this->get('/api/v1/academic-drive/'.$compartido.'/file?preview=1')->assertOk();
        $this->get('/api/v1/academic-drive/'.$interno.'/file')->assertNotFound();
        $this->get('/api/v1/academic-drive/'.$otraSeccion.'/file')->assertNotFound();
        $this->get('/api/v1/student-document-files/'.$documento->id)->assertDownload('constancia.txt');
        $this->actingAs(User::factory()->create(['role' => 'padre', 'active' => true]))
            ->get('/api/v1/student-document-files/'.$documento->id)->assertNotFound();
    }

    public function test_family_publication_and_primary_levels_are_scoped_and_applied_in_reports(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        $matricula = $this->matriculaFamiliar();
        $familia = User::findOrFail($matricula->student->guardian_user_id);
        $periodo = AcademicPeriod::where('status', 'Activo')->firstOrFail();
        $curso = $matricula->classroom->courses()->firstOrFail();
        $competencia = Competency::where('course_id', $curso->id)->firstOrFail();
        DB::table('competency_levels')->insert([
            'enrollment_id' => $matricula->id, 'competency_id' => $competencia->id,
            'academic_period_id' => $periodo->id, 'level' => 'AD', 'recorded_by' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([true, false] as $publicado) {
            LearningActivity::create([
                'classroom_id' => $matricula->classroom_id, 'academic_period_id' => $periodo->id, 'course_id' => $curso->id,
                'type' => 'Tarea', 'title' => $publicado ? 'Tarea familiar' : 'Tarea interna', 'description' => 'Leer un cuento.',
                'scheduled_on' => $periodo->starts_on, 'status' => 'Planificada', 'recorded_by' => $admin->id,
                'visible_to_families' => $publicado,
            ]);
            StudentObservation::create([
                'enrollment_id' => $matricula->id, 'academic_period_id' => $periodo->id, 'type' => 'Conductual',
                'observed_on' => $periodo->starts_on, 'observation' => $publicado ? 'Observación publicada' : 'Observación privada',
                'recorded_by' => $admin->id, 'visible_to_families' => $publicado,
            ]);
        }
        $this->actingAs($admin)->getJson('/api/v1/reports?type=academic&year=2026&period='.$periodo->number.'&classroom_id='.$matricula->classroom_id)
            ->assertOk()->assertJsonPath('data.rows.0.7', 'AD')->assertJsonPath('data.rows.0.6', $competencia->name);
        $this->actingAs($familia)->getJson('/api/v1/family-portal?year=2026')
            ->assertOk()->assertJsonFragment(['title' => 'Tarea familiar'])->assertJsonMissing(['title' => 'Tarea interna'])
            ->assertJsonFragment(['observation' => 'Observación publicada'])->assertJsonMissing(['observation' => 'Observación privada']);
        $url = '/api/v1/report-cards?classroom_id='.$matricula->classroom_id.'&academic_period_id='.$periodo->id;
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        $periodo->update(['status' => 'Cerrado']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.primary_levels.0.level', 'AD')
            ->assertJsonPath('data.0.progress.0.periods.0.level', 'AD')
            ->assertJsonMissing(['observation' => 'Observación privada']);
    }

    public function test_custom_permissions_and_assistant_context_respect_role_boundaries(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        $auxiliar = User::factory()->create(['role' => 'auxiliar', 'active' => true]);
        $this->actingAs($auxiliar);
        $this->getJson('/api/v1/bootstrap')->assertOk()
            ->assertJsonPath('permissions.attendance', ['view', 'update'])->assertJsonPath('permissions.roles', []);
        $this->getJson('/api/v1/roles')->assertForbidden();
        $this->getJson('/api/v1/reports?type=academic&year=2026&period=3')->assertForbidden();
        Http::fake(['*/api/chat' => Http::response(['message' => ['content' => 'Resumen de asistencia.']])]);
        $solicitud = ['messages' => [['role' => 'user', 'content' => '¿Cómo está la asistencia?']]];
        $this->postJson('/api/v1/academic-assistant', $solicitud)->assertOk()->assertJsonPath('answer', 'Resumen de asistencia.')
            ->assertJsonMissingPath('context.niveles_por_competencia');
        Http::assertSent(fn ($peticion) => $peticion->url() === config('asistente.url').'/api/chat'
            && $peticion['messages'][0]['role'] === 'system'
            && $peticion['options']['num_gpu'] === config('asistente.capas_gpu')
            && ! str_contains($peticion['messages'][0]['content'], $this->matriculaFamiliar()->student->name));
        $this->actingAs(User::where('role', 'padre')->firstOrFail())->postJson('/api/v1/academic-assistant', $solicitud)->assertForbidden();
        $this->actingAs($admin)->putJson('/api/v1/users/'.$auxiliar->id, ['role' => 'coordinador'])
            ->assertOk()->assertJsonPath('data.role', 'coordinador');
    }

    public function test_assistant_summaries_use_database_counts_without_model_reinterpretation(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        Http::preventStrayRequests();
        $matriculas = Enrollment::where('status', 'Activo')->where('year', 2026)->count();
        $this->postJson('/api/v1/academic-assistant', [
            'messages' => [['role' => 'user', 'content' => '¿Cuántas matrículas activas hay en mi ámbito?']],
        ])->assertOk()->assertJsonPath('answer', 'En tu ámbito hay '.$matriculas.' matrículas activas en el año 2026.');
        $periodo = AcademicPeriod::where('status', 'Activo')->firstOrFail();
        $matricula = $this->matriculaFamiliar();
        foreach (['P', 'F', 'J'] as $indice => $estado) {
            DB::table('attendances')->updateOrInsert(
                ['enrollment_id' => $matricula->id, 'date' => $periodo->starts_on->copy()->addDays($indice + 2)->toDateString()],
                ['status' => $estado, 'recorded_by' => User::where('role', 'admin')->value('id'), 'created_at' => now(), 'updated_at' => now()],
            );
        }
        $resumen = $this->postJson('/api/v1/academic-assistant', [
            'messages' => [['role' => 'user', 'content' => 'Resume la asistencia registrada del periodo activo.']],
        ])->assertOk();
        $conteos = collect($resumen->json('context.asistencia_del_periodo'));
        $this->assertStringContainsString($conteos->sum().' asistencias diarias', $resumen->json('answer'));
        $this->assertStringContainsString($conteos->get('F', 0).' faltas', $resumen->json('answer'));
        $this->assertStringContainsString($conteos->get('T', 0).' tardanzas', $resumen->json('answer'));
        Http::assertNothingSent();
    }

    private function matriculaFamiliar(): Enrollment
    {
        return Enrollment::where('status', 'Activo')->where('year', 2026)
            ->whereHas('student', fn ($q) => $q->whereNotNull('guardian_user_id'))
            ->with('student', 'classroom')->firstOrFail();
    }
}
