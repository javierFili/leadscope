@php
    $tone = fn ($v) => $v === null ? '#94A3B8' : ($v >= 70 ? '#16A34A' : ($v >= 40 ? '#D97706' : '#DC2626'));
    $sevColor = ['critical' => '#B91C1C', 'high' => '#DC2626', 'medium' => '#D97706', 'low' => '#0891B2'];
    $fmtDate = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('d/m/Y H:i') : '—';
    $fmtMetric = function ($m) {
        if (! $m) return null;
        if (($m['unit'] ?? '') === 'unitless') return number_format((float) $m['value'], 2, ',', '.');
        return $m['value'] >= 1000 ? number_format($m['value'] / 1000, 1, ',', '.').' s' : round($m['value']).' ms';
    };
    $type = $d['meta']['type'];
    $summary = $d['ai']['executive_summary']['result'] ?? null;
    $commercial = $d['ai']['commercial_report']['result'] ?? null;
    $opps = $d['ai']['opportunities']['result']['opportunities'] ?? [];
    $hasAi = $summary || $commercial || $opps;
    $findings = $type === 'executive_summary' ? array_slice($d['findings'], 0, 5) : $d['findings'];
@endphp
<!DOCTYPE html>
<html lang="{{ $d['meta']['language'] }}">
<head>
<meta charset="utf-8">
<title>{{ $t[$type] }} — {{ $d['company']['name'] }}</title>
<style>
    @page { margin: 22mm 16mm 20mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1F2937; line-height: 1.45; }
    h1, h2, h3 { color: #111827; margin: 0; }
    h2 { font-size: 14pt; margin: 0 0 8pt; padding-bottom: 4pt; border-bottom: 2px solid #2563EB; }
    h3 { font-size: 10.5pt; margin: 0 0 3pt; }
    p { margin: 0 0 6pt; }
    .muted { color: #64748B; }
    .small { font-size: 8pt; }
    .section { margin-bottom: 16pt; }
    .page-break { page-break-before: always; }
    #footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #94A3B8; border-top: 1px solid #E2E8F0; padding-top: 4pt; }
    #footer .page:after { content: counter(page); }
    /* Cover */
    .cover { height: 245mm; position: relative; }
    .cover-band { background: #111827; color: #fff; padding: 26pt 24pt; border-radius: 8pt; }
    .brand { font-size: 9pt; letter-spacing: 2pt; text-transform: uppercase; color: #93C5FD; }
    .cover h1 { color: #fff; font-size: 24pt; margin-top: 14pt; }
    .cover .company { font-size: 16pt; color: #E5E7EB; margin-top: 6pt; }
    .cover-meta { margin-top: 26pt; }
    .cover-meta td { padding: 4pt 10pt 4pt 0; vertical-align: top; }
    .cover-scores { margin-top: 30pt; width: 100%; }
    .score-box { border: 1px solid #E2E8F0; border-radius: 8pt; padding: 12pt; text-align: center; width: 48%; }
    .score-circle { width: 70pt; height: 70pt; border-radius: 35pt; border: 6pt solid #2563EB; margin: 0 auto 6pt; text-align: center; }
    .score-circle span { display: block; font-size: 22pt; font-weight: bold; line-height: 1; padding-top: 20pt; }
    .cover-foot { position: absolute; bottom: 0; left: 0; right: 0; font-size: 8pt; color: #64748B; }
    /* Tables & bars */
    table { width: 100%; border-collapse: collapse; }
    .data th { text-align: left; font-size: 7.5pt; text-transform: uppercase; color: #64748B; background: #F8FAFC; padding: 5pt 6pt; border-bottom: 1px solid #E2E8F0; }
    .data td { padding: 5pt 6pt; border-bottom: 1px solid #F1F5F9; vertical-align: top; }
    .bar-track { background: #F1F5F9; height: 8pt; border-radius: 4pt; width: 100%; }
    .bar { height: 8pt; border-radius: 4pt; }
    .pill { display: inline-block; padding: 1pt 6pt; border-radius: 8pt; font-size: 7.5pt; color: #fff; }
    .finding { border-left: 3pt solid #CBD5E1; padding: 6pt 8pt; margin-bottom: 8pt; background: #FCFDFE; page-break-inside: avoid; }
    .label { font-size: 7pt; text-transform: uppercase; color: #94A3B8; letter-spacing: .5pt; }
    .callout { background: #EFF6FF; border: 1px solid #DBEAFE; border-radius: 6pt; padding: 8pt 10pt; color: #1E3A8A; }
    ul { margin: 2pt 0 6pt 14pt; padding: 0; }
    li { margin-bottom: 2pt; }
</style>
</head>
<body>
<div id="footer">
    <table><tr>
        <td>{{ $d['meta']['sender_company'] }} · {{ $t[$type] }} · {{ $d['company']['name'] }}</td>
        <td style="text-align:right">{{ $t['version'] }} {{ $d['meta']['version'] }} · {{ $t['page'] }} <span class="page"></span></td>
    </tr></table>
</div>

{{-- ============ COVER ============ --}}
<div class="cover">
    <div class="cover-band">
        <div class="brand">{{ $d['meta']['sender_company'] }}</div>
        <h1>{{ $t[$type] }}</h1>
        <div class="company">{{ $d['company']['name'] }}</div>
    </div>
    <table class="cover-meta">
        <tr><td class="muted">{{ $t['prepared_for'] }}</td><td><strong>{{ $d['company']['name'] }}</strong>@if($d['company']['category']) · {{ $d['company']['category'] }}@endif<br>{{ $d['company']['address'] }}</td></tr>
        <tr><td class="muted">{{ $t['analyzed_site'] }}</td><td>{{ $d['analysis']['url'] ?? $d['company']['website'] ?? $t['not_available'] }}</td></tr>
        <tr><td class="muted">{{ $t['generated'] }}</td><td>{{ $fmtDate($d['meta']['generated_at']) }} · {{ $t['version'] }} {{ $d['meta']['version'] }}</td></tr>
    </table>
    <table class="cover-scores"><tr>
        @php
            $coverScores = $type === 'consolidated'
                ? ['website' => ['security_score', $d['consolidated']['security'] ?? null], 'opportunity' => ['bo_score', $d['consolidated']['opportunity'] ?? null]]
                : ['website' => ['website_score', $d['scores']['website']], 'opportunity' => ['opportunity_score', $d['scores']['opportunity']]];
        @endphp
        @foreach ($coverScores as $key => [$label, $s])
            @php $v = $s['score'] ?? null; @endphp
            <td class="score-box">
                <div class="score-circle" style="border-color: {{ $key === 'website' ? $tone($v) : '#2563EB' }}"><span>{{ $v ?? '—' }}</span></div>
                <strong>{{ $t[$label] }}</strong><br>
                <span class="muted small">{{ $s ? number_format($s['coverage'], 0).'% '.$t['coverage'] : $t['not_available'] }}</span>
            </td>
            @if ($key === 'website')<td style="width:4%"></td>@endif
        @endforeach
    </tr></table>
    <div class="cover-foot">{{ $t['disclaimer'] }}</div>
</div>

@if ($type === 'consolidated')
    @include('reports::pdf.consolidated')
@else
{{-- ============ SUMMARY ============ --}}
<div class="page-break section">
    <h2>{{ $t['summary'] }}</h2>
    @if ($commercial)
        <p><strong>{{ $commercial['title'] }}</strong></p>
        <p>{{ $commercial['overview'] }}</p>
        <p>{{ $commercial['current_situation'] }}</p>
    @elseif ($summary)
        <p>{{ $summary['summary'] }}</p>
        @if (! empty($summary['main_problems']))
            <h3>{{ $t['findings'] }}</h3>
            <ul>@foreach ($summary['main_problems'] as $p)<li><strong>{{ $p['title'] }}</strong> — {{ $p['detail'] }}</li>@endforeach</ul>
        @endif
        @if (! empty($summary['strengths']))
            <h3>{{ $t['strengths'] }}</h3>
            <ul>@foreach ($summary['strengths'] as $p)<li><strong>{{ $p['title'] }}</strong> — {{ $p['detail'] }}</li>@endforeach</ul>
        @endif
    @else
        <p>{{ $d['company']['name'] }}: {{ $t['website_score'] }} {{ $d['scores']['website']['score'] ?? '—' }}/100, {{ $t['opportunity_score'] }} {{ $d['scores']['opportunity']['score'] ?? '—' }}/100. {{ count($d['findings']) }} {{ strtolower($t['findings']) }}.</p>
    @endif
    @if (! empty($d['scores']['opportunity']['reasons']))
        <div class="callout"><strong>{{ $t['reasons'] }}</strong>
            <ul>@foreach ($d['scores']['opportunity']['reasons'] as $r)<li>{{ $r }}</li>@endforeach</ul>
        </div>
    @endif
</div>

{{-- ============ INDICATORS ============ --}}
@if ($d['analysis'] && $type !== 'executive_summary')
<div class="section">
    <h2>{{ $t['indicators'] }}</h2>
    @if ($d['scores']['website'])
        <table class="data" style="margin-bottom:10pt">
            <tr><th style="width:38%">{{ $t['website_score'] }}</th><th style="width:12%">%</th><th></th><th style="width:10%"></th></tr>
            @foreach ($d['scores']['website']['factors'] as $f)
                <tr>
                    <td>{{ $f['label'] }}</td><td class="muted">{{ $f['weight'] }}%</td>
                    <td>@if ($f['available'])<div class="bar-track"><div class="bar" style="width: {{ $f['value'] }}%; background: {{ $tone($f['value']) }}"></div></div>@else<span class="muted small">{{ $t['not_available'] }}</span>@endif</td>
                    <td style="text-align:right"><strong>{{ $f['available'] ? round($f['value']) : '—' }}</strong></td>
                </tr>
            @endforeach
        </table>
    @endif

    <h3>{{ $t['categories'] }}</h3>
    <table class="data" style="margin-bottom:10pt">
        <tr><th></th>@foreach (['mobile', 'desktop'] as $s)<th>{{ $t[$s] }}</th>@endforeach</tr>
        @foreach (['performance', 'accessibility', 'best_practices', 'seo'] as $cat)
            <tr><td>{{ $t[$cat] }}</td>
            @foreach (['mobile', 'desktop'] as $s)
                @php $v = $d['analysis']['strategies'][$s]['scores'][$cat] ?? null; @endphp
                <td>@if ($v !== null)<table><tr><td style="width:75%;padding:0"><div class="bar-track"><div class="bar" style="width: {{ $v }}%; background: {{ $tone($v) }}"></div></div></td><td style="padding:0 0 0 6pt"><strong>{{ $v }}</strong></td></tr></table>@else<span class="muted small">{{ $t['not_available'] }}</span>@endif</td>
            @endforeach</tr>
        @endforeach
    </table>

    <h3>{{ $t['metrics'] }}</h3>
    <table class="data">
        <tr><th>{{ $t['metric'] }}</th><th>{{ $t['mobile'] }} · {{ $t['lab'] }}</th><th>{{ $t['mobile'] }} · {{ $t['field'] }}</th><th>{{ $t['desktop'] }} · {{ $t['lab'] }}</th></tr>
        @foreach (['lcp' => 'LCP', 'inp' => 'INP', 'cls' => 'CLS', 'fcp' => 'FCP', 'ttfb' => 'TTFB', 'speed_index' => 'Speed Index', 'tbt' => 'TBT'] as $k => $name)
            @php
                $ml = $d['analysis']['strategies']['mobile']['lab'][$k] ?? null;
                $mf = $d['analysis']['strategies']['mobile']['field'][$k] ?? null;
                $dl = $d['analysis']['strategies']['desktop']['lab'][$k] ?? null;
            @endphp
            @if ($ml || $mf || $dl)
            <tr><td><strong>{{ $name }}</strong></td>
                @foreach ([$ml, $mf, $dl] as $m)
                    <td>@if ($m)<span style="color: {{ ['good' => '#16A34A', 'needs_improvement' => '#D97706', 'poor' => '#DC2626'][$m['rating']] ?? '#1F2937' }}">{{ $fmtMetric($m) }}</span>@else<span class="muted small">{{ $t['not_available'] }}</span>@endif</td>
                @endforeach
            </tr>
            @endif
        @endforeach
    </table>
</div>
@endif

{{-- ============ FINDINGS ============ --}}
<div class="page-break section">
    <h2>{{ $t['findings'] }}</h2>
    @forelse ($commercial['key_findings'] ?? $findings as $f)
        @php $sev = $f['severity'] ?? 'low'; @endphp
        <div class="finding" style="border-left-color: {{ $sevColor[$sev] ?? '#CBD5E1' }}">
            <table><tr>
                <td><h3>{{ $f['title'] }}</h3></td>
                <td style="text-align:right;width:25%"><span class="pill" style="background: {{ $sevColor[$sev] ?? '#64748B' }}">{{ $t[$sev] ?? $sev }}</span></td>
            </tr></table>
            <p>{{ $f['explanation'] ?? $f['description'] }}</p>
            @isset($f['evidence'])<div class="label">{{ $t['evidence'] }}</div><p>{{ $f['evidence'] }}</p>@endisset
            @isset($f['recommendation'])<div class="label">{{ $t['recommendation'] }}</div><p>{{ $f['recommendation'] }}</p>@endisset
        </div>
    @empty
        <p class="muted">{{ $t['no_findings'] }}</p>
    @endforelse
</div>

{{-- ============ RECOMMENDATIONS & OPPORTUNITIES ============ --}}
<div class="section">
    @if (! empty($commercial['recommended_actions']) || ! empty($summary['recommendations']))
        <h2>{{ $t['recommendations'] }}</h2>
        <table class="data">
            @foreach ($commercial['recommended_actions'] ?? $summary['recommendations'] as $r)
                <tr><td style="width:30%"><strong>{{ $r['title'] }}</strong><br><span class="pill" style="background:#2563EB">{{ $t[$r['priority']] ?? $r['priority'] }}</span></td>
                    <td>{{ $r['description'] ?? $r['detail'] }}@isset($r['expected_impact'])<br><span class="muted small">{{ $r['expected_impact'] }}</span>@endisset</td></tr>
            @endforeach
        </table>
    @endif

    @if ($opps && $type !== 'website_analysis')
        <h2 style="margin-top:14pt">{{ $t['opportunities'] }}</h2>
        @if ($commercial)<p>{{ $commercial['opportunity_summary'] }}</p>@endif
        <table class="data">
            <tr><th>{{ $t['opportunities'] }}</th><th>{{ $t['evidence'] }}</th><th style="width:14%">{{ $t['confidence'] }}</th></tr>
            @foreach ($opps as $o)
                <tr><td><strong>{{ $o['title'] }}</strong><br><span class="muted small">{{ $o['expected_benefit'] }}</span></td><td>{{ $o['rationale'] }}</td><td>{{ round($o['confidence'] * 100) }}%</td></tr>
            @endforeach
        </table>
    @endif
</div>

{{-- ============ SOURCES ============ --}}
<div class="section" style="page-break-inside: avoid">
    <h2>{{ $t['sources'] }}</h2>
    <ul>@foreach ($d['sources'] as $s)<li>{{ $s }}</li>@endforeach</ul>
    @if ($d['analysis'])
        <p class="small muted">{{ $t['analyzed_site'] }}: {{ $d['analysis']['url'] }} · {{ $fmtDate($d['analysis']['analyzed_at']) }} · Lighthouse {{ $d['analysis']['strategies']['mobile']['lighthouse_version'] ?? $d['analysis']['strategies']['desktop']['lighthouse_version'] ?? '—' }}</p>
    @endif
    @if (! empty($commercial['methodology_note']))<p class="small">{{ $commercial['methodology_note'] }}</p>@endif
    @php $limits = array_merge($commercial['data_limitations'] ?? [], $summary['unavailable_information'] ?? []); @endphp
    @if ($limits)
        <h3>{{ $t['limitations'] }}</h3>
        <ul>@foreach (array_unique($limits) as $l)<li class="small">{{ $l }}</li>@endforeach</ul>
    @endif
    @if ($hasAi)<p class="small muted">{{ $t['ai_note'] }}</p>@endif
    <p class="small muted">{{ $t['generated'] }} {{ $fmtDate($d['meta']['generated_at']) }} · {{ $t['version'] }} {{ $d['meta']['version'] }} · {{ $t['disclaimer'] }}</p>
</div>
@endif
</body>
</html>
