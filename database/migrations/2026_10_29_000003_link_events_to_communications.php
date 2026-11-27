<?php

use App\Models\AcademicEvent;
use App\Models\Communication;
use App\Models\User;
use App\Servicios\Academico\ComunicadoEventoServicio;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communications', function (Blueprint $table) {
            $table->foreignId('academic_event_id')->nullable()->unique()->constrained('academic_events')->cascadeOnDelete();
        });
        $autor = User::where('role', 'admin')->orderBy('id')->value('id');
        if ($autor) {
            AcademicEvent::each(fn (AcademicEvent $evento) => app(ComunicadoEventoServicio::class)->sincronizar($evento, $autor));
        }
    }

    public function down(): void
    {
        Communication::whereNotNull('academic_event_id')->delete();
        Schema::table('communications', fn (Blueprint $table) => $table->dropConstrainedForeignId('academic_event_id'));
    }
};
