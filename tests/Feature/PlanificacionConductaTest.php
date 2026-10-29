<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\TeacherAssignment;
use App\Models\User;
use Database\Seeders\AcademicSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanificacionConductaTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.connections.pgsql.database') !== 'gestion_academica_test') {
            throw new \RuntimeException('Solo se puede migrar la base de pruebas.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AcademicSeeder::class);
    }

    public function test_teacher_manages_planning_only_in_assigned_classroom_and_open_period(): void
    {
        $user = User::where('role', 'docente')->firstOrFail();
        $assignment = TeacherAssignment::whereHas('teacher', fn ($q) => $q->where('user_id', $user->id))
            ->whereHas('academicPeriod', fn ($q) => $q->where('status', 'Activo'))->firstOrFail();
        $period = $assignment->academicPeriod;
        $data = ['classroom_id' => $assignment->classroom_id, 'academic_period_id' => $period->id,
            'course_id' => $assignment->course_id, 'type' => 'Tarea', 'title' => 'Lectura semanal',
            'description' => 'Leer y escribir una conclusión.', 'materials' => 'Libro de lectura',
            'scheduled_on' => $period->starts_on->toDateString(), 'due_on' => $period->starts_on->addDays(3)->toDateString(), 'status' => 'Planificada'];
        $this->actingAs($user);
        $id = $this->postJson('/api/v1/management/learning-activities', $data)->assertCreated()->json('data.id');
        $this->getJson('/api/v1/management/learning-activities?classroom_id='.$assignment->classroom_id)->assertOk()->assertJsonCount(1, 'data');
        $this->putJson('/api/v1/management/learning-activities/'.$id, [...$data, 'status' => 'Completada'])->assertOk();
        $other = Classroom::where('id', '!=', $assignment->classroom_id)->firstOrFail();
        $this->postJson('/api/v1/management/learning-activities', [...$data, 'classroom_id' => $other->id])->assertForbidden();
        AcademicPeriod::whereKey($period->id)->update(['status' => 'Cerrado']);
        $this->putJson('/api/v1/management/learning-activities/'.$id, $data)->assertUnprocessable();
        $this->deleteJson('/api/v1/management/learning-activities/'.$id)->assertUnprocessable();
        AcademicPeriod::whereKey($period->id)->update(['status' => 'Activo']);
        $this->deleteJson('/api/v1/management/learning-activities/'.$id)->assertOk();
        $this->assertDatabaseMissing('learning_activities', ['id' => $id]);
    }

    public function test_incidents_store_actions_and_follow_up_and_remain_private_to_staff(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $period = AcademicPeriod::where('status', 'Activo')->firstOrFail();
        $enrollment = Enrollment::where('year', 2026)->firstOrFail();
        $data = ['enrollment_id' => $enrollment->id, 'academic_period_id' => $period->id, 'type' => 'Incidencia',
            'observation' => 'Situación de convivencia', 'observed_on' => '2026-09-10',
            'action_taken' => 'Entrevista con la alumna', 'follow_up_on' => '2026-09-15', 'status' => 'En seguimiento'];
        $this->actingAs($admin);
        $id = $this->postJson('/api/v1/management/conduct-records', $data)->assertCreated()->json('data.id');
        $this->getJson('/api/v1/management/conduct-records?classroom_id='.$enrollment->classroom_id)->assertOk()->assertJsonPath('data.0.action_taken', $data['action_taken']);
        $this->putJson('/api/v1/management/conduct-records/'.$id, [...$data, 'status' => 'Resuelto'])->assertOk();
        $this->assertDatabaseHas('student_observations', ['id' => $id, 'status' => 'Resuelto']);
        $this->actingAs(User::where('role', 'padre')->firstOrFail());
        $this->getJson('/api/v1/management/conduct-records')->assertForbidden();
        $this->getJson('/api/v1/management/learning-activities')->assertForbidden();
    }
}
