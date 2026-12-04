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
        $innen = $l['invertiert'] && ! $rund ? $w * 0.35 : 0;
        if ($l['invertiert'] && $rund) {
            $w = max(3, $w * 0.6);
        }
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
            if (($s['typ'] ?? '') === 'luecke' && (int) $s['laenge'] <= 1) {
                // ein Zeichen (<, >, =, eine Ziffer): Kästchen statt Linie
                $html .= '<span class="ab-feld"></span>';
            } elseif (($s['typ'] ?? '') === 'luecke') {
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
                // Bild → seine Frage (Ankreuzen, Linien), Zahlen/Kärtchen → ihr Rechenfeld: nie auf verschiedenen Seiten
                $haengtAn = $haengtAn || ($vorher && $vorher['typ'] === 'bild' && in_array($kind['typ'], ['ankreuzen', 'schreiblinien', 'text', 'reihe'], true))
                    || ($vorher && in_array($vorher['typ'], ['text', 'kasten', 'anweisung', 'reihe'], true) && $kind['typ'] === 'rechenfeld')
                    // Kärtchen/Wortspeicher → die Antwortzeile darunter („___ < ___ < …“)
                    || ($vorher && $vorher['typ'] === 'kasten' && (($kind['typ'] === 'text' && $mitLuecke($kind)) || $kind['typ'] === 'reihe'));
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
                        $block = count($gruppe) === 1 && in_array($gruppe[0]['typ'], ['rechenfeld', 'ankreuzen'], true)
                            // Zahlen/Kärtchen + ihr Rechenfeld (schriftlich rechnen): nie geteilt, bis 80 % Seitenhöhe
                            || (collect($gruppe)->contains(fn ($k) => $k['typ'] === 'rechenfeld') && collect($gruppe)->every(fn ($k) => in_array($k['typ'], ['rechenfeld', 'text', 'kasten', 'reihe', 'anweisung'], true))
                                && ! collect($gruppe)->contains(fn ($k) => $k['typ'] === 'reihe' && $reiheSatz($k, true) > 1));
                        // Tabellen/Bildraster nie in einen „nicht teilen“-Block: DomPDF schiebt solche Blöcke auch dann
                        // auf die nächste Seite, wenn sie noch passen (halbleere Seiten). Sie halten zeilenweise
                        // zusammen und wiederholen den Kopf.
                        $tabelleDrin = collect($gruppe)->contains(fn ($k) => in_array($k['typ'], ['tabelle', 'bildgruppe'], true));
                        // Aufgabenreihen halten Zeile für Zeile zusammen – als Block erzeugte DomPDF große Lücken
                        // (einspaltige Reihen sind Absätze ohne Tabelle – die dürfen gehalten werden)
                        $reiheDrin = collect($gruppe)->contains(fn ($k) => ($k['typ'] === 'reihe' && $reiheSatz($k, true) > 1)
                            || ($k['typ'] === 'kasten' && $wortliste($k) && preg_match('/\bmal(e|t)?\b|anmal|färb|farbe|gehören zusammen|zusammen gehören|umkreis|verbind|ordne/u', mb_strtolower(\App\Support\AbStruktur::segmentText($b['inhalt'] ?? [])))));
                        // … außer kurzen (bis knapp halbe Seite): dort bleibt die Aufgabe mit ihrer Tabelle zusammen
                        $halten = ! $reiheDrin && ($tabelleDrin ? $zusammen($teile) : ($block ? $avoid && $hoehe($teile) <= $l['nutzhoehe_pt'] * 0.8 : $zusammen($teile)));
                    @endphp
                    {{-- als eine Tabellenzeile: verschachteltes „nicht teilen“ ignoriert DomPDF, eine Zeile teilt es nie --}}
                    @if($halten)<table class="ab-block"><tr><td>@endif
                    <div>
                        @if($gi === 0 && $kopf)
                            <div class="ab-kopf-bindet">{!! $kopfHtml($b) !!}</div>
                        @endif
                        <div class="ab-kinder">
                            @foreach($gruppe as $ki => $kind)
                                {{-- passt die Gruppe nicht als Ganzes, bleibt wenigstens ein kleiner Kasten/Ankreuzblock heil --}}
                                @php $einzelBlock = ! $halten && $avoid && in_array($kind['typ'], ['kasten', 'ankreuzen'], true) && $hoehe([$kind]) <= $l['nutzhoehe_pt'] * 0.5; @endphp
                                @if($einzelBlock)<table class="ab-block"><tr><td>@endif
                                @include('pdf.arbeitsblatt-baustein', ['b' => $kind, 'tief' => 1, 'eltern' => $b, 'vorherKind' => $gruppe[$ki - 1] ?? null])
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
        @php
            // kurze Optionen („kg“ / „t“, „ja“ / „nein“) nebeneinander in einer Zeile, auch mit kurzer Frage davor
            $nebeneinander = count($b['optionen'] ?? []) >= 2 && count($b['optionen']) <= 4
                && collect($b['optionen'])->every(fn ($o) => mb_strlen($o) <= 12)
                && mb_strlen((string) ($b['frage'] ?? '')) <= 30;
        @endphp
        @if($nebeneinander)
            <table class="ab-baustein ab-option ab-option-zeile"><tr>
                @if(($b['frage'] ?? '') !== '')<td class="ab-option-frage">{!! $txt($b['frage']) !!}</td>@endif
                @foreach($b['optionen'] as $oi => $option)
                    <td class="ab-kaestchen-zelle"><img class="ab-kaestchen" src="{{ $kaestchen(empty($b['mehrfach']), in_array($oi, $b['angekreuzt'] ?? [], true)) }}" alt="{{ in_array($oi, $b['angekreuzt'] ?? [], true) ? 'angekreuzt' : 'Kästchen' }}"></td>
                    <td class="ab-option-kurz">{!! $txt($option) !!}</td>
                @endforeach
                <td style="width: 100%"></td>
            </tr></table>
            @break
        @endif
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

    @case('reihe')
        @php
            $spaltenR = $reiheSatz($b, ! empty($tief));
            // vorgerechnete Beispiele (Einträge ohne Lücke, wenn andere eine haben) zuerst – „So geht’s“ vor den Aufgaben
            $hatLuecke = fn ($e) => collect($e)->contains(fn ($seg) => ($seg['typ'] ?? '') === 'luecke');
            $eintraegeR = $b['eintraege'] ?? [];
            if (collect($eintraegeR)->contains($hatLuecke) && ! collect($eintraegeR)->every($hatLuecke)) {
                $eintraegeR = array_merge(array_values(array_filter($eintraegeR, fn ($e) => ! $hatLuecke($e))), array_values(array_filter($eintraegeR, $hatLuecke)));
            }
            $b['eintraege'] = $eintraegeR;
            // Lücken in Päckchen: so breit wie die Antwort (mind. 2,5 Schriftgrößen), nicht die Mindestbreite für Sätze
            $inhaltR = function (array $segmente) use ($txt, $l) {
                $html = '';
                foreach ($segmente as $seg) {
                    $html .= ($seg['typ'] ?? '') !== 'luecke' ? $txt($seg['text'] ?? '')
                        : ((int) $seg['laenge'] <= 1 ? '<span class="ab-feld"></span>'
                            : '<span class="ab-luecke" style="width: '.$l['reihe_luecke']((int) $seg['laenge']).'pt"></span>');
                }
                return $html;
            };
        @endphp
        @if($spaltenR === 1)
            {{-- eine Spalte: einfache Absätze – verschachtelte Tabellen in „nicht teilen“-Blöcken setzt DomPDF mit großen Lücken --}}
            {{-- kurze Reihe (Rechnung mit ihren Hilfszeilen) nie teilen – als Absatzfolge wirkt „nicht teilen“ auch verschachtelt --}}
            <div class="ab-baustein ab-reihe-liste {{ $avoid && $hoehe([$b]) <= $l['nutzhoehe_pt'] * 0.4 ? 'ab-zusammen' : '' }}">
                @foreach($b['eintraege'] ?? [] as $eintrag)<p class="ab-reihe-eintrag">{!! $inhaltR($eintrag) !!}</p>@endforeach
            </div>
            @break
        @endif
        <table class="ab-baustein ab-reihe">
            @foreach(array_chunk($b['eintraege'] ?? [], $spaltenR) as $reiheZeile)
                <tr>
                    @foreach($reiheZeile as $eintrag)<td style="width: {{ round(100 / $spaltenR, 2) }}%">{!! $inhaltR($eintrag) !!}</td>@endforeach
                    @for($leer = count($reiheZeile); $leer < $spaltenR; $leer++)<td></td>@endfor
                </tr>
            @endforeach
        </table>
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
                $leerT[$s] = $zeilenT && collect($zeilenT)->every(fn ($z) => trim((string) ($z[$s] ?? '')) === '' || \App\Services\Arbeitsblaetter\AbSatzService::nurEinheit((string) $z[$s]));
            }
            $leerAnzahl = count(array_filter($leerT));
            // mehrere leere Spalten mit kurzem Kopf (T/F, richtig/falsch, A/B/C) sind Ankreuzspalten: schmal,
            // damit die Aussage Platz hat; sonst sind es Schreibspalten
            // „A Betonung auf langer Handlung“ zählt wie „A“: der Buchstabe steht im Kopf, der volle Text als Legende darüber
            // nur echte Ankreuzköpfe – „Tonnen H“ oder „kg“ über leeren Spalten sind Schreibfelder
            $kreuzMarke = function ($k) {
                $k = trim((string) $k);
                if (preg_match('/^(ja|nein|j|n|richtig|falsch|r|f|w|wahr|stimmt|stimmt nicht|true|false|t|yes|no|y|x|✓|✗|[A-E]|[a-e]|\?|\+|-|–|\d)$/iu', $k)) {
                    return $k;
                }
                return preg_match('/^([A-Za-z])[\s.):]/u', $k, $m) ? $m[1] : null;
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
            // Stellenwerttafel (Gruppenkopf): alle Ziffernfelder gleich schmal, keine breiten Schreibspalten
            $leerBreite = empty($b['_gruppen']) && $leerAnzahl && $leerAnzahl < $spaltenT
                ? ($ankreuzT ? round(min(14, 40 / $leerAnzahl), 1) : round(min(50, 70 / $leerAnzahl), 1))
                : null;
            $breiteT = fn ($s) => $leerBreite && ($leerT[$s] ?? false) ? ' style="width: '.$leerBreite.'%"' : '';
            // Großdruck: Statt die Schrift unter 80 % zu verkleinern, wird jede Zeile ein eigener Block
            // („Kopf: Inhalt“ untereinander, leere Antwortzellen als Schreiblinie, Ankreuzspalten als Kästchen)
            $schriftT = $tabellenSchrift($b);
            // nur, wenn die Schrift wirklich zu klein würde – Stapeln kostet viel Platz
            // nie bei Zahlen-/Ziffertabellen (Stellenwerttafel, Umwandeln): dort zählt das Raster – kleiner statt zerlegt
            $kurzeZellen = collect($zeilenT)->flatten()->filter(fn ($z) => trim((string) $z) !== '');
            $zahlenTabelle = $kurzeZellen->isEmpty() || $kurzeZellen->avg(fn ($z) => mb_strlen(trim((string) $z))) <= 8;
            $stapeln = $zeilenT && $spaltenT >= 3 && ! $zahlenTabelle && $schriftT < min($l['groesse'] * 0.7, 20);
            // hohe Zeilen (mehrzeilige Aussagen): DomPDF wiederholt dort den Kopf nicht verlässlich
            $hoheZeilen = empty($b['_gruppen']) && $zeilenT && $hoehe([$b]) / max(1, count($zeilenT) + ($kopfT ? 1 : 0)) > $l['zeilenhoehe_pt'] * 2.8;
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
            // Tabellen bis zur halben Seite nie teilen (sonst bleiben ein, zwei Zeilen allein auf der nächsten Seite) –
            // als eine Tabellenzeile, das wirkt auch in Aufgaben; größere teilen sich zeilenweise mit wiederholtem Kopf
            // (bis 90 %: die Schätzung liegt eher zu hoch; schneidet DomPDF doch etwas ab, setzt pdf() ohne Sperre neu)
            $ganzT = empty($imPaar) && $avoid && $hoehe([$b]) <= $l['nutzhoehe_pt'] * 0.9;
            // ein Gitter als eine Tabellenzeile – auch in einer Aufgabe, wo „nicht teilen“ nicht wirkt
            // Höhe eines Gitters: eine Zeile je Reihe (die allgemeine Tabellenschätzung rechnet mit Text und ist viel zu hoch)
            // Gitter: quadratische Felder (Kantenlänge ≈ 1,7 × Schrift) statt Textzeilenhöhe – so passt ein Suchsel auf die Seite
            $feldT = round($l['groesse'] * 1.7);
            $gitterBlock = $gitterT && $avoid && (count($zeilenT) + ($kopfT ? 1 : 0)) * ($feldT + 2) <= $l['nutzhoehe_pt'] * 0.85;
            $ganzT = $ganzT && ! $gitterBlock;
        @endphp
        @if($gitterBlock)<table class="ab-block"><tr><td>@endif
        @if($ganzT)<table class="ab-block"><tr><td>@endif
        {{-- DomPDF verrechnet sich nach einem wiederholten Kopf bei hohen Zeilen und setzt dann je Seite nur eine Zeile:
             dort den Kopf nur einmal; bei niedrigen Zeilen steht der Kopf nie mit weniger als zwei Zeilen am Seitenende --}}
        <table class="ab-baustein ab-tabelle {{ $gitterT ? 'ab-gitter' : '' }} {{ $hoheZeilen ? 'ab-kopf-einmal' : 'ab-kopf-mehrfach' }}" style="font-size: {{ $gitterT ? $l['groesse'] : $schriftT }}pt; {{ $gitterT ? 'width: auto' : '' }}">
            @if($kopfT && ! empty($b['_gruppen']))
                {{-- zweizeiliger Kopf: Oberbegriff über seinen Spalten, Einzelspalten über beide Zeilen --}}
                <thead>
                    <tr>
                        @php
                            $sp = 0;
                            // Ziffernfelder: breit genug für eine geschriebene Ziffer und den Oberbegriff (DomPDF verteilt
                            // die Breite eines überspannenden Kopfs nicht – ohne feste Breite liefen „Tonnen“, „Kilogramm“ ineinander)
                            $zifferBreite = fn ($n, $ober) => round(max($schriftT * 1.6, (mb_strlen((string) $ober) * $schriftT * (0.6 + $l['buchstabenabstand']) * ($l['fett'] ? 1.07 : 1) + $schriftT * 0.6) / $n), 1);
                        @endphp
                        @foreach($b['_gruppen'] as $gi3 => [$breiteG, $oberbegriff])
                            @if($breiteG >= 2)
                                <th class="ab-gruppe {{ $gi3 > 0 ? 'ab-gruppenstart' : '' }}" colspan="{{ $breiteG }}">{!! $txt($oberbegriff) !!}</th>
                            @else
                                <th rowspan="2" class="{{ $gi3 > 0 ? 'ab-gruppenstart' : '' }}"{!! $breiteT($sp) !!}>{!! $txt($b['_unterkopf'][$sp] ?? '') !!}</th>
                            @endif
                            @php $sp += $breiteG; @endphp
                        @endforeach
                    </tr>
                    <tr>
                        @php $sp = 0; @endphp
                        @foreach($b['_gruppen'] as [$breiteG, $oberbegriff])
                            @if($breiteG >= 2)
                                @for($u = 0; $u < $breiteG; $u++)<th class="ab-unterkopf {{ $u === 0 && $sp > 0 ? 'ab-gruppenstart' : '' }}" style="width: {{ $zifferBreite($breiteG, $oberbegriff) }}pt">{!! $txt($b['_unterkopf'][$sp + $u] ?? '') !!}</th>@endfor
                            @endif
                            @php $sp += $breiteG; @endphp
                        @endforeach
                    </tr>
                </thead>
            @elseif($kopfT && count(array_filter($kopfT, fn ($k) => trim((string) $k) !== '')) === 1 && trim((string) $kopfT[0]) !== '' && count($kopfT) > 1)
                {{-- nur ein Kopf („immer 1 kg“) gilt für die ganze Zeile: über alle Spalten, nicht nur über der ersten --}}
                <thead><tr><th colspan="{{ count($kopfT) }}" style="text-align: center">{!! $txt($kopfT[0]) !!}</th></tr></thead>
            @elseif($kopfT)
                <thead><tr>@foreach($kopfT as $s => $zelle)<th{!! $breiteT($s) !!}>{!! $txt($zelle) !!}</th>@endforeach</tr></thead>
            @endif
            <tbody>
            @php
                // Spalten unter einem Gruppenkopf mit kurzem Zusatz (H/Z/E) sind Ziffernfelder: mittig, schmal
                $zifferSpalte = [];
                $gruppenStart = [];
                foreach (($b['_gruppen'] ?? []) as $gi2 => [$breiteG, $o]) {
                    $start = array_sum(array_map(fn ($g) => $g[0], array_slice($b['_gruppen'], 0, $gi2)));
                    $gruppenStart[$start] = $gi2 > 0;
                    for ($u = 0; $u < $breiteG; $u++) {
                        $zifferSpalte[$start + $u] = $breiteG >= 2;
                    }
                }
            @endphp
            @foreach($zeilenT as $i => $zeile)
                <tr>
                    @foreach($zeile as $s => $zelle)
                        @php
                            $einheitZ = \App\Services\Arbeitsblaetter\AbSatzService::nurEinheit((string) $zelle);
                            $klassen = trim((trim((string) $zelle) === '' || $einheitZ ? 'ab-antwort ' : '').($einheitZ ? 'ab-einheit ' : '').(! empty($zifferSpalte[$s]) ? 'ab-ziffer ' : '').(! empty($gruppenStart[$s]) ? 'ab-gruppenstart' : ''));
                        @endphp
                        <td{!! ! $kopfT && $i === 0 ? $breiteT($s) : '' !!}{!! $klassen !== '' ? ' class="'.$klassen.'"' : '' !!}>{!! $einheitZ ? \App\Services\Arbeitsblaetter\AbSatzService::einheitenVorlageHtml((string) $zelle, $l) : $txt($zelle) !!}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($ganzT)</td></tr></table>@endif
        @if($gitterBlock)</td></tr></table>@endif
        @break

    @case('kasten')
        {{-- Kasten/Wortspeicher bis gut eine halbe Seite als eine Tabellenzeile: nie geteilt, auf jeder Ebene
             (page-break-inside wirkt verschachtelt nicht). Schätzt die Höhe zu knapp, findet pdf() fehlende Wörter
             und setzt ohne Sperre neu. --}}
        @php
            // Kärtchen zum Anmalen/Zuordnen („Immer drei gehören zusammen. Male …“): jedes einzeln umrandet und hell,
            // zeilenweise in der Reihenfolge des Originals (spaltenweise lägen passende Gruppen zufällig nebeneinander)
            $auftrag = mb_strtolower(\App\Support\AbStruktur::segmentText(($eltern ?? [])['inhalt'] ?? []));
            $karten = ($liste = $wortliste($b)) && preg_match('/\bmal(e|t)?\b|anmal|färb|farbe|gehören zusammen|zusammen gehören|umkreis|kreise .* ein|verbind|ordne/u', $auftrag);
            // Kärtchen nie über zwei Seiten verteilen (sonst fehlt beim Zuordnen ein Teil der Gruppen)
            // Kärtchen: kein Block und kein Kastenrahmen – die Kartentabelle hält selbst zusammen (in einem Block teilte
            // DomPDF sie trotzdem und schob den Rahmen über den Rand)
            $kastenBlock = ! $karten && $avoid && $hoehe([$b]) <= $l['nutzhoehe_pt'] * 0.6;
        @endphp
        @if($kastenBlock)<table class="ab-block"><tr><td>@endif
        <div class="ab-baustein {{ $karten ? 'ab-karten-rahmen' : 'ab-kasten' }} {{ ! $kastenBlock && $ganz($b) ? 'ab-zusammen' : '' }}">
            @if(($b['titel'] ?? '') !== '')<div class="ab-kasten-titel">{!! $txt($b['titel']) !!}</div>@endif
            @if($karten)
                @php [$spaltenListe, $proSpalte, $schriftListe] = $wortlisteSatz($liste); @endphp
                {{-- Inline-Felder statt Tabelle: eine verschachtelte Tabelle teilte DomPDF trotz Block und schob sie über den Rahmen --}}
                <table class="ab-karten" style="font-size: {{ $schriftListe }}pt">
                    @foreach(array_chunk($liste, $spaltenListe) as $kartenZeile)
                        <tr>
                            @foreach($kartenZeile as $karte)<td style="width: {{ round(100 / $spaltenListe, 2) }}%">{!! $txt(str_replace(' ', "\u{00A0}", $karte)) !!}</td>@endforeach
                            @for($leer = count($kartenZeile); $leer < $spaltenListe; $leer++)<td class="ab-karte-leer"></td>@endfor
                        </tr>
                    @endforeach
                </table>
            @elseif($liste)
                @php [$spaltenListe, $proSpalte, $schriftListe] = $wortlisteSatz($liste); @endphp
                {{-- spaltenweise gefüllt, aber eine Tabellenzeile je Zeile: DomPDF teilt Zeilen nie über Seiten --}}
                <table class="ab-wortliste" style="font-size: {{ $schriftListe }}pt">
                    @for($z = 0; $z < $proSpalte; $z++)
                        <tr>@for($s2 = 0; $s2 < $spaltenListe; $s2++)<td style="width: {{ round(100 / $spaltenListe, 2) }}%">{!! $txt(str_replace(' ', "\u{00A0}", $liste[$s2 * $proSpalte + $z] ?? '')) !!}</td>@endfor</tr>
                    @endfor
                </table>
            @else
                <div>{!! $inhalt($b['inhalt'] ?? []) !!}</div>
            @endif
        </div>
        @if($kastenBlock)</td></tr></table>@endif
        @break

    @case('rechenfeld')
        @php
            $spalten = empty($tief) ? $l['raster_spalten'] : max(4, $l['raster_spalten'] - 2);
            // Vorgabe nur aus Zeichen im Gitter („+ g g g“): kein Text darüber, sondern wie im Original ins Gitter –
            // Rechenzeichen vor der letzten Zahl, Einheit in der Einerspalte, Ergebnisstrich; Zahl der Summanden aus dem
            // Text davor (eine Zahl je Zeile)
            $vorgabe = trim(\App\Support\AbStruktur::segmentText($b['inhalt'] ?? []));
            $imRaster = ! empty($b['im_raster']) && $vorgabe !== '';
            $zeichenModus = ! $imRaster && $vorgabe !== '' && ! preg_match('/\d/u', $vorgabe)
                && preg_match('/^[\s+\-−–·×:=…\/]*(?:(?:'.\App\Services\Arbeitsblaetter\AbSatzService::EINHEITEN.')[\s+\-−–·×:=…\/]*)*$/u', $vorgabe);
            $operator = $zeichenModus && preg_match('/[+\-−–·×:]/u', $vorgabe, $om) ? $om[0] : null;
            $einheitR = $zeichenModus && preg_match('/(?<![\p{L}])('.\App\Services\Arbeitsblaetter\AbSatzService::EINHEITEN.')(?![\p{L}])/u', $vorgabe, $em) ? $em[1] : null;
            $vorherText = isset($vorherKind) && in_array($vorherKind['typ'] ?? '', ['text', 'anweisung', 'kasten'], true)
                ? trim(($vorherKind['text'] ?? '').\App\Support\AbStruktur::segmentText($vorherKind['inhalt'] ?? [])) : '';
            $summanden = $vorherText !== '' ? max(2, min(6, count(array_filter(preg_split('/\n+/u', $vorherText) ?: [], fn ($z) => preg_match('/\d/u', $z))))) : 2;
            $reihenR = $zeichenModus ? max($rasterReihen($b), $summanden + 2) : $rasterReihen($b);
            // Aufgabe und Hilfszeilen stehen im Original in den Kästchen: Zeichen für Zeichen ins Gitter
            $rasterInhalt = $imRaster ? \App\Services\Arbeitsblaetter\AbSatzService::rasterZeilen($b['inhalt'], $spalten) : [];
            if ($imRaster) {
                $reihenR = max($reihenR, count($rasterInhalt));
            }
        @endphp
        <div class="ab-baustein {{ $ganz($b) ? 'ab-zusammen' : '' }}">
            @if(!empty($b['inhalt']) && ! $zeichenModus && ! $imRaster)<div style="margin-bottom: 4pt">{!! $inhalt($b['inhalt']) !!}</div>@endif
            <table class="ab-raster" style="width: {{ round($spalten * $l['raster_pt'], 1) }}pt">
                @for($r = 0; $r < $reihenR; $r++)
                    @if($imRaster)
                    <tr>@for($c = 0; $c < $spalten; $c++)@php $zelle = $rasterInhalt[$r][$c] ?? null; @endphp<td class="{{ ($zelle['feld'] ?? false) ? 'ab-raster-feld' : '' }}">{{ $zelle['z'] ?? '' }}</td>@endfor</tr>
                    @continue
                    @endif
                    <tr>@for($c = 0; $c < $spalten; $c++)<td class="{{ $zeichenModus && $r === $summanden - 1 ? 'ab-ergebnisstrich' : '' }}">@if($zeichenModus && $operator && $r === $summanden - 1 && $c === 0){{ $operator }}@elseif($einheitR && $r <= $summanden && $c === $spalten - 1){{ $einheitR }}@endif</td>@endfor</tr>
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
