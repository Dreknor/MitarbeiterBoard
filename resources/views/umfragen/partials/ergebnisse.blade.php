{{-- Ergebnisse einer Umfrage. $ergebnisse aus UmfrageService::ergebnisse() (Sichtbarkeit bereits geprüft). --}}
@php use App\Models\Umfragen\UmfrageFrage; @endphp

<p class="text-sm text-gray-600">
    {{ $ergebnisse['teilnahmen'] }} {{ $ergebnisse['teilnahmen'] === 1 ? 'Teilnahme' : 'Teilnahmen' }}
    @if($umfrage->anonym) · anonym, Freitexte in zufälliger Reihenfolge
    @elseif($ergebnisse['namen']) · mit Namen
    @else · Summen ohne Namen
    @endif
</p>

@foreach($ergebnisse['fragen'] as $nr => $frage)
    <article class="umf-card p-5">
        <h3 class="flex items-start gap-3 mb-3">
            <span class="umf-frage-nr">{{ $nr + 1 }}</span>
            <span class="flex-1 min-w-0 font-semibold text-gray-900">{{ $frage['text'] }}
                <span class="block text-xs font-normal text-gray-400 mt-0.5">{{ UmfrageFrage::TYPEN[$frage['typ']] ?? '' }} · {{ $frage['antworten'] }} beantwortet @if($frage['ohne_angabe'] > 0) · {{ $frage['ohne_angabe'] }} ohne Angabe @endif</span>
            </span>
        </h3>

        @if($frage['skala'])
            @php $skala = $frage['skala']; @endphp
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-3">
                <span class="text-2xl font-bold text-gray-900">{{ $skala['mittel'] !== null ? number_format($skala['mittel'], 1, ',', '') : '–' }}</span>
                <span class="text-sm text-gray-500">Durchschnitt aus {{ $skala['anzahl'] }} {{ $skala['anzahl'] === 1 ? 'Antwort' : 'Antworten' }}</span>
            </div>
            <ul class="space-y-2">
                @foreach($skala['verteilung'] as $v)
                    <li>
                        <div class="flex items-center justify-between gap-3 text-sm mb-1">
                            <span class="text-gray-700">{{ $v['wert'] }}@if($v['wert'] === 1 && $skala['min']) – {{ $skala['min'] }}@elseif($v['wert'] === 5 && $skala['max']) – {{ $skala['max'] }}@endif</span>
                            <span class="font-semibold text-gray-900 tabular-nums">{{ $v['anzahl'] }} <span class="text-gray-400 font-normal">({{ $v['prozent'] }} %)</span></span>
                        </div>
                        <div class="umf-balken"><span style="width: {{ $v['prozent'] }}%"></span></div>
                        @if(! empty($v['namen']))<p class="umf-namen">{{ implode(', ', $v['namen']) }}</p>@endif
                    </li>
                @endforeach
            </ul>
        @elseif(! empty($frage['optionen']))
            <ul class="space-y-2.5">
                @foreach($frage['optionen'] as $o)
                    <li>
                        <div class="flex items-center justify-between gap-3 text-sm mb-1">
                            <span class="text-gray-700 {{ ! empty($o['ist_sonstiges']) ? 'italic' : '' }}">{{ $o['text'] }}</span>
                            <span class="font-semibold text-gray-900 tabular-nums shrink-0">{{ $o['anzahl'] }} <span class="text-gray-400 font-normal">({{ $o['prozent'] }} %)</span></span>
                        </div>
                        <div class="umf-balken {{ ! empty($o['ist_sonstiges']) ? 'is-sonstiges' : '' }}" role="img" aria-label="{{ $o['prozent'] }} Prozent"><span style="width: {{ $o['prozent'] }}%"></span></div>
                        @if(! empty($o['namen']))<p class="umf-namen">{{ implode(', ', $o['namen']) }}</p>@endif
                    </li>
                @endforeach
            </ul>
            <p class="umf-hint">Prozent bezogen auf alle {{ $frage['antworten'] }}, die die Frage beantwortet haben{{ $frage['typ'] === UmfrageFrage::MEHRFACH ? ' – Mehrfachnennungen möglich' : '' }}.</p>
            @if(! empty($frage['sonstiges']))
                <div class="mt-3 space-y-1.5">
                    <p class="text-xs font-semibold text-gray-500">„Sonstiges“-Angaben</p>
                    @foreach($frage['sonstiges'] as $t)
                        <div class="umf-zitat">{{ $t['text'] }}@if($t['name'])<span class="block text-xs text-gray-500 mt-1">– {{ $t['name'] }}</span>@endif</div>
                    @endforeach
                </div>
            @endif
        @else
            @if(empty($frage['texte']))
                <p class="text-sm text-gray-400 italic">Noch keine Antworten.</p>
            @else
                <div class="space-y-1.5">
                    @foreach($frage['texte'] as $t)
                        <div class="umf-zitat">{{ $t['text'] }}@if($t['name'])<span class="block text-xs text-gray-500 mt-1">– {{ $t['name'] }}</span>@endif</div>
                    @endforeach
                </div>
            @endif
        @endif
    </article>
@endforeach
