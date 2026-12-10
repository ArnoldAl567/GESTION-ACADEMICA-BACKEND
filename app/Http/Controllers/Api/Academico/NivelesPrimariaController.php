<?php
namespace App\Http\Controllers\Api\Academico;
use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Classroom;
use App\Models\Competency;
use App\Services\AcademicAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class NivelesPrimariaController extends Controller {
    public function __construct(private AcademicAccess $access) {}
    public function handle(Request $r) {
        $d=$r->validate(['classroom_id'=>'required|integer|exists:classrooms,id','academic_period_id'=>'required|integer|exists:academic_periods,id',
            'records'=>'sometimes|array|max:2000','records.*.enrollment_id'=>'required|integer','records.*.competency_id'=>'required|integer',
            'records.*.level'=>'nullable|in:AD,A,B,C','records.*.conclusion'=>'nullable|string|max:4000']);
        $room=Classroom::findOrFail($d['classroom_id']);
        $period=AcademicPeriod::with('academicYear')->findOrFail($d['academic_period_id']);
        $this->access->classroom($r->user(),$room->id);
        abort_unless((int)$room->year===(int)$period->academicYear->year,422,'El periodo no corresponde al aula.');
        $students=$this->access->enrollments($r->user())->where('classroom_id',$room->id)->where('status','Activo')->with('student')->get();
        $competencies=Competency::whereIn('course_id',$room->courses()->pluck('courses.id'))->where('status','Activo')->where(fn($q)=>$q->whereNull('grade')->orWhere('grade',$room->grade))->with('course')->get();
        if($r->isMethod('put')) {
            $this->access->staff($r->user());
            if($period->status==='Cerrado') throw ValidationException::withMessages(['academic_period_id'=>'El periodo está cerrado.']);
            DB::transaction(function() use($d,$students,$competencies,$period,$room,$r) {
                foreach($d['records']??[] as $row) {
                    $c=$competencies->firstWhere('id',$row['competency_id']);
                    abort_unless($c && $students->contains('id',$row['enrollment_id']),422,'Estudiante o competencia fuera del aula.');
                    $this->access->grade($r->user(),$c->course_id,$room->id,$period->id);
                    $key=['enrollment_id'=>$row['enrollment_id'],'competency_id'=>$c->id,'academic_period_id'=>$period->id];
                    if(empty($row['level'])) { DB::table('competency_levels')->where($key)->delete(); continue; }
                    DB::table('competency_levels')->updateOrInsert($key,['level'=>$row['level'],'conclusion'=>$row['conclusion']??null,'recorded_by'=>$r->user()->id,'updated_at'=>now(),'created_at'=>now()]);
                }
            });
        }
        $published=$r->user()->accessScope()!=='padre'||$period->status==='Cerrado';
        return response()->json(['students'=>$students,'competencies'=>$competencies,'levels'=>$published?DB::table('competency_levels')->whereIn('enrollment_id',$students->pluck('id'))->where('academic_period_id',$period->id)->get():[]]);
    }
}
