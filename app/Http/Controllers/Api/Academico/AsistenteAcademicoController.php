<?php

namespace App\Http\Controllers\Api\Academico;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Services\AcademicAccess;
use App\Services\AcademicPermissions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AsistenteAcademicoController extends Controller
{
    public function __construct(private AcademicAccess $acceso, private AcademicPermissions $permisos) {}

    public function conversar(Request $request): JsonResponse
    {
        $this->acceso->staff($request->user());
        $datos = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:9'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:3000'],
        ]);
        $mensajes = $datos['messages'];
        abort_unless(end($mensajes)['role'] === 'user', 422, 'Escribe una pregunta para continuar.');
        $contexto = $this->contexto($request);
        $pregunta = mb_strtolower(trim(end($mensajes)['content']));
        $respuestaDatos = match ($pregunta) {
            '¿cuántas matrículas activas hay en mi ámbito?' => isset($contexto['matrículas_activas'])
                ? 'En tu ámbito hay '.$contexto['matrículas_activas'].' matrículas activas en el año '.$contexto['año'].'.'
                : 'Tu perfil no tiene permiso para consultar matrículas.',
            'resume la asistencia registrada del periodo activo.' => $this->resumenAsistencia($contexto),
            default => null,
        };
        if ($respuestaDatos !== null) {
            return response()->json(['answer' => $respuestaDatos, 'context' => $contexto]);
        }
        if (config('asistente.proveedor') === 'vercel') {
            return $this->conversarEnVercel($request, $mensajes, $contexto);
        }
        try {
            $respuesta = Http::connectTimeout(3)->timeout(config('asistente.espera_segundos'))->withoutRedirecting()
                ->post(rtrim(config('asistente.url'), '/').'/api/chat', [
                    'model' => config('asistente.modelo'),
                    'stream' => false,
                    'messages' => [
                        ['role' => 'system', 'content' => 'Eres el asistente de una escuela primaria. Usa «estudiante» o «estudiantes» al referirte al alumnado. Responde a la última pregunta en español con claridad. Si te piden una actividad, incluye título, objetivo, materiales sencillos, tres pasos y duración, realizables dentro del aula. Para hechos del colegio usa solo este contexto y explica qué datos faltan. El total de matrículas no equivale al total de registros diarios de asistencia. Reproduce las cifras del contexto exactamente. No inventes datos, no identifiques estudiantes y no afirmes haber ejecutado cambios. Contexto: '.json_encode($contexto, JSON_UNESCAPED_UNICODE)],
                        ...$mensajes,
                    ],
                    'options' => [
                        'temperature' => 0.2,
                        'num_predict' => 480,
                        'num_ctx' => 4096,
                        'num_gpu' => config('asistente.capas_gpu'),
                    ],
                ]);
        } catch (ConnectionException) {
            return response()->json(['message' => 'El asistente no pudo conectar con Ollama. Comprueba que esté en ejecución.'], 424);
        }
        $texto = $respuesta->json('message.content');
        if (! $respuesta->successful() || ! is_string($texto) || trim($texto) === '') {
            return response()->json(['message' => 'Ollama no pudo responder. Comprueba que el modelo configurado esté instalado.'], 424);
        }

        return response()->json(['answer' => $texto, 'context' => $contexto]);
    }

    private function conversarEnVercel(Request $request, array $mensajes, array $contexto): JsonResponse
    {
        $token = config('asistente.token_gateway') ?: $request->header('x-vercel-oidc-token');
        if (! $token || ! config('asistente.modelo_gateway')) {
            return response()->json(['message' => 'El asistente en línea aún no está configurado.'], 424);
        }
        try {
            $respuesta = Http::withToken($token)->connectTimeout(5)->timeout(35)
                ->withoutRedirecting()->post('https://ai-gateway.vercel.sh/v1/chat/completions', [
                    'model' => config('asistente.modelo_gateway'),
                    'reasoning_effort' => 'none',
                    'max_tokens' => 480,
                    'messages' => [
                        ['role' => 'system', 'content' => 'Responde en español y ofrece orientación pedagógica para primaria. Usa «estudiante» o «estudiantes» al referirte al alumnado. Usa solo los datos agregados proporcionados para hablar del colegio. No infieras identidades ni inventes cifras. Contexto: '.json_encode($contexto, JSON_UNESCAPED_UNICODE)],
                        ...$mensajes,
                    ],
                ]);
        } catch (ConnectionException) {
            return response()->json(['message' => 'No se pudo conectar con el asistente en línea.'], 424);
        }
        $texto = $respuesta->json('choices.0.message.content');
        if (! $respuesta->successful() || ! is_string($texto) || trim($texto) === '') {
            return response()->json(['message' => 'El asistente en línea no pudo responder. Puedes seguir consultando los resúmenes de asistencia y matrículas.'], 424);
        }

        return response()->json(['answer' => $texto, 'context' => $contexto]);
    }

    private function resumenAsistencia(array $contexto): string
    {
        if (empty($contexto['periodo'])) {
            return 'No hay un periodo académico activo.';
        }
        if (! isset($contexto['asistencia_del_periodo'])) {
            return 'Tu perfil no tiene permiso para consultar asistencia.';
        }
        $registros = collect($contexto['asistencia_del_periodo']);
        if ($registros->isEmpty()) {
            return 'No hay asistencia registrada en '.$contexto['periodo'].' del año '.$contexto['año'].' dentro de tu ámbito.';
        }

        return sprintf(
            '%s · %s. Se registraron %d asistencias diarias: %d presentes, %d tardanzas, %d faltas y %d ausencias justificadas. Cada registro corresponde a un estudiante y una fecha.',
            $contexto['periodo'],
            $contexto['año'],
            $registros->sum(),
            $registros->get('P', 0),
            $registros->get('T', 0),
            $registros->get('F', 0),
            $registros->get('J', 0),
        );
    }

    private function contexto(Request $request): array
    {
        $usuario = $request->user();
        $config = DB::table('school_settings')->first();
        $anio = (int) ($config->year ?? now()->year);
        $matriculas = $this->acceso->enrollments($usuario)->where('year', $anio)->where('status', 'Activo');
        $periodo = AcademicPeriod::where('status', 'Activo')
            ->whereHas('academicYear', fn ($q) => $q->where('year', $anio))->first();
        $contexto = ['año' => $anio, 'periodo' => $periodo?->name];
        if ($this->permisos->allows($usuario, 'enrollment')) {
            $contexto['matrículas_activas'] = (clone $matriculas)->count();
        }
        if ($this->permisos->allows($usuario, 'attendance') && $periodo) {
            $contexto['asistencia_del_periodo'] = DB::table('attendances')
                ->whereIn('enrollment_id', (clone $matriculas)->select('enrollments.id'))
                ->whereBetween('date', [$periodo->starts_on, $periodo->ends_on])
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $contexto['estados_asistencia'] = ['P' => 'presente', 'T' => 'tardanza', 'F' => 'falta', 'J' => 'justificada'];
        }
        if ($this->permisos->allows($usuario, 'grades') && $periodo) {
            $contexto['niveles_por_competencia'] = DB::table('competency_levels')
                ->whereIn('enrollment_id', $matriculas->select('enrollments.id'))
                ->where('academic_period_id', $periodo->id)
                ->selectRaw('level, count(*) as total')->groupBy('level')->pluck('total', 'level');
        }

        return $contexto;
    }
}
