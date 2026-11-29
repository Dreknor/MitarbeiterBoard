{{-- Ein Baustein des angepassten Arbeitsblatts (siehe pdf/arbeitsblatt.blade.php, App\Support\AbStruktur) --}}
@php
    // Ankreuzkästchen als SVG (DomPDF zentriert Text in Kästchen nicht zuverlässig); Maße/Farben aus dem Profil
    $kaestchen = function (bool $rund, bool $an) use ($l) {
        $g = 100;
        $w = max(4, round(max(1, $l['linienstaerke']) / $l['ankreuz_pt'] * $g, 1));
        // invertiert: weißes Feld mit dunklem Innenrand (auf Papier mit Stift ankreuzbar; ein schwarzer Außenrand
        // verschwände auf dem schwarzen Grund und das Feld sähe wie ein Aufzählungspunkt aus)
        $f = $l['invertiert'] ? '#000' : $l['farbe_linie'];
        // nur ein schmaler weißer Saum außen – sonst wirkt das Feld wie „▣“ bzw. ein schon gewählter Radio-Knopf
        $innen = $l['invertiert'] ? $w * 0.35 : 0;
        $grund = $l['invertiert']
            ? ($rund ? '<circle cx="50" cy="50" r="50" fill="#fff"/>' : '<rect x="0" y="0" width="100" height="100" fill="#fff"/>')
            : '';
        $form = $grund.($rund
            ? '<circle cx="50" cy="50" r="'.(50 - $innen - $w / 2).'" fill="none" stroke="'.$f.'" stroke-width="'.$w.'"/>'
            : '<rect x="'.($innen + $w / 2).'" y="'.($innen + $w / 2).'" width="'.($g - 2 * $innen - $w).'" height="'.($g - 2 * $innen - $w).'" fill="none" stroke="'.$f.'" stroke-width="'.$w.'"/>');
        $kreuz = $an ? '<path d="M27 27 L73 73 M73 27 L27 73" stroke="'.$f.'" stroke-width="'.($w * 1.6).'" stroke-linecap="round"/>' : '';

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100">'.$form.$kreuz.'</svg>');
    };
    $txt = fn (?string $text) => \App\Services\Arbeitsblaetter\AbSatzService::textHtml((string) $text, $l);
    $inhalt = function (array $segmente) use ($lueckeBreite, $txt) {
        $html = '';
        foreach ($segmente as $s) {
            if (($s['typ'] ?? '') === 'luecke') {
                $html .= '<span class="ab-luecke" style="width: '.$lueckeBreite((int) $s['laenge']).'pt"></span>';
            } else {
                $html .= $txt($s['text'] ?? '');
            }
        }
        return $html;
    };
    // Aufgabenkopf: Nummer in eigener Zelle (negativer Einzug landet bei DomPDF am Papierrand)
    // Nur die erste Zeile steht in der Tabellenzelle: DomPDF teilt eine Tabellenzeile nie über Seiten –
    // eine lange Aufgabe (z. B. zehn Lückensätze) würde sonst abgeschnitten. Jede weitere Zeile wird ein eigener Absatz.
    $kopfHtml = function (array $b) use ($inhalt) {
        $zeilen = [[]];
        foreach ($b['inhalt'] ?? [] as $s) {
            if (($s['typ'] ?? '') !== 'text' || ! str_contains((string) ($s['text'] ?? ''), "\n")) {
                $zeilen[count($zeilen) - 1][] = $s;
                continue;
            }
            foreach (explode("\n", (string) $s['text']) as $i => $teil) {
                if ($i > 0) {
                    $zeilen[] = [];
                }
                if ($teil !== '') {
                    $zeilen[count($zeilen) - 1][] = ['typ' => 'text', 'text' => $teil];
                }
            }
        }
        $zeilen = array_values(array_filter($zeilen));
        $erste = array_shift($zeilen) ?? [];
        $rest = implode('', array_map(fn ($z) => '<p class="ab-kopf-zeile">'.$inhalt($z).'</p>', $zeilen));
        if (($b['nummer'] ?? '') === '') {
            return '<div class="ab-kopf-ohne">'.$inhalt($erste).'</div>'.($rest !== '' ? '<div class="ab-kopf-rest-ohne">'.$rest.'</div>' : '');
        }

        return '<table class="ab-kopf"><tr><td class="ab-nummer">'.e($b['nummer']).'</td><td class="ab-kopf-text">'.$inhalt($erste).'</td></tr></table>'
            .($rest !== '' ? '<div class="ab-kopf-rest">'.$rest.'</div>' : '');
    };
    // ein einzelner Block, der auf eine Seite passt, wird nie geteilt (Tabelle, Raster, Kasten, Bild …)
    $ganz = fn (array $b) => empty($tief) && empty($imPaar) && $einzeln($b);
