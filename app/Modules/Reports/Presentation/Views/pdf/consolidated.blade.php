{{-- Consolidated report (security + technical + business opportunity). Data comes from report_versions.data_snapshot. --}}
@php
    $c = $d['consolidated'];
    $lang = $d['meta']['language'];
    $sec = $c['security'];
    $tec = $c['technical'];
    $opp = $c['opportunity'];
    $ai = $c['commercial_ai']['result'] ?? null;
    $sevColor = $sevColor + ['info' => '#64748B'];
    $classLabel = ['high' => $t['class_high'], 'medium' => $t['class_medium'], 'low' => $t['class_low'], 'not_prioritized' => $t['class_not_prioritized'], 'insufficient_data' => $t['class_insufficient']];
    $evidenceText = function (array $ev) {
        $parts = [];
        foreach ($ev as $k => $v) {
            if ($v === null || $v === '' || $v === [] || in_array($k, ['website_analysis', 'provider', 'analyzed_at'], true)) continue;
            $parts[] = $k.': '.(is_array($v) ? implode(', ', array_map(fn ($x) => is_array($x) ? json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : var_export($x, true), array_slice($v, 0, 5))) : (is_bool($v) ? ($v ? 'true' : 'false') : $v));
        }
        return mb_substr(implode(' · ', $parts), 0, 400);
    };
    $priority = collect(array_merge($sec['findings'] ?? [], $tec['findings'] ?? []))->filter(fn ($f) => in_array($f['severity'], ['critical', 'high'], true))->take(8);
@endphp

{{-- 1-2. Business data & executive summary --}}
<div class="page-break section">
    <h2>1. {{ $t['business_data'] }}</h2>
    <table class="data" style="margin-bottom:10pt">
        <tr><td style="width:30%" class="muted">{{ $t['prepared_for'] }}</td><td><strong>{{ $d['company']['name'] }}</strong>@if($d['company']['category']) · {{ $d['company']['category'] }}@endif</td></tr>
        <tr><td class="muted">{{ $t['address'] }}</td><td>{{ $d['company']['address'] ?? $t['not_available'] }}</td></tr>
        <tr><td class="muted">{{ $t['analyzed_site'] }}</td><td>{{ $d['company']['website'] ?? $t['not_available'] }}</td></tr>
    </table>

    <h2>2. {{ $t['executive_summary'] }}</h2>
    @if ($ai)
        <p>{{ $ai['summary'] }}</p>
        <p class="muted">{{ $ai['business_profile'] }}</p>
    @else
        <p>{{ $t['deterministic_summary'] }}</p>
    @endif
    <table class="data" style="margin-top:6pt">
        <tr><th>{{ $t['indicator'] }}</th><th>{{ $t['value'] }}</th><th>{{ $t['coverage'] }}</th></tr>
        <tr><td>{{ $t['security_score'] }}</td><td><strong>{{ $sec['score'] ?? '—' }}</strong>/100</td><td>{{ $sec ? round($sec['coverage']).'%' : $t['not_available'] }}</td></tr>
        <tr><td>{{ $t['technical_score'] }}</td><td><strong>{{ $tec['score'] ?? '—' }}</strong>/100</td><td>{{ $tec ? round($tec['coverage']).'%' : $t['not_available'] }}</td></tr>
        <tr><td>{{ $t['bo_score'] }}</td><td><strong>{{ $opp['score'] ?? '—' }}</strong>/100 @if($opp)· {{ $classLabel[$opp['classification']] ?? $opp['classification'] }}@endif</td><td>{{ $opp ? round($opp['coverage']).'%' : $t['not_available'] }}</td></tr>
    </table>
    <p class="small muted" style="margin-top:6pt">{{ $t['score_disclaimer'] }}</p>
</div>

