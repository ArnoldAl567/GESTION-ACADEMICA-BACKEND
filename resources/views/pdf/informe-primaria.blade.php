<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
@page{margin:25px 28px}body{font-family:DejaVu Sans,sans-serif;font-size:8px;color:#111}h1{text-align:center;font-size:11px}table{border-collapse:collapse;width:100%;table-layout:fixed}td,th{border:1px solid #666;padding:4px;vertical-align:middle;overflow-wrap:break-word}th{background:#ddd;font-size:7px}thead{display:table-header-group}tr{page-break-inside:avoid}.nivel{text-align:center;font-weight:bold}.datos{width:80%;margin:12px auto}.datos td{padding:5px}.logo{position:absolute;right:0;top:12px;height:85px}.firmas td{border:0;text-align:center;padding-top:50px}.leyenda{margin-top:15px}.pie{position:fixed;bottom:-10px;right:0;font-size:7px}
</style></head><body>
<h1>INFORME DE PROGRESO DE LAS COMPETENCIAS DEL ESTUDIANTE - {{ $libreta['classroom']->year }}</h1>
@if(is_file($logo))<img class="logo" src="{{$logo}}">@endif
<table class="datos"><tr><td>Nivel: Primaria</td><td>Institución educativa: {{ $institucion->name }}</td></tr><tr><td>Grado: {{$libreta['classroom']->grade}}°</td><td>Sección: {{$libreta['classroom']->section}}</td></tr><tr><td colspan="2">Apellidos y nombres: {{$libreta['student']->name}}</td></tr><tr><td>Código interno: S{{$libreta['student']->id}}</td><td>DNI: {{$libreta['student']->dni}}</td></tr></table>
@php
    $anchoPeriodo = 56 / max(1, $periodos->count());
    $anchoConclusion = $anchoPeriodo - 4;
@endphp
<table class="competencias">
    <thead>
        <tr>
            <th style="width:12%">Área curricular</th>
            <th style="width:24%">Competencias</th>
            @foreach($periodos as $p)
                <th style="width:4%">NL</th>
                <th style="width:{{ $anchoConclusion }}%">{{ mb_strtoupper($p->name) }}<br>Conclusión descriptiva</th>
            @endforeach
            <th style="width:8%">NL al finalizar el periodo lectivo</th>
        </tr>
    </thead>
    <tbody>
        {{-- La primera columna se une visualmente sin rowspan para conservar la paginación. --}}
        @foreach($competencias->groupBy('course_id') as $grupo)
        @foreach($grupo as $c)
            <tr>
                <td style="width:12%;border-top:{{ $loop->first ? '1px solid #666' : '0' }};border-bottom:{{ $loop->last ? '1px solid #666' : '0' }}">
                    @if($loop->index === intdiv($grupo->count(), 2))
                        {{ mb_strtoupper($c->course->name) }}
                    @endif
                </td>
                <td style="width:24%">{{ $c->name }}</td>
                @foreach($periodos as $p)
                    @php
                        $n = $niveles->first(fn($item) => $item->competency_id == $c->id && $item->academic_period_id == $p->id);
                    @endphp
                    <td class="nivel" style="width:4%">{{ $n->level ?? '' }}</td>
                    <td style="width:{{ $anchoConclusion }}%">{{ $n->conclusion ?? '' }}</td>
                @endforeach
                <td class="nivel" style="width:8%">
                    @if($periodos->last()?->status === 'Cerrado')
                        {{ $niveles->first(fn($item) => $item->competency_id == $c->id && $item->academic_period_id == $periodos->last()->id)->level ?? '' }}
                    @endif
                </td>
            </tr>
        @endforeach
        @endforeach
    </tbody>
</table>
<table class="leyenda"><tr><td><b>AD — LOGRO DESTACADO</b></td><td>Evidencia aprendizajes superiores a los esperados en la competencia.</td></tr><tr><td><b>A — LOGRO ESPERADO</b></td><td>Alcanza el nivel esperado respecto de la competencia.</td></tr><tr><td><b>B — EN PROCESO</b></td><td>Se aproxima al nivel esperado y requiere acompañamiento.</td></tr><tr><td><b>C — EN INICIO</b></td><td>Requiere mayor tiempo y acompañamiento para desarrollar la competencia.</td></tr></table>
<p><b>Comentario general:</b> {{$libreta['descriptive_conclusion']}}</p><p><b>Conducta:</b> {{$libreta['conduct']}}</p>
<table><tr><th>Periodo consultado</th><th>Faltas</th><th>Justificadas</th><th>Tardanzas</th></tr><tr><td>{{$libreta['academic_period']->name}}</td><td>{{$libreta['attendance_detail']['absent']}}</td><td>{{$libreta['attendance_detail']['justified']}}</td><td>{{$libreta['attendance_detail']['late']}}</td></tr></table>
<table class="firmas">
    <tr>
        <td>____________________________<br>{{ $institucion->tutor_signature_label ?: 'Firma del docente o tutor(a)' }}</td>
        <td>____________________________<br>{{ $institucion->director_name }}<br>{{ $institucion->director_title ?: 'Dirección' }}</td>
    </tr>
</table>
<p>Fecha de emisión: {{ now()->format('d/m/Y') }}</p>
<div class="pie">{{ $institucion->report_card_footer ?: $institucion->name }}</div>
</body></html>