@endphp
@switch($b['typ'])
    @case('ueberschrift')
        <h1 class="ab-baustein">{!! $txt($b['text']) !!}</h1>
        @break

    @case('anweisung')
        {{-- lange, allgemeine Anweisungen („Achte auf Rechenwege …“) binden nicht an den nächsten Block (sonst rutschen sie mit) --}}
        <p class="ab-baustein ab-anweisung {{ mb_strlen((string) $b['text']) > 120 ? 'ab-anweisung-lang' : '' }}">{!! $txt($b['text']) !!}</p>
        @break

    @case('text')
        <p class="ab-baustein {{ str_ends_with(trim(\App\Support\AbStruktur::segmentText($b['inhalt'] ?? [])), ':') ? 'ab-einleitung' : '' }}">{!! $inhalt($b['inhalt'] ?? []) !!}</p>
        @break

    @case('aufgabe')
        @php
            $kopf = (($b['nummer'] ?? '') !== '' || !empty($b['inhalt']));
            // Teilaufgaben bilden Gruppen: jede Teilaufgabe mit den folgenden Bausteinen (Ankreuzen, Antwort …).
            // Jede Gruppe bleibt zusammen – nicht die ganze Aufgabe, die sonst als Block auf die nächste Seite rutscht.
            // Bausteine vor der ersten Teilaufgabe (z. B. Schilder) bilden je eine eigene Gruppe, damit
            // keine übergroße Gruppe entsteht, die DomPDF nicht mehr sauber umbrechen kann.
            $gruppen = [];
            $inTeilaufgabe = false;
            foreach ($b['kinder'] ?? [] as $kind) {
                // Antwortlinien bleiben bei ihrer Frage bzw. ihrem Kennzeichen („+“, „–“, „?“), auch vor der ersten Teilaufgabe
                $vorher = $gruppen ? end($gruppen[count($gruppen) - 1]) : null;
                $haengtAn = $kind['typ'] === 'schreiblinien' && $vorher && in_array($vorher['typ'], ['text', 'ankreuzen'], true);
                // Satzpaar: ein Lückensatz bleibt bei seinem Vorgabesatz ohne Lücke („I am in a hurry.“ → „I ___ in a hurry yesterday.“)
                $mitLuecke = fn ($x) => collect($x['inhalt'] ?? [])->contains(fn ($seg) => ($seg['typ'] ?? '') === 'luecke');
                $haengtAn = $haengtAn || ($kind['typ'] === 'text' && $mitLuecke($kind) && $vorher && $vorher['typ'] === 'text' && ! $mitLuecke($vorher)
                    && count($gruppen[count($gruppen) - 1]) === 1);
                if (! $haengtAn && (! $gruppen || $kind['typ'] === 'aufgabe' || ! $inTeilaufgabe)) {
                    $gruppen[] = [];
                }
                $inTeilaufgabe = $inTeilaufgabe || $kind['typ'] === 'aufgabe';
                $gruppen[count($gruppen) - 1][] = $kind;
            }
            // Teilaufgabe mit vielen Linien, die nicht zusammen passt: Frage + erste zwei Linien bleiben beisammen
            $geteilt = [];
            foreach ($gruppen as $gi => $gruppe) {
                $letzte = end($gruppe);
                $teile = $gi === 0 ? array_merge([['typ' => 'text', 'inhalt' => $b['inhalt'] ?? []]], $gruppe) : $gruppe;
                if (count($gruppe) >= 2 && $letzte['typ'] === 'schreiblinien' && (int) ($letzte['anzahl'] ?? 3) > 2 && ! $zusammen($teile)) {
                    $gruppe[count($gruppe) - 1] = array_merge($letzte, ['anzahl' => 2, '_geteilt' => true]);
                    $geteilt[] = $gruppe;
                    $geteilt[] = [array_merge($letzte, ['anzahl' => (int) $letzte['anzahl'] - 2, '_fortsetzung' => true])];
                } else {
                    $geteilt[] = $gruppe;
                }
            }
            $gruppen = $geteilt;
        @endphp
        @if(! $gruppen)
            <div class="ab-baustein ab-aufgabe {{ $zusammen([$b]) ? 'ab-zusammen' : '' }}">{!! $kopfHtml($b) !!}</div>
        @else
            <div class="ab-baustein">
                @foreach($gruppen as $gi => $gruppe)
                    @php
                        // eine einzelne Tabelle/Raster/Bildgruppe (Suchsel, Vokabeltabelle) bleibt bis 80 % Seitenhöhe ganz,
                        // samt Aufgabenkopf – abgeschnitten wird nichts: pdf() prüft das Ergebnis und setzt sonst ohne Sperre neu
                        $teile = $gi === 0 ? array_merge([['typ' => 'text', 'inhalt' => $b['inhalt'] ?? []]], $gruppe) : $gruppe;
                        $block = count($gruppe) === 1 && in_array($gruppe[0]['typ'], ['rechenfeld', 'ankreuzen'], true);
                        // Tabellen/Bildraster nie in einen „nicht teilen“-Block: DomPDF schiebt solche Blöcke auch dann
                        // auf die nächste Seite, wenn sie noch passen (halbleere Seiten). Sie halten zeilenweise
                        // zusammen und wiederholen den Kopf.
                        $tabelleDrin = collect($gruppe)->contains(fn ($k) => in_array($k['typ'], ['tabelle', 'bildgruppe'], true));
                        // … außer kurzen (bis knapp halbe Seite): dort bleibt die Aufgabe mit ihrer Tabelle zusammen
                        $halten = $tabelleDrin ? $zusammen($teile) : ($block ? $avoid && $hoehe($teile) <= $l['nutzhoehe_pt'] * 0.8 : $zusammen($teile));
                    @endphp
                    {{-- als eine Tabellenzeile: verschachteltes „nicht teilen“ ignoriert DomPDF, eine Zeile teilt es nie --}}
                    @if($halten)<table class="ab-block"><tr><td>@endif
                    <div>
                        @if($gi === 0 && $kopf)
                            <div class="ab-kopf-bindet">{!! $kopfHtml($b) !!}</div>
                        @endif
                        <div class="ab-kinder">
                            @foreach($gruppe as $kind)
                                {{-- passt die Gruppe nicht als Ganzes, bleibt wenigstens ein kleiner Kasten/Ankreuzblock heil --}}
                                @php $einzelBlock = ! $halten && $avoid && in_array($kind['typ'], ['kasten', 'ankreuzen'], true) && $hoehe([$kind]) <= $l['nutzhoehe_pt'] * 0.5; @endphp
                                @if($einzelBlock)<table class="ab-block"><tr><td>@endif
                                @include('pdf.arbeitsblatt-baustein', ['b' => $kind, 'tief' => 1])
                                @if($einzelBlock)</td></tr></table>@endif
                            @endforeach
                        </div>
                    </div>
                    @if($halten)</td></tr></table>@endif
                @endforeach
            </div>
        @endif
        @break

    @case('ankreuzen')
        <div class="ab-baustein {{ $ganz($b) ? 'ab-zusammen' : '' }}">
            @if(($b['frage'] ?? '') !== '')<p class="ab-einleitung" style="margin: 0">{!! $txt($b['frage']) !!}</p>@endif
            @foreach($b['optionen'] ?? [] as $oi => $option)
                <table class="ab-option"><tr>
                    <td class="ab-kaestchen-zelle"><img class="ab-kaestchen" src="{{ $kaestchen(empty($b['mehrfach']), in_array($oi, $b['angekreuzt'] ?? [], true)) }}" alt="{{ in_array($oi, $b['angekreuzt'] ?? [], true) ? 'angekreuzt' : 'Kästchen' }}"></td>
                    <td class="ab-option-text">{!! $txt($option) !!}</td>
                </tr></table>
            @endforeach
        </div>
        @break

    @case('tabelle')
        @php
            // Antwortspalten (im Rumpf überall leer) bekommen Platz zum Schreiben statt der schmalsten Breite
            $zeilenT = array_values($b['zeilen'] ?? []);
            $kopfT = !empty($b['kopfzeile']) && count($zeilenT) > 1 ? array_values(array_shift($zeilenT)) : null;
            // Spaltenpaare (Vorgabe | Antwort | Vorgabe | Antwort – die Köpfe wiederholen sich): Teile untereinander
            // als eine schmale Tabelle statt einer breiten mit winziger Schrift oder gestapelten Blöcken
            foreach ([2, 3] as $g) {
                $n = $kopfT ? count($kopfT) : 0;
                if ($n < 2 * $g || $n % $g) {
                    continue;
                }
                $normT = fn ($k) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $k)));
                $teileT = array_chunk(array_map($normT, $kopfT), $g);
                if (count(array_unique(array_map('json_encode', $teileT))) !== 1 || implode('', $teileT[0]) === '') {
                    continue;
                }
                $neuT = [];
                for ($t = 0; $t < $n / $g; $t++) {
                    foreach ($zeilenT as $z) {
                        $stueck = array_slice(array_pad(array_values($z), $n, ''), $t * $g, $g);
                        if (implode('', array_map(fn ($x) => trim((string) $x), $stueck)) !== '') {
                            $neuT[] = $stueck;
                        }
                    }
                }
                $kopfT = array_slice($kopfT, 0, $g);
                $zeilenT = $neuT;
                $b['zeilen'] = array_merge([$kopfT], $zeilenT);
                break;
            }
            // vier gefüllte Spalten (I am | ich bin | I was | ich war) wären im Großdruck zu klein: je zwei Spalten in
            // eine Zelle untereinander – der Vergleich bleibt nebeneinander, statt in Blöcke zu zerfallen
            $volleSpalten = fn ($s) => collect($zeilenT)->every(fn ($z) => trim((string) ($z[$s] ?? '')) !== '');
            if ($zeilenT && max(array_map('count', $zeilenT)) === 4 && $volleSpalten(0) && $volleSpalten(1) && $volleSpalten(2) && $volleSpalten(3)
                && $tabellenSchrift($b) < $l['groesse'] * 0.85) {
                $paar = fn ($z) => [trim($z[0] ?? '')."\n".trim($z[1] ?? ''), trim($z[2] ?? '')."\n".trim($z[3] ?? '')];
                $zeilenT = array_map(fn ($z) => $paar(array_values($z)), $zeilenT);
                $kopfT = $kopfT ? $paar($kopfT) : null;
                $b['zeilen'] = $kopfT ? array_merge([$kopfT], $zeilenT) : $zeilenT;
            }
            $spaltenT = max(array_map('count', $kopfT ? array_merge([$kopfT], $zeilenT) : ($zeilenT ?: [[]])) ?: [0]);
            $leerT = [];
            for ($s = 0; $s < $spaltenT; $s++) {
                $leerT[$s] = $zeilenT && collect($zeilenT)->every(fn ($z) => trim((string) ($z[$s] ?? '')) === '');
            }
            $leerAnzahl = count(array_filter($leerT));
            // mehrere leere Spalten mit kurzem Kopf (T/F, richtig/falsch, A/B/C) sind Ankreuzspalten: schmal,
            // damit die Aussage Platz hat; sonst sind es Schreibspalten
            // „A Betonung auf langer Handlung“ zählt wie „A“: der Buchstabe steht im Kopf, der volle Text als Legende darüber
            $kreuzMarke = function ($k) {
                $k = trim((string) $k);
                return mb_strlen($k) <= 8 ? $k : (preg_match('/^([A-Za-z])[\s.):]/u', $k, $m) ? $m[1] : null);
            };
            $ankreuzT = $leerAnzahl >= 2 && $kopfT
                && collect(array_keys(array_filter($leerT)))->every(fn ($s) => $kreuzMarke($kopfT[$s] ?? '') !== null);
            $kreuzLegende = $ankreuzT
                ? collect(array_keys(array_filter($leerT)))->map(fn ($s) => trim((string) $kopfT[$s]))->filter(fn ($k) => mb_strlen($k) > 8)->values()
                : collect();
            if ($kreuzLegende->isNotEmpty()) {
                foreach (array_keys(array_filter($leerT)) as $s) {
                    $kopfT[$s] = $kreuzMarke($kopfT[$s]);
                }
                $b['zeilen'] = array_merge([$kopfT], $zeilenT);
            }
            $leerBreite = $leerAnzahl && $leerAnzahl < $spaltenT
                ? ($ankreuzT ? round(min(14, 40 / $leerAnzahl), 1) : round(min(50, 70 / $leerAnzahl), 1))
                : null;
            $breiteT = fn ($s) => $leerBreite && ($leerT[$s] ?? false) ? ' style="width: '.$leerBreite.'%"' : '';
            // Großdruck: Statt die Schrift unter 80 % zu verkleinern, wird jede Zeile ein eigener Block
            // („Kopf: Inhalt“ untereinander, leere Antwortzellen als Schreiblinie, Ankreuzspalten als Kästchen)
            $schriftT = $tabellenSchrift($b);
            // nur, wenn die Schrift wirklich zu klein würde – Stapeln kostet viel Platz
            $stapeln = $zeilenT && $spaltenT >= 3 && $schriftT < min($l['groesse'] * 0.7, 20);
            // hohe Zeilen (mehrzeilige Aussagen): DomPDF wiederholt dort den Kopf nicht verlässlich
            $hoheZeilen = $zeilenT && $hoehe([$b]) / max(1, count($zeilenT) + ($kopfT ? 1 : 0)) > $l['zeilenhoehe_pt'] * 2.8;
            // Ankreuztabelle mit hohen Zeilen: je Aussage ein Block, jedes Kästchen mit eigener Beschriftung (T/F, A/B/C) –
            // braucht keinen Tabellenkopf auf der Folgeseite
            $kreuzBloecke = $ankreuzT && $hoheZeilen;
            $stapeln = $stapeln || $kreuzBloecke;
        @endphp
        @php
            // Zuordnen („1 One day they had | pasta every day.“): links nummeriert, rechts durcheinander – nie als
            // Tabelle setzen (falsche Paare in einer Zeile), sondern zwei Listen und ein Antwortfeld je Nummer
            $zuordnen = ! $kopfT && $spaltenT === 2 && count($zeilenT) >= 3
                && collect($zeilenT)->every(fn ($z) => preg_match('/^\s*\d+[\s.)]/u', (string) ($z[0] ?? ''))
                    && trim((string) ($z[1] ?? '')) !== '' && ! preg_match('/^\s*(\d+|[a-zA-Z])[.)]?\s/u', (string) $z[1]));
        @endphp
        @if($zuordnen)
            @php
                $zeilenHoehe = fn ($n) => ($n * 1.3 + ceil($n / 4) * 1.5) * $l['zeilenhoehe_pt'];
                // ganze Zuordnung auf einer Seite, wenn sie passt – sonst wenigstens rechte Liste + Antworten
                $zuordnenGanz = $avoid && $zeilenHoehe(count($zeilenT)) + count($zeilenT) * 1.3 * $l['zeilenhoehe_pt'] <= $l['nutzhoehe_pt'] * 0.85;
            @endphp
            @if($zuordnenGanz)<table class="ab-block"><tr><td>@endif
            <div class="ab-baustein ab-zuordnen">
                @foreach($zeilenT as $z)<p class="ab-zuordnen-links">{!! $txt($z[0]) !!}</p>@endforeach
                {{-- rechte Liste und Antworten als ein Block: eine Tabellenzeile teilt DomPDF nie (verschachteltes
                     „nicht teilen“ wirkt dort nicht) – nur, solange der Block sicher auf eine Seite passt --}}
                @php $zuordnenBlock = ! $zuordnenGanz && $avoid && $zeilenHoehe(count($zeilenT)) <= $l['nutzhoehe_pt'] * 0.7; @endphp
                @if($zuordnenBlock)<table class="ab-block"><tr><td>@endif
                <div class="ab-zuordnen-rechts">
                    @foreach($zeilenT as $zi => $z)<p><b>{{ chr(97 + $zi) }})</b> {!! $txt($z[1]) !!}</p>@endforeach
                </div>
                <table class="ab-zuordnen-antwort"><tr>
                    @foreach($zeilenT as $z)
                        @php preg_match('/^\s*(\d+)/u', (string) $z[0], $nr); @endphp
                        <td><b>{{ $nr[1] }}</b>&nbsp;<span class="ab-luecke" style="width: {{ round($l['groesse'] * 1.6) }}pt"></span></td>
                        @if(($loop->index + 1) % 4 === 0 && ! $loop->last)</tr><tr>@endif
                    @endforeach
                </tr></table>
                @if($zuordnenBlock)</td></tr></table>@endif
            </div>
            @if($zuordnenGanz)</td></tr></table>@endif
            @break
        @endif
        @if($stapeln)
            <div class="ab-baustein ab-stapel-liste">
                @php
                    $legende = $kreuzLegende->merge(collect($kopfT ?? [])->filter(fn ($k) => str_contains((string) $k, '→')))->values();
                @endphp
                @if($legende->isNotEmpty())
                    {{-- gekürzte Köpfe einmal vollständig, damit nichts verloren geht --}}
                    <div class="ab-stapel-legende">@foreach($legende as $k)<div>{!! $txt($k) !!}</div>@endforeach</div>
                @endif
                @foreach($zeilenT as $zeile)
                    {{-- Ankreuz-Blöcke als eine Tabellenzeile: Aussage und Kästchen nie getrennt --}}
                    @if($kreuzBloecke)<table class="ab-block"><tr><td>@endif
                    <div class="ab-stapel">
                        @php $kreuze = []; @endphp
                        @foreach(array_values($zeile) as $s => $zelle)
                            @php
                                // lange Spaltenköpfe („every day, always → Simple Present“) nur mit ihrem Kern wiederholen
                                $kopfText = trim((string) ($kopfT[$s] ?? ''));
                                if (str_contains($kopfText, '→')) {
                                    $kopfText = trim((string) \Illuminate\Support\Str::afterLast($kopfText, '→'));
                                }
                            @endphp
                            @if($ankreuzT && ($leerT[$s] ?? false))
                                @php $kreuze[] = $kopfText; @endphp
                            @elseif(trim((string) $zelle) === '')
                                {{-- jede leere Zelle ist ein Antwortfeld, nicht nur ganz leere Spalten --}}
                                <div class="ab-stapel-feld">@if($kopfText !== '')<span class="ab-stapel-kopf">{!! $txt($kopfText) !!}:</span>@endif<div class="ab-linie"></div></div>
                            @elseif(trim((string) $zelle) !== '')
                                <div class="ab-stapel-feld">@if($kopfText !== '' && $spaltenT > 1 && ! $kreuzBloecke)<span class="ab-stapel-kopf">{!! $txt($kopfText) !!}:</span> @endif{!! $txt($zelle) !!}</div>
                            @endif
                        @endforeach
                        @if($kreuze)
                            <table class="ab-option"><tr>
                                @foreach($kreuze as $kreuz)
                                    <td class="ab-kaestchen-zelle"><img class="ab-kaestchen" src="{{ $kaestchen(false, false) }}" alt="Kästchen"></td>
                                    <td class="ab-stapel-kreuz">{!! $txt($kreuz) !!}</td>
                                @endforeach
                            </tr></table>
                        @endif
                    </div>
                    @if($kreuzBloecke)</td></tr></table>@endif
                @endforeach
            </div>
            @break
        @endif
        @if($kreuzLegende->isNotEmpty())
            <div class="ab-stapel-legende ab-zusammen ab-kopf-bindet">@foreach($kreuzLegende as $k)<div>{!! $txt($k) !!}</div>@endforeach</div>
        @endif
        @php
            // Buchstabengitter (Suchsel, Kreuzworträtsel) nie teilen, solange es auf eine Seite passt; sonst nur kurze Tabellen
            // (leere Antworttabellen sind kein Gitter – fast alle Felder müssen einen Buchstaben tragen)
            $zellenT = collect($zeilenT)->flatten();
            $gitterT = $zeilenT && $zellenT->every(fn ($z) => mb_strlen(trim((string) $z)) <= 2)
                && $zellenT->filter(fn ($z) => trim((string) $z) !== '')->count() >= $zellenT->count() * 0.8;
            $ganzT = empty($tief) && empty($imPaar) && $avoid && $hoehe([$b]) <= $l['nutzhoehe_pt'] * 0.45;
            // ein Gitter als eine Tabellenzeile – auch in einer Aufgabe, wo „nicht teilen“ nicht wirkt
            // Höhe eines Gitters: eine Zeile je Reihe (die allgemeine Tabellenschätzung rechnet mit Text und ist viel zu hoch)
            // Gitter: quadratische Felder (Kantenlänge ≈ 1,7 × Schrift) statt Textzeilenhöhe – so passt ein Suchsel auf die Seite
            $feldT = round($l['groesse'] * 1.7);
            $gitterBlock = $gitterT && $avoid && (count($zeilenT) + ($kopfT ? 1 : 0)) * ($feldT + 2) <= $l['nutzhoehe_pt'] * 0.85;
            $ganzT = $ganzT && ! $gitterBlock;
        @endphp
        @if($gitterBlock)<table class="ab-block"><tr><td>@endif
        @if($ganzT)<div class="ab-zusammen">@endif
        {{-- DomPDF verrechnet sich nach einem wiederholten Kopf bei hohen Zeilen und setzt dann je Seite nur eine Zeile:
             dort den Kopf nur einmal; bei niedrigen Zeilen steht der Kopf nie mit weniger als zwei Zeilen am Seitenende --}}
        <table class="ab-baustein ab-tabelle {{ $gitterT ? 'ab-gitter' : '' }} {{ $hoheZeilen ? 'ab-kopf-einmal' : 'ab-kopf-mehrfach' }}" style="font-size: {{ $gitterT ? $l['groesse'] : $schriftT }}pt; {{ $gitterT ? 'width: auto' : '' }}">
            @if($kopfT)
                <thead><tr>@foreach($kopfT as $s => $zelle)<th{!! $breiteT($s) !!}>{!! $txt($zelle) !!}</th>@endforeach</tr></thead>
            @endif
            <tbody>
            @foreach($zeilenT as $i => $zeile)
                <tr>
                    @foreach($zeile as $s => $zelle)<td{!! ! $kopfT && $i === 0 ? $breiteT($s) : '' !!}{!! trim((string) $zelle) === '' ? ' class="ab-antwort"' : '' !!}>{!! $txt($zelle) !!}</td>@endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($ganzT)</div>@endif
        @if($gitterBlock)</td></tr></table>@endif
        @break

    @case('kasten')
        {{-- Kasten/Wortspeicher bis gut eine halbe Seite als eine Tabellenzeile: nie geteilt, auf jeder Ebene
             (page-break-inside wirkt verschachtelt nicht). Schätzt die Höhe zu knapp, findet pdf() fehlende Wörter
             und setzt ohne Sperre neu. --}}
        @php $kastenBlock = $avoid && $hoehe([$b]) <= $l['nutzhoehe_pt'] * 0.6; @endphp
        @if($kastenBlock)<table class="ab-block"><tr><td>@endif
        <div class="ab-baustein ab-kasten {{ ! $kastenBlock && $ganz($b) ? 'ab-zusammen' : '' }}">
            @if(($b['titel'] ?? '') !== '')<div class="ab-kasten-titel">{!! $txt($b['titel']) !!}</div>@endif
            @if($liste = $wortliste($b))
                @php [$spaltenListe, $proSpalte, $schriftListe] = $wortlisteSatz($liste); @endphp
                {{-- spaltenweise gefüllt, aber eine Tabellenzeile je Zeile: DomPDF teilt Zeilen nie über Seiten --}}
                <table class="ab-wortliste" style="font-size: {{ $schriftListe }}pt">
                    @for($z = 0; $z < $proSpalte; $z++)
                        <tr>@for($s2 = 0; $s2 < $spaltenListe; $s2++)<td style="width: {{ round(100 / $spaltenListe, 2) }}%">{!! $txt($liste[$s2 * $proSpalte + $z] ?? '') !!}</td>@endfor</tr>
                    @endfor
                </table>
            @else
                <div>{!! $inhalt($b['inhalt'] ?? []) !!}</div>
            @endif
        </div>
        @if($kastenBlock)</td></tr></table>@endif
        @break

    @case('rechenfeld')
        <div class="ab-baustein {{ $ganz($b) ? 'ab-zusammen' : '' }}">
            @if(!empty($b['inhalt']))<div style="margin-bottom: 4pt">{!! $inhalt($b['inhalt']) !!}</div>@endif
            @php $spalten = empty($tief) ? $l['raster_spalten'] : max(4, $l['raster_spalten'] - 2); @endphp
            <table class="ab-raster" style="width: {{ round($spalten * $l['raster_pt'], 1) }}pt">
                @for($r = 0; $r < $rasterReihen($b); $r++)
                    <tr>@for($c = 0; $c < $spalten; $c++)<td></td>@endfor</tr>
                @endfor
            </table>
        </div>
        @break

    @case('zeichenflaeche')
        <div class="ab-baustein ab-zeichenflaeche" style="height: {{ round((int) ($b['hoehe'] ?? 6) * $l['linienabstand_pt'], 1) }}pt"></div>
        @break

    @case('schreiblinien')
        <div class="ab-baustein ab-schreiblinien {{ ! empty($b['_geteilt']) ? 'ab-geteilt' : '' }} {{ empty($imPaar) && $einzeln($b) ? 'ab-zusammen' : '' }}">
            @if($lineatur($b) === 'grundschule')
                @for($i = 0; $i < (int) ($b['anzahl'] ?? 3); $i++)<div class="ab-gs"><div class="ab-gs-o"></div><div class="ab-gs-m"></div><div class="ab-gs-u"></div></div>@endfor
            @else
                @for($i = 0; $i < (int) ($b['anzahl'] ?? 3); $i++)<div class="ab-linie"></div>@endfor
            @endif
        </div>
        @break

    @case('bildgruppe')
        <table class="ab-baustein ab-bildgruppe">
            @foreach(array_chunk($b['bilder'], $rasterSpalten) as $reihe)
                <tr>
                    @foreach($reihe as $bild1)
                        @php $quelle = !empty($bild1['media_id']) ? $bild((int) $bild1['media_id']) : null; @endphp
                        <td>
                            <span class="ab-bild-nr">{!! $txt((! empty($b['_bildwort']) ? 'Bild ' : '').$bild1['_nr']) !!}</span>
                            @if($quelle)
                                <img src="{{ $quelle }}" alt="{{ $bild1['beschreibung'] ?? '' }}" style="width: {{ $bild1['_breite_pt'] }}pt">
                            @else
                                <div class="ab-bild-fehlt">{{ $bild1['beschreibung'] ?? 'Abbildung' }}</div>
                            @endif
                            @if(!empty($b['_linie']))<div class="ab-bild-linie"></div>@endif
                        </td>
                    @endforeach
                    @for($leer = count($reihe); $leer < $rasterSpalten; $leer++)<td></td>@endfor
                </tr>
            @endforeach
        </table>
        @break

    @case('bild')
        @php $quelle = !empty($b['media_id']) ? $bild((int) $b['media_id']) : null; @endphp
        <div class="ab-baustein ab-bild">
            @if($quelle)
                <img src="{{ $quelle }}" alt="{{ $b['beschreibung'] ?? '' }}" style="width: {{ $bildBreite($b) }}%">
            @else
                <div class="ab-bild-fehlt">Abbildung{{ ($b['beschreibung'] ?? '') !== '' ? ': '.$b['beschreibung'] : '' }}</div>
            @endif
        </div>
        @break
@endswitch