{{-- 3-4. Security and technical assessments --}}
@foreach (['security' => [$sec, '3. '.$t['security_assessment']], 'technical' => [$tec, '4. '.$t['technical_assessment']]] as $key => [$s, $title])
<div class="page-break section">
    <h2>{{ $title }}</h2>
    @if (! $s)
        <p class="muted">{{ $t['not_executed'] }}</p>
    @else
        <p class="small muted">{{ $t['assessed_on'] }} {{ $fmtDate($s['finished_at']) }} · {{ $t['coverage'] }} {{ round($s['coverage']) }}% · {{ $t['confidence'] }} {{ round(($s['confidence'] ?? 0) * 100) }}% · {{ $t['scoring_version'] }} {{ $s['scoring_version'] }} / {{ $t['profile'] }} v{{ $s['profile_version'] }}@if($s['stale']) · <strong>{{ $t['stale'] }}</strong>@endif</p>
        @if ($key === 'security')<div class="callout small" style="margin-bottom:8pt">{{ $t['not_pentest'] }}</div>@endif
        <table class="data" style="margin-bottom:10pt">
            <tr><th style="width:40%">{{ $t['category'] }}</th><th style="width:10%">%</th><th></th><th style="width:10%"></th></tr>
            @foreach ($s['categories'] as $cat)
                <tr><td>{{ $cat['label'] }}</td><td class="muted">{{ $cat['weight'] }}%</td>
                    <td>@if ($cat['available'])<div class="bar-track"><div class="bar" style="width: {{ $cat['value'] }}%; background: {{ $tone($cat['value']) }}"></div></div>@else<span class="muted small">{{ $t['not_evaluated'] }}</span>@endif</td>
                    <td style="text-align:right"><strong>{{ $cat['available'] ? round($cat['value']) : '—' }}</strong></td></tr>
            @endforeach
        </table>
        <p class="small">@foreach ($s['by_severity'] as $sev => $n)<span class="pill" style="background: {{ $sevColor[$sev] ?? '#64748B' }}">{{ $t[$sev] ?? $sev }}: {{ $n }}</span> @endforeach</p>
        @forelse ($s['findings'] as $f)
            <div class="finding" style="border-left-color: {{ $sevColor[$f['severity']] ?? '#CBD5E1' }}">
                <table><tr><td><h3>{{ $f['title'] }}</h3><span class="muted small">{{ $f['category'] }}@if($f['affected']) · {{ $f['affected'] }}@endif</span></td>
                    <td style="text-align:right;width:25%"><span class="pill" style="background: {{ $sevColor[$f['severity']] ?? '#64748B' }}">{{ $t[$f['severity']] ?? $f['severity'] }}</span></td></tr></table>
                @if ($f['description'])<p>{{ $f['description'] }}</p>@endif
                @if ($f['evidence'])<div class="label">{{ $t['evidence'] }}</div><p class="small">{{ $evidenceText($f['evidence']) }}</p>@endif
                @if ($f['recommendation'])<div class="label">{{ $t['recommendation'] }}</div><p>{{ $f['recommendation'] }}</p>@endif
                <p class="small muted">{{ $t['confidence'] }} {{ round($f['confidence'] * 100) }}% · {{ $f['analyzer'] }}@if($f['reference']) · {{ $f['reference'] }}@endif</p>
            </div>
        @empty
            <p class="muted">{{ $t['no_findings'] }}</p>
        @endforelse
    @endif
</div>
@endforeach

