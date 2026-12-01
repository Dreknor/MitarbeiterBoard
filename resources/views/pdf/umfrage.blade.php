@php
    use App\Models\Umfragen\Umfrage;
    use App\Models\Umfragen\UmfrageFrage;
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Umfrage – {{ $umfrage->titel }}</title>
    <style>
        @page { margin: 18mm 18mm 22mm 20mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1f2937; line-height: 1.4; }
        .kopf { width: 100%; border-collapse: collapse; margin-bottom: 7mm; }
        .kopf td { vertical-align: top; padding: 0; }
        .kopf img { height: 18mm; }
        .kopf .schule { text-align: right; font-size: 8pt; color: #4b5563; line-height: 1.45; }
        .kopf .schule b { display: block; font-size: 11pt; color: #111827; margin-bottom: 0.8mm; }
        .kopf-linie { border: 0; border-top: 1.4pt solid #1E40AF; margin: 0 0 8mm 0; }
        .titel { font-size: 16pt; font-weight: bold; color: #111827; margin: 0; }
        .untertitel { font-size: 10pt; color: #4b5563; margin: 1mm 0 5mm 0; }
        .eckdaten { width: 100%; border-collapse: collapse; background: #f8fafc; border: 0.6pt solid #e2e8f0; margin-bottom: 7mm; }
        .eckdaten td { padding: 1.6mm 3mm; vertical-align: top; border-bottom: 0.6pt solid #eef2f6; }
        .eckdaten .label { width: 40mm; color: #64748b; font-size: 8.5pt; }
        .frage { margin-bottom: 6mm; page-break-inside: avoid; }
        .frage h2 { font-size: 10.5pt; margin: 0 0 2mm 0; color: #111827; }
        .frage .art { font-size: 8pt; color: #6b7280; font-weight: normal; }
        table.werte { width: 100%; border-collapse: collapse; }
        table.werte td { padding: 1.2mm 2mm; vertical-align: middle; border-bottom: 0.6pt solid #eef2f6; }
        table.werte .text { width: 48%; }
        table.werte .zahl { width: 14%; text-align: right; white-space: nowrap; }
        .balken { height: 3mm; background: #e5e7eb; border-radius: 1.5mm; }
        .balken span { display: block; height: 3mm; background: #3b82f6; border-radius: 1.5mm; }
        .namen { font-size: 7.5pt; color: #6b7280; }
        .zitat { border-left: 1.4pt solid #cbd5e1; padding: 1mm 0 1mm 3mm; margin: 0 0 1.5mm 0; white-space: pre-line; }
        .muted { color: #6b7280; font-size: 8pt; }
    </style>
</head>
<body>
    <table class="kopf">
        <tr>
            <td>@if($kopf['logo'])<img src="{{ $kopf['logo'] }}" alt="">@endif</td>
            <td class="schule">
                <b>{{ $kopf['name'] }}</b>
                @foreach($kopf['adresse'] as $zeile){{ $zeile }}<br>@endforeach
                @if($kopf['kontakt']){{ $kopf['kontakt'] }}@endif
            </td>
        </tr>
    </table>
    <hr class="kopf-linie">

    <p class="titel">Umfrage: {{ $umfrage->titel }}</p>
    <p class="untertitel">Thema „{{ $umfrage->theme->theme }}“@if($umfrage->theme->group) · Gruppe {{ $umfrage->theme->group->name }}@endif</p>

    <table class="eckdaten">
        <tr><td class="label">Art</td><td>{{ $umfrage->anonym ? 'Anonym – Antworten ohne Namen gespeichert' : ($ergebnisse['namen'] ? 'Namentlich (mit Namen)' : 'Namentlich (Summen ohne Namen)') }}</td></tr>
        <tr><td class="label">Erstellt von</td><td>{{ $umfrage->ersteller?->name ?? '–' }}</td></tr>
        <tr><td class="label">Zeitraum</td><td>{{ $umfrage->start_at->format('d.m.Y H:i') }} – {{ $umfrage->endeZeitpunkt()?->format('d.m.Y H:i') ?? 'offen' }} ({{ $umfrage->statusLabel() }})</td></tr>
        <tr><td class="label">Teilnahme</td><td>{{ $stand['teilgenommen'] }} von {{ $stand['berechtigt'] }} Teilnahmeberechtigten</td></tr>
        @if($umfrage->texte_geaendert_at)
            <tr><td class="label">Hinweis</td><td>Texte nach den ersten Antworten geändert am {{ $umfrage->texte_geaendert_at->format('d.m.Y H:i') }}{{ $umfrage->texteGeaendertVon ? ' von '.$umfrage->texteGeaendertVon->name : '' }} (Antwortmöglichkeiten unverändert)</td></tr>
        @endif
        <tr><td class="label">Stand</td><td>{{ $erstellt->format('d.m.Y H:i') }} Uhr</td></tr>
    </table>

    @foreach($ergebnisse['fragen'] as $nr => $frage)
        <div class="frage">
            <h2>{{ $nr + 1 }}. {{ $frage['text'] }} <span class="art">({{ UmfrageFrage::TYPEN[$frage['typ']] ?? '' }} · {{ $frage['antworten'] }} beantwortet{{ $frage['ohne_angabe'] > 0 ? ', '.$frage['ohne_angabe'].' ohne Angabe' : '' }})</span></h2>

            @if($frage['skala'])
                <p class="muted">Durchschnitt: {{ $frage['skala']['mittel'] !== null ? number_format($frage['skala']['mittel'], 1, ',', '') : '–' }} aus {{ $frage['skala']['anzahl'] }} Antworten @if($frage['skala']['min'] || $frage['skala']['max']) · 1 = {{ $frage['skala']['min'] }}, 5 = {{ $frage['skala']['max'] }}@endif</p>
                <table class="werte">
                    @foreach($frage['skala']['verteilung'] as $v)
                        <tr>
                            <td class="text">{{ $v['wert'] }}@if(! empty($v['namen']))<br><span class="namen">{{ implode(', ', $v['namen']) }}</span>@endif</td>
                            <td><div class="balken"><span style="width: {{ $v['prozent'] }}%"></span></div></td>
                            <td class="zahl">{{ $v['anzahl'] }} ({{ $v['prozent'] }} %)</td>
                        </tr>
                    @endforeach
                </table>
            @elseif(! empty($frage['optionen']))
                <table class="werte">
                    @foreach($frage['optionen'] as $o)
                        <tr>
                            <td class="text">{{ $o['text'] }}@if(! empty($o['namen']))<br><span class="namen">{{ implode(', ', $o['namen']) }}</span>@endif</td>
                            <td><div class="balken"><span style="width: {{ $o['prozent'] }}%"></span></div></td>
                            <td class="zahl">{{ $o['anzahl'] }} ({{ $o['prozent'] }} %)</td>
                        </tr>
                    @endforeach
                </table>
                @foreach($frage['sonstiges'] as $t)
                    <p class="zitat">Sonstiges: {{ $t['text'] }}@if($t['name']) <span class="namen">– {{ $t['name'] }}</span>@endif</p>
                @endforeach
            @else
                @forelse($frage['texte'] as $t)
                    <p class="zitat">{{ $t['text'] }}@if($t['name']) <span class="namen">– {{ $t['name'] }}</span>@endif</p>
                @empty
                    <p class="muted">Keine Antworten.</p>
                @endforelse
            @endif
        </div>
    @endforeach

    @if($umfrage->anonym)
        <p class="muted">Anonyme Umfrage: Antworten wurden ohne Namen gespeichert, Freitexte stehen in zufälliger Reihenfolge.</p>
    @endif
</body>
</html>
