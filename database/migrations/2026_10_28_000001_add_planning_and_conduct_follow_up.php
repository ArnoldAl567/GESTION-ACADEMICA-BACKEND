<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('title', 180);
            $table->text('description');
            $table->text('materials')->nullable();
            $table->date('scheduled_on');
            $table->date('due_on')->nullable();
            $table->string('status', 30)->default('Planificada');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['classroom_id', 'academic_period_id']);
        });
        Schema::table('student_observations', function (Blueprint $table) {
            $table->text('action_taken')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('status', 30)->default('Registrado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_activities');
        Schema::table('student_observations', fn (Blueprint $table) => $table->dropColumn(['action_taken', 'follow_up_on', 'status']));
    }
};