{{-- 5-7. Business opportunity, signals, services --}}
<div class="page-break section">
    <h2>5. {{ $t['bo_analysis'] }}</h2>
    @if (! $opp)
        <p class="muted">{{ $t['not_executed'] }}</p>
    @else
        <p><strong>{{ $t['bo_score'] }}: {{ $opp['score'] ?? '—' }}/100</strong> · {{ $classLabel[$opp['classification']] ?? $opp['classification'] }} · {{ $t['coverage'] }} {{ round($opp['coverage']) }}%</p>
        <p class="small muted">{{ $t['formula'] }} · {{ $t['scoring_version'] }} {{ $opp['scoring_version'] }} / {{ $t['profile'] }} v{{ $opp['profile_version'] }}</p>
        <table class="data" style="margin-bottom:10pt">
            <tr><th>{{ $t['dimension'] }}</th><th>{{ $t['weight'] }}</th><th>{{ $t['value'] }}</th><th>{{ $t['contribution'] }}</th></tr>
            @foreach ($opp['dimensions'] as $dim)
                <tr><td>{{ $dim['label'] }}<br><span class="muted small">{{ $dim['detail'] }}</span></td><td>{{ $dim['weight'] }}%</td><td>{{ $dim['available'] ? round($dim['value']) : $t['not_available'] }}</td><td>{{ $dim['contribution'] ?? '—' }}</td></tr>
            @endforeach
        </table>
        <p class="small muted">{{ $t['contact_not_authorization'] }}</p>

        <h2 style="margin-top:12pt">6. {{ $t['opportunities_detected'] }}</h2>
        @forelse ($opp['signals'] as $sig)
            <div class="finding" style="border-left-color:#2563EB">
                <h3>{{ $sig['name'] }} <span class="pill" style="background:#2563EB">{{ $t[$sig['priority']] ?? $sig['priority'] }}</span></h3>
                <p class="small">{{ $t['need'] }}: {{ $sig['need'] }} · {{ $t['confidence'] }} {{ round($sig['confidence'] * 100) }}%</p>
                <p class="small muted">{{ $t['evidence'] }}: {{ implode('; ', array_slice($sig['evidence'], 0, 5)) }}</p>
            </div>
        @empty
            <p class="muted">{{ $t['no_signals'] }}</p>
        @endforelse

        <h2 style="margin-top:12pt">7. {{ $t['recommended_services'] }}</h2>
        @if ($opp['services'])
            <table class="data">
                @foreach ($opp['services'] as $svc)
                    @php $arg = collect($ai['proposed_services'] ?? [])->firstWhere('service_code', $svc['code']); @endphp
                    <tr><td style="width:32%"><strong>{{ $svc['name'] }}</strong></td><td>{{ $arg['argument'] ?? '' }}<br><span class="muted small">{{ $t['from_signals'] }}: {{ implode(', ', $svc['signals']) }}</span></td></tr>
                @endforeach
            </table>
        @else
            <p class="muted">{{ $t['no_signals'] }}</p>
        @endif
    @endif
</div>

{{-- 8. Priority recommendations --}}
<div class="section">
    <h2>8. {{ $t['priority_recommendations'] }}</h2>
    @if ($ai && ! empty($ai['improvement_proposal']))<p>{{ $ai['improvement_proposal'] }}</p>@endif
    @forelse ($priority as $f)
        <p><span class="pill" style="background: {{ $sevColor[$f['severity']] }}">{{ $t[$f['severity']] }}</span> <strong>{{ $f['title'] }}</strong> — {{ $f['recommendation'] }}</p>
    @empty
        <p class="muted">{{ $t['no_priority'] }}</p>
    @endforelse
</div>

{{-- 9-10. Limitations, dates and sources --}}
<div class="section" style="page-break-inside: avoid">
    <h2>9. {{ $t['limitations'] }}</h2>
    <ul>
        <li class="small">{{ $t['not_pentest'] }}</li>
        <li class="small">{{ $t['automated_limits'] }}</li>
        <li class="small">{{ $t['no_ranking_claim'] }}</li>
        @foreach (array_slice(array_merge($sec['not_evaluated'] ?? [], $tec['not_evaluated'] ?? []), 0, 12) as $l)<li class="small">{{ $l }}</li>@endforeach
        @foreach ($ai['limitations'] ?? [] as $l)<li class="small">{{ $l }}</li>@endforeach
    </ul>
    <h2>10. {{ $t['dates_sources'] }}</h2>
    <ul>@foreach ($d['sources'] as $s)<li class="small">{{ __($s, [], $lang) }}</li>@endforeach</ul>
    <p class="small muted">
        @if($sec){{ $t['security_assessment'] }}: {{ $fmtDate($sec['finished_at']) }} · @endif
        @if($tec){{ $t['technical_assessment'] }}: {{ $fmtDate($tec['finished_at']) }} · @endif
        @if($opp){{ $t['bo_analysis'] }}: {{ $fmtDate($opp['computed_at']) }}@endif
    </p>
    @if ($ai)<p class="small muted">{{ $t['ai_note'] }}</p>@endif
    <p class="small muted">{{ $t['generated'] }} {{ $fmtDate($d['meta']['generated_at']) }} · {{ $t['version'] }} {{ $d['meta']['version'] }} · {{ $t['disclaimer'] }}</p>
</div>
