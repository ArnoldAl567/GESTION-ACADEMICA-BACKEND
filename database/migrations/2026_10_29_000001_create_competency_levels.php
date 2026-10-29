<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('competency_levels', function(Blueprint $t) {
            $t->id(); $t->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('competency_id')->constrained()->restrictOnDelete();
            $t->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $t->enum('level', ['AD','A','B','C']); $t->text('conclusion')->nullable();
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
            $t->unique(['enrollment_id','competency_id','academic_period_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('competency_levels'); }
};
