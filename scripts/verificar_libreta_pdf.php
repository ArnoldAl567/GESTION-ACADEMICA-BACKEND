<?php
// Genera una muestra local sin cambiar calificaciones ni registros de la base.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = App\Models\User::where('role', 'admin')->firstOrFail();
$enrollment = App\Models\Enrollment::where('status', 'Activo')->firstOrFail();
$period = App\Models\AcademicPeriod::whereHas('academicYear', fn($q) => $q->where('year', $enrollment->year))->firstOrFail();
$service = app(App\Servicios\Academico\SeguimientoAcademicoServicio::class);
$record = $service->obtenerLibreta($user, $enrollment->id, $period->id);
$periods = App\Models\AcademicPeriod::where('academic_year_id', $period->academic_year_id)->orderBy('number')->get();
$competencies = App\Models\Competency::whereIn('course_id', $enrollment->classroom->courses()->pluck('courses.id'))->where(fn($q) => $q->whereNull('grade')->orWhere('grade', $enrollment->classroom->grade))->with('course')->orderBy('course_id')->orderBy('id')->get();
$levels = collect();
// Datos sintéticos para comprobar niveles y conclusiones a través de varias páginas.
foreach ($competencies as $index => $competency) {
    foreach ($periods as $p) {
        $levels->push((object) ['competency_id' => $competency->id, 'academic_period_id' => $p->id, 'level' => ['AD','A','B','C'][$index % 4], 'conclusion' => $index % 5 === 0 ? 'Requiere acompañamiento para fortalecer los aprendizajes previstos en esta competencia.' : '']);
    }
}
$record['student']->name = 'ALUMNA DE PRUEBA';
$record['student']->dni = '00000000';
$record['descriptive_conclusion'] = 'Muestra de revisión del formato.';
$record['conduct'] = 'Sin observaciones en esta muestra.';
$folder = __DIR__.'/../output/pdf';
if (!is_dir($folder)) mkdir($folder, 0777, true);
$pdf = Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.libreta-oficial', ['libreta'=>$record,'institucion'=>$service->configuracionInstitucion(),'logo'=>public_path('escudo-ie-80404.png'),'periodos'=>$periods,'competencias'=>$competencies,'niveles'=>$levels])->setPaper('a4');
$pdf->save($folder.'/libreta-formato-verificado.pdf');
echo 'PDF generado: '.$folder.'/libreta-formato-verificado.pdf'.PHP_EOL;
