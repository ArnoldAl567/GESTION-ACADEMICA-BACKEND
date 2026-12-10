<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_folders', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('classroom_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['name', 'classroom_id']);
        });
        // PostgreSQL considera distintos los NULL de una restricción UNIQUE normal.
        DB::statement('CREATE UNIQUE INDEX academic_folders_institution_name_unique ON academic_folders (name) WHERE classroom_id IS NULL');
        foreach (DB::table('academic_files')->whereNull('student_document_id')->whereNotNull('folder')->get() as $archivo) {
            if ($archivo->folder === '') {
                continue;
            }
            DB::table('academic_folders')->updateOrInsert(
                ['name' => $archivo->folder, 'classroom_id' => $archivo->classroom_id],
                ['created_by' => $archivo->uploaded_by, 'created_at' => $archivo->created_at, 'updated_at' => $archivo->updated_at],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_folders');
    }
};
