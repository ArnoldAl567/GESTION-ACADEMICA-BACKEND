<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NumerosAulaTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_numbers_are_assigned_saved_searchable_and_unique_per_year(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $primero = Classroom::where('year', 2026)->where('grade', 1)->where('section', 'A')->firstOrFail();
        $segundo = Classroom::where('year', 2026)->where('grade', 2)->where('section', 'A')->firstOrFail();
        $this->assertSame(101, $primero->room_number);
        $this->assertSame(201, $segundo->room_number);

        $datos = ['year' => 2026, 'grade' => 1, 'section' => 'D', 'capacity' => 30, 'room_number' => 109];
        $id = $this->postJson('/api/v1/classrooms', $datos)->assertCreated()->assertJsonPath('data.room_number', 109)->json('data.id');
        $this->getJson('/api/v1/classrooms?year=2026&q=109')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $id);
        $this->postJson('/api/v1/classrooms', [...$datos, 'section' => 'E'])->assertUnprocessable()->assertJsonValidationErrors('room_number');
        $this->postJson('/api/v1/classrooms', [...$datos, 'section' => 'E', 'room_number' => 201])->assertUnprocessable()->assertJsonValidationErrors('room_number');
        $this->postJson('/api/v1/classrooms', [...$datos, 'section' => 'E', 'room_number' => 100])->assertUnprocessable()->assertJsonValidationErrors('room_number');
        $this->postJson('/api/v1/classrooms', [...$datos, 'year' => 2028])->assertCreated()->assertJsonPath('data.room_number', 109);

        $this->putJson('/api/v1/classrooms/'.$id, [...$datos, 'room_number' => 110])
            ->assertOk()->assertJsonPath('data.room_number', 110);
        // Un cliente anterior que omite el campo conserva el número en las ediciones.
        unset($datos['room_number']);
        $this->putJson('/api/v1/classrooms/'.$id, $datos)->assertOk()->assertJsonPath('data.room_number', 110);
        $this->postJson('/api/v1/classrooms', ['year' => 2028, 'grade' => 2, 'section' => 'A', 'capacity' => 25])
            ->assertCreated()->assertJsonPath('data.room_number', 201);

        $historial = ['matriculas' => $primero->enrollments()->count(), 'cursos' => $primero->courses()->count()];
        $this->putJson('/api/v1/classrooms/'.$primero->id, [
            'year' => $primero->year, 'grade' => $primero->grade, 'section' => $primero->section,
            'capacity' => $primero->capacity, 'room_number' => 111,
        ])->assertOk()->assertJsonPath('data.room_number', 111);
        $this->assertSame($historial['matriculas'], $primero->enrollments()->count());
        $this->assertSame($historial['cursos'], $primero->courses()->count());
    }
}
