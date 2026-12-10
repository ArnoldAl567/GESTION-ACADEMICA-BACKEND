<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CarpetasDriveTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.connections.pgsql.database') !== 'gestion_academica_test') {
            throw new \RuntimeException('Las pruebas solo pueden migrar gestion_academica_test.');
        }
    }

    public function test_empty_folders_persist_and_can_receive_files_without_duplicate_names(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $carpeta = $this->postJson('/api/v1/academic-drive-folders', ['name' => ' Tareas '])
            ->assertCreated()->assertJsonPath('data.name', 'Tareas')->json('data.id');
        $this->getJson('/api/v1/academic-drive')->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('folders.0', 'Tareas')->assertJsonPath('folder_scopes.0.can_manage', true);
        $this->postJson('/api/v1/academic-drive-folders', ['name' => 'Tareas'])->assertUnprocessable()->assertJsonValidationErrors('name');
        foreach ([' ', '../Tareas', 'Tareas/2026', 'Tareas\\2026', '..'] as $nombre) {
            $this->postJson('/api/v1/academic-drive-folders', ['name' => $nombre])->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $id = $this->postJson('/api/v1/academic-drive', [
            'title' => 'Guía', 'folder' => 'Tareas', 'visible_to_families' => false,
            'file' => UploadedFile::fake()->createWithContent('guia.txt', 'Material de prueba.'),
        ])->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/academic-drive-folders/'.$carpeta)->assertConflict();
        $this->assertDatabaseHas('academic_files', ['id' => $id, 'folder' => 'Tareas']);
        $this->deleteJson('/api/v1/academic-drive/'.$id)->assertOk();
        $this->getJson('/api/v1/academic-drive?folder=Tareas')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('folders.0', 'Tareas');
        $this->deleteJson('/api/v1/academic-drive-folders/'.$carpeta)->assertOk();
        $this->getJson('/api/v1/academic-drive')->assertOk()->assertJsonPath('folders', []);
        $this->assertDatabaseMissing('academic_folders', ['id' => $carpeta]);
    }

    public function test_folders_respect_teacher_classroom_and_family_visibility(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $admin = User::where('role', 'admin')->firstOrFail();
        $docente = User::where('role', 'docente')->firstOrFail();
        $aula = Classroom::where('year', 2026)->where('grade', 5)->where('section', 'A')->firstOrFail();
        $otra = Classroom::where('year', 2026)->whereKeyNot($aula->id)->firstOrFail();
        $ajena = $this->actingAs($admin)->postJson('/api/v1/academic-drive-folders', ['name' => 'Privada otra aula', 'classroom_id' => $otra->id])
            ->assertCreated()->json('data.id');
        $propia = $this->actingAs($docente)->postJson('/api/v1/academic-drive-folders', ['name' => 'Mis tareas', 'classroom_id' => $aula->id])
            ->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/academic-drive-folders/'.$ajena)->assertNotFound();
        $this->postJson('/api/v1/academic-drive-folders', ['name' => 'Institucional'])->assertUnprocessable();
        $this->postJson('/api/v1/academic-drive-folders', ['name' => 'Ajena', 'classroom_id' => $otra->id])->assertForbidden();
        $this->getJson('/api/v1/academic-drive')->assertOk()->assertJsonPath('folders', ['Mis tareas']);
        $this->postJson('/api/v1/academic-drive', [
            'title' => 'Lectura', 'folder' => 'Publicada', 'classroom_id' => $aula->id, 'visible_to_families' => true,
            'file' => UploadedFile::fake()->createWithContent('lectura.txt', 'Lectura.'),
        ])->assertCreated();
        $familia = User::findOrFail($aula->enrollments()->whereHas('student', fn ($q) => $q->whereNotNull('guardian_user_id'))->firstOrFail()->student->guardian_user_id);
        $this->actingAs($familia)->getJson('/api/v1/academic-drive')->assertOk()->assertJsonPath('folders', ['Publicada']);
        $this->postJson('/api/v1/academic-drive-folders', ['name' => 'No permitida'])->assertForbidden();
        $this->deleteJson('/api/v1/academic-drive-folders/'.$propia)->assertForbidden();
        $this->actingAs($docente)->deleteJson('/api/v1/academic-drive-folders/'.$propia)->assertOk();
    }
}
