{{--
    Angepasstes Arbeitsblatt – eine Vorlage für PDF (DomPDF) und HTML-Vorschau im Editor (iframe),
    damit beide übereinstimmen. Layout kommt ausschließlich aus dem Sehprofil ($l = AbProfil::layout()).

    Variablen: $titel, $struktur (AbStruktur), $l (Layout), $modus (pdf|html), $schriften (Familie → [normal, bold] URL),
               $bild (Closure media_id → URL/Data-URI|null), $fusszeile (?string)
--}}
@php
    $fett = $l['fett'] ? 'bold' : 'normal';
    $avoid = $l['aufgabe_nicht_teilen'];
    $mm = fn ($v) => $v.'mm';
    // Lücke: so breit wie die erwartete Antwort, aber nie breiter als ~70 % der Zeile (sonst über den Rand)
    $lueckeBreite = fn ($laenge) => min(round($l['nutzbreite_pt'] * 0.7, 1), max(min($l['luecke_pt'], $l['nutzbreite_pt'] * 0.5), round($laenge * $l['groesse'] * 0.62, 1)));
    // Abbildungen wirklich vergrößern: mindestens 75 % der Satzbreite (Bildfaktor des Profils darüber hinaus),
    // aber nie höher als ~80 % der Seite – sonst rutscht das Bild allein auf eine eigene Seite
    // Höhe/Breite einer Abbildung: echte Bildmaße (nach Feinschnitt), sonst aus der Box (Original A4 hoch)
    $bildMasse ??= fn (int $id) => null;
    $aspekt = function (array $b) use ($bildMasse) {
        $echt = ! empty($b['media_id']) ? $bildMasse((int) $b['media_id']) : null;
        if ($echt) {
            return $echt;
        }
        $box = $b['quelle']['box'] ?? null;
        return $box && ($box[2] - $box[0]) > 0 ? ($box[3] - $box[1]) / ($box[2] - $box[0]) * 1.414 : null;
    };
    $bildBreite = function (array $b) use ($l, $aspekt) {
        $box = $b['quelle']['box'] ?? null;
        $anteil = $box ? max(0.15, $box[2] - $box[0]) : 0.45;
        $breite = max(40, $anteil * 100 * $l['bildfaktor']);
        if ($seitenverhaeltnis = $aspekt($b)) {
            // höchstens 58 % der Seitenhöhe: daneben passen Überschrift und Aufgabe noch auf dieselbe Seite
            $breite = min($breite, 58 * $l['nutzhoehe_pt'] / max(0.01, $l['nutzbreite_pt'] * $seitenverhaeltnis));
        }
        return (int) round(max(25, min(100, $breite)));
    };
    // Breite eines Zeichens (pt) – mit Buchstabenabstand und fetter Schrift, damit Umbruch-Schätzungen stimmen
    // Rechenkästchen: mindestens 4 Reihen – mehrschrittige Rechnungen brauchen Platz (die Erkennung schätzt oft zu knapp)
    $rasterReihen = fn (array $b) => max(4, (int) ($b['reihen'] ?? 2));
    $zeichenBreite = fn (float $groesse) => $groesse * (0.56 + $l['buchstabenabstand']) * ($l['fett'] ? 1.07 : 1);
    // Tabellen: Schrift so weit verkleinern (höchstens auf 55 % – lieber kleiner als abgeschnitten), dass das längste Wort jeder Spalte passt
    // (Zahl + Einheit zählt als ein Wort – sie werden nie getrennt; Gruppenköpfe „Tonnen H“ zählen nur mit „H“)
    $tabellenSchrift = function (array $b) use ($l, $zeichenBreite) {
        $spalten = [];
        $zeilenS = $b['zeilen'] ?? [];
        if (! empty($b['_gruppen']) && $zeilenS) {
            // Stellenwerttafel: Ziffernfelder brauchen ~1,7 Schriftgrößen (eine geschriebene Ziffer), ein Oberbegriff
            // („Kilogramm“) verteilt sich auf seine Spalten; übrige Spalten wie sonst nach ihrem längsten Wort.
            // Benötigte Breite ist linear in der Schriftgröße → Größe direkt ausrechnen.
            $zeichenEm = $zeichenBreite(1);
            $polsterEm = 0.8;
            $em = 0;
            $sp = 0;
            foreach ($b['_gruppen'] as [$n, $ober]) {
                if ($n >= 2) {
                    $em += max($n * 1.55, mb_strlen((string) $ober) * $zeichenEm + 0.6);
                } else {
                    $laengste = 1;
                    foreach ($zeilenS as $zi => $zeile) {
                        $zelle = $zi === 0 ? (string) $b['_unterkopf'][$sp] : (string) ($zeile[$sp] ?? '');
                        foreach (preg_split('/ +/u', \App\Services\Arbeitsblaetter\AbSatzService::einheitenBinden(trim($zelle))) ?: [''] as $wort) {
                            $laengste = max($laengste, mb_strlen($wort));
                        }
                    }
                    $em += $laengste * $zeichenEm + $polsterEm;
                }
                $sp += $n;
            }
            $linien = count($zeilenS[0]) * 2 * max(1, $l['linienstaerke']);

            // 8 % Reserve: Zellränder, kräftige Gruppenlinien und Rundung – die Tafel darf nie über den Rand laufen
            return round(min($l['groesse'], max($l['groesse'] * 0.55, ($l['nutzbreite_pt'] * 0.95 - $linien) / max(1, $em))), 1);
        }
        foreach ($zeilenS as $zeile) {
            foreach (array_values($zeile) as $i => $zelle) {
                $woerter = preg_split('/ +/u', \App\Services\Arbeitsblaetter\AbSatzService::einheitenBinden(trim((string) $zelle))) ?: [''];
                $spalten[$i] = max($spalten[$i] ?? 1, ...array_map('mb_strlen', $woerter));
            }
        }
        $polster = 2 * round($l['groesse'] * 0.4) + 2 * max(1, $l['linienstaerke']);
        $noetig = array_sum(array_map(fn ($n) => $n * $zeichenBreite($l['groesse']) + $polster, $spalten ?: [1]));
        $faktor = $noetig > $l['nutzbreite_pt'] ? max(0.55, ($l['nutzbreite_pt'] - count($spalten) * $polster) / max(1, $noetig - count($spalten) * $polster)) : 1;
        return round($l['groesse'] * $faktor, 1);
    };
    // Geschätzte Höhe (pt) von Bausteinen – „nicht teilen“ nur für Einheiten bis knapp der halben Seite,
    // größere würden als Block auf die nächste Seite rutschen und eine fast leere Seite hinterlassen
    // Lineatur: das Sehprofil kann sie für alle Schreiblinien festlegen, sonst gilt die des Originals
    $lineatur = fn (array $b) => ($l['lineatur'] ?? 'original') !== 'original' ? $l['lineatur'] : ($b['lineatur'] ?? 'einfach');
    // Mehrere Abbildungen hintereinander: Raster mit Nummern, maßstabsgleich zueinander (Zuordnen, Beschriften, Benennen)
    $rasterSpalten = $l['groesse'] >= 26 ? 2 : 3;
    $rasterZelle = $l['nutzbreite_pt'] / $rasterSpalten - $l['groesse'] * 0.4;
    // ein hohes Bild (Thermometer, Stativ) darf die Zeile nicht aufblähen
    $rasterBildHoehe = $l['nutzhoehe_pt'] * 0.28;
    $bildgruppeHoehe = function (array $g) use ($l, $rasterSpalten) {
        $summe = 0;
        foreach (array_chunk($g['bilder'], $rasterSpalten) as $reihe) {
            $summe += max(array_map(fn ($b) => $b['_breite_pt'] * $b['_hoch'], $reihe)) + $l['groesse'] * 2 + (! empty($g['_linie']) ? $l['linienabstand_pt'] : 0);
        }
        return $summe;
    };
    $nummer = 0;
    $gruppieren = function (array $liste) use (&$nummer, $rasterZelle, $rasterBildHoehe, $aspekt) {
        $ergebnis = [];
        // Steht davor „Beschrifte/Benenne …“ oder ein Wortspeicher, bekommt jedes Bild eine Schreiblinie
        $beschriften = false;
        foreach ($liste as $b) {
            if ($b['typ'] !== 'bild') {
                $text = mb_strtolower(($b['text'] ?? '').' '.\App\Support\AbStruktur::segmentText($b['inhalt'] ?? []));
                $beschriften = $b['typ'] === 'kasten' || (bool) preg_match('/beschrift|benenn|schreib\w* (den |die )?(namen|wörter|begriffe)|label|write the (name|word)/u', $text);
            }
            // neue Überschrift = neuer Blattteil: Bildnummern beginnen wieder bei 1 (passt zu „Bild 1 …“ in dessen Tabelle)
            if ($b['typ'] === 'ueberschrift') {
                $neuerTeil = true;
            }
            $letzte = $ergebnis ? count($ergebnis) - 1 : null;
            if ($b['typ'] === 'bild' && ! empty($neuerTeil) && ! ($letzte !== null && in_array($ergebnis[$letzte]['typ'], ['bild', 'bildgruppe'], true))) {
                $b['_neu_zaehlen'] = true;
                $neuerTeil = false;
            }
            if ($b['typ'] === 'bild' && $letzte !== null && in_array($ergebnis[$letzte]['typ'], ['bild', 'bildgruppe'], true)) {
                if ($ergebnis[$letzte]['typ'] === 'bild') {
                    $ergebnis[$letzte] = ['typ' => 'bildgruppe', 'bilder' => [$ergebnis[$letzte]], '_linie' => $beschriften];
                }
                $ergebnis[$letzte]['bilder'][] = $b;
                continue;
            }
            $ergebnis[] = $b;
        }
        foreach ($ergebnis as $i => &$e) {
            if ($e['typ'] !== 'bildgruppe') {
                continue;
            }
            // Beschriftungsblatt ohne eigene Antwortstruktur (viele Bilder, keine Tabelle danach) → Linie je Bild
            $danach = [$ergebnis[$i + 1]['typ'] ?? null, $ergebnis[$i + 2]['typ'] ?? null];
            $e['_linie'] = ! in_array('tabelle', $danach, true) && (! empty($e['_linie']) || count($e['bilder']) >= 6);
            // Maßstab: ein gemeinsamer Faktor (pt je Seitenbreite des Originals), damit das Teelicht nicht größer
            // als das Becherglas wird – aber jedes Bild mindestens 35 % seiner Füllgröße, nichts wird winzig
            $passt = [];
            foreach ($e['bilder'] as $k => $b) {
                $box = $b['quelle']['box'] ?? [0, 0, 1, 1];
                $hoch = $aspekt($b) ?? 1;
                $passt[$k] = min($rasterZelle, $rasterBildHoehe / max(0.05, $hoch)) / max(0.01, $box[2] - $box[0]);
            }
            $sortiert = $passt;
            sort($sortiert);
            $gemeinsam = $sortiert[intdiv(count($sortiert), 2)];
            if (! empty($e['bilder'][0]['_neu_zaehlen'])) {
                $nummer = 0;
            }
            foreach ($e['bilder'] as $k => &$b) {
                $box = $b['quelle']['box'] ?? [0, 0, 1, 1];
                $b['_nr'] = ++$nummer;
                $b['_hoch'] = $aspekt($b) ?? 1;
                // gemeinsamer Maßstab, aber jedes Bild mindestens 60 % seiner Füllgröße (dünne Geräte keine Haarlinien)
                $faktor = max(min($gemeinsam, $passt[$k]), 0.6 * $passt[$k]);
                $b['_breite_pt'] = round($faktor * max(0.01, $box[2] - $box[0]), 1);
            }
            unset($b);
        }
        unset($e);
        return $ergebnis;
    };
    // Wortspeicher (viele kurze Zeilen ohne Lücken) in Spalten statt ein Wort je Zeile über Seiten
    $listenSpalten = $l['groesse'] >= 26 ? 2 : 3;
    $wortliste = function (array $b) {
        $text = '';
        foreach ($b['inhalt'] ?? [] as $s) {
            if (($s['typ'] ?? '') !== 'text') {
                return null;
            }
            $text .= $s['text'] ?? '';
        }
        $zeilen = array_values(array_filter(array_map('trim', explode("
", $text)), fn ($z) => $z !== ''));
        if (count($zeilen) < 6) {
            return null;
        }
        $laengen = array_map('mb_strlen', $zeilen);
        return max($laengen) <= 40 && array_sum($laengen) / count($laengen) <= 18 ? $zeilen : null;
    };
    // Spalten, Einträge je Spalte und Schrift eines Wortspeichers – lieber weniger Spalten als kleinere Schrift
    // (höchstens 85 % der Profilgröße); dieselbe Rechnung für Satz und Höhenschätzung
    $wortlisteSatz = function (array $liste) use ($l, $listenSpalten, $tabellenSchrift) {
        for ($sp = $listenSpalten; $sp >= 1; $sp--) {
            $proSpalte = (int) ceil(count($liste) / $sp);
            // ein Kärtchen („3 kg 512 g“) wird nie umbrochen – gemessen als ein Wort
            $ganz = array_map(fn ($w) => str_replace(' ', "\u{00A0}", $w), $liste);
            $schrift = $tabellenSchrift(['zeilen' => array_map(null, ...array_pad(array_chunk($ganz, $proSpalte), max(2, $sp), []))]);
            if ($schrift >= $l['groesse'] * 0.85) {
                break;
            }
        }
        $sp = max(1, $sp);
        return [$sp, (int) ceil(count($liste) / $sp), $sp > 1 ? $schrift : $l['groesse']];
    };
    // Tabellen vor dem Satz umbauen (einmal, für Satz und Höhenschätzung gleich):
    // - zweizeiliger Kopf („Tonnen, Tonnen, Tonnen“ / „H, Z, E“) → ein Kopf „Tonnen H“ …
    // - Gruppenköpfe „Tonnen H | Tonnen Z | Tonnen E“ → zwei Kopfzeilen mit überspannendem Oberbegriff (schmale Spalten)
    // - breite, flache Tabellen (≥ 5 Spalten, ≤ 4 Zeilen), die nur mit kleiner Schrift passen, werden gedreht:
    //   aus Spalten werden Zeilen; eine Kopfspalte („kg | t kg | t“) wird zur Kopfzeile
    $tabelleVorbereiten = function (array $b) use ($l, &$tabellenSchrift) {
        if ($b['typ'] !== 'tabelle' || ! empty($b['_vorbereitet'])) {
            return $b;
        }
        $b['_vorbereitet'] = true;
        $zeilen = array_values(array_map('array_values', $b['zeilen'] ?? []));
        if (! $zeilen) {
            return $b;
        }
        $kopf = ! empty($b['kopfzeile']) && count($zeilen) > 1;
        $kurz = fn ($z) => mb_strlen(trim((string) $z)) <= 3;
        if ($kopf && count($zeilen) > 2) {
            $k0 = $zeilen[0];
            $doppelt = false;
            for ($s = 1; $s < count($k0); $s++) {
                $doppelt = $doppelt || (trim($k0[$s]) !== '' && trim($k0[$s]) === trim($k0[$s - 1]));
            }
            $zweite = $zeilen[1];
            $zweiteKopf = collect($zweite)->filter(fn ($z) => trim($z) !== '')->count() >= 2
                && collect($zweite)->every(fn ($z) => trim($z) === '' || (mb_strlen(trim($z)) <= 3 && ! preg_match('/\d/u', $z)));
            if ($doppelt && $zweiteKopf) {
                $zeilen[0] = array_map(fn ($a, $u) => trim(trim((string) $a).' '.trim((string) $u)), $k0, $zweite);
                array_splice($zeilen, 1, 1);
            }
        }
        if ($kopf) {
            // Gruppen gleicher Köpfe mit kurzem Zusatz: [[start, anzahl, oberbegriff]]
            $gruppen = [];
            $unter = [];
            foreach ($zeilen[0] as $s => $k) {
                $k = trim((string) $k);
                $teil = preg_match('/^(.+?)\s+(\S{1,3})$/u', $k, $m) ? [$m[1], $m[2]] : [$k, ''];
                $unter[$s] = $teil[1];
                $letzte = $gruppen ? count($gruppen) - 1 : null;
                if ($teil[1] !== '' && $letzte !== null && $gruppen[$letzte][2] === $teil[0] && $gruppen[$letzte][3]) {
                    $gruppen[$letzte][1]++;
                } else {
                    $gruppen[] = [$s, 1, $teil[0], $teil[1] !== ''];
                }
            }
            if (collect($gruppen)->contains(fn ($g) => $g[1] >= 2)) {
                $b['_gruppen'] = array_map(fn ($g) => $g[1] >= 2 ? [$g[1], $g[2]] : [1, null], $gruppen);
                // Einzelspalten behalten ihren vollen Kopf (über beide Kopfzeilen)
                $b['_unterkopf'] = [];
                foreach ($gruppen as $g) {
                    for ($i = 0; $i < $g[1]; $i++) {
                        $b['_unterkopf'][] = $g[1] >= 2 ? $unter[$g[0] + $i] : trim((string) $zeilen[0][$g[0]]);
                    }
                }
            }
        }
        $b['zeilen'] = $zeilen;
        $spalten = max(array_map('count', $zeilen));
        $gitter = collect($zeilen)->flatten()->every(fn ($z) => mb_strlen(trim((string) $z)) <= 2);
        // ab 6 Spalten immer (im Großdruck sind viele schmale Spalten schwer zu verfolgen), ab 5, wenn die Schrift schrumpfen müsste
        if (empty($b['_gruppen']) && ! $gitter && count($zeilen) <= 4 && ($spalten >= 6 || ($spalten >= 5 && $tabellenSchrift($b) < $l['groesse'] * 0.85))) {
            $gedreht = [];
            for ($s = 0; $s < $spalten; $s++) {
                $gedreht[] = array_map(fn ($z) => (string) ($z[$s] ?? ''), $zeilen);
            }
            // Kopfspalte: erste Spalte überall kurz beschriftet, ohne Zahl („kg“, „t kg“, „immer 1 kg“ zählt nicht)
            // (Beschriftung, keine Größe wie „115 g“; leere Zellen erlaubt – „immer 1 kg“ über einer leeren Zelle)
            $groesse = fn ($z) => (bool) preg_match('/^[\d.,\/½¼¾ ]+\s*('.\App\Services\Arbeitsblaetter\AbSatzService::EINHEITEN.')?$/u', trim((string) $z));
            $spalte0 = collect($zeilen)->map(fn ($z) => trim((string) ($z[0] ?? '')));
            $kopfSpalte = ! $kopf && count($zeilen) >= 2 && $spalte0->filter()->isNotEmpty()
                && $spalte0->every(fn ($z) => $z === '' || (mb_strlen($z) <= 14 && ! $groesse($z)));
            $neu = ['zeilen' => $gedreht, 'kopfzeile' => $kopf || $kopfSpalte, '_gedreht' => true];
            if ($tabellenSchrift($neu) >= $tabellenSchrift($b)) {
                $b = array_merge($b, $neu);
            }
        }

        return $b;
    };
    // Zu breite Stellenwerttafel (Schrift müsste unter 85 % schrumpfen) mit Spalten hinter den Stellen („umwandeln in“):
    // in zwei Tabellen teilen – Start + Stellentafel, dann Start + Antwortspalten. So bleibt die Profilschrift.
    $tabelleTeilen = function (array $b) use ($l, &$tabellenSchrift) {
        if ($b['typ'] !== 'tabelle' || empty($b['_gruppen']) || $tabellenSchrift($b) >= $l['groesse'] * 0.85) {
            return [$b];
        }
        $gruppen = $b['_gruppen'];
        $letzteGruppe = null;
        foreach ($gruppen as $i => [$n]) {
            if ($n >= 2) {
                $letzteGruppe = $i;
            }
        }
        $ersteGruppe = collect($gruppen)->search(fn ($g) => $g[0] >= 2);
        if ($letzteGruppe === null || $letzteGruppe === count($gruppen) - 1 || $ersteGruppe === 0) {
            return [$b];
        }
        $vorne = array_sum(array_map(fn ($g) => $g[0], array_slice($gruppen, 0, $ersteGruppe)));
        $bisStellen = array_sum(array_map(fn ($g) => $g[0], array_slice($gruppen, 0, $letzteGruppe + 1)));
        $spalten = array_merge(range(0, $vorne - 1), range($bisStellen, count($b['_unterkopf']) - 1));
        $tafel = array_merge($b, [
            'zeilen' => array_map(fn ($z) => array_slice($z, 0, $bisStellen), $b['zeilen']),
            '_gruppen' => array_slice($gruppen, 0, $letzteGruppe + 1),
            '_unterkopf' => array_slice($b['_unterkopf'], 0, $bisStellen),
        ]);
        $antwort = [
            'id' => $b['id'].'-antwort', 'typ' => 'tabelle', 'kopfzeile' => true, '_vorbereitet' => true,
            'zeilen' => array_map(fn ($z, $zi) => array_map(fn ($s) => $zi === 0 ? (string) $b['_unterkopf'][$s] : (string) ($z[$s] ?? ''), $spalten), $b['zeilen'], array_keys($b['zeilen'])),
        ];

        return [$tafel, $antwort];
    };
    // Aufgabenreihe: so viele Spalten, wie bei voller Schrift nebeneinander passen (höchstens wie im Original, max. 4)
    // Lücke in einem Päckchen: so breit wie die Antwort, mind. 2,5 Schriftgrößen (nicht die Mindestbreite für Sätze)
    // (mind. 3,2 Schriftgrößen ≈ drei handgeschriebene Ziffern mit Luft – „542 + 40 = 582“ in Hilfszeilen)
    $l['reihe_luecke'] = fn (int $laenge) => round(min($l['nutzbreite_pt'] * 0.5, max($l['groesse'] * 3.2, $laenge * $l['groesse'] * 0.62)), 1);
    $reiheSatz = function (array $b, bool $eingerueckt = false) use ($l, $zeichenBreite) {
        $lueckeBreite = $l['reihe_luecke'];
        $breite = $l['nutzbreite_pt'] - ($eingerueckt ? round($l['groesse'] * 1.6) : 0);
        $abstand = $l['groesse'] * 1.0;
        $max = 0;
        foreach ($b['eintraege'] ?? [] as $e) {
            $w = 0;
            foreach ($e as $seg) {
                $w += ($seg['typ'] ?? '') === 'luecke'
                    ? ((int) $seg['laenge'] <= 1 ? $l['groesse'] * 1.8 : $lueckeBreite((int) $seg['laenge']) + $l['groesse'] * 0.4)
                    : mb_strlen((string) ($seg['text'] ?? '')) * $zeichenBreite($l['groesse']);
            }
            $max = max($max, $w);
        }
        $spalten = (int) floor(($breite + $abstand) / max(1, $max + $abstand));

        return max(1, min(4, max(1, (int) ($b['spalten'] ?? 1)), $spalten));
    };
    $hoehe = function (array $bausteine) use (&$hoehe, $l, $bildBreite, $aspekt, $lineatur, $zeichenBreite, $bildgruppeHoehe, $wortliste, $wortlisteSatz, $rasterReihen, $tabelleVorbereiten, $reiheSatz) {
        $zeichenJeZeile = max(10, $l['nutzbreite_pt'] * 0.92 / $zeichenBreite($l['groesse']));
        $zeilen = fn (string $text) => max(1, (int) ceil(mb_strlen($text) / $zeichenJeZeile) + substr_count($text, "\n"));
        $summe = 0;
        foreach ($bausteine as $b) {
            $b = $tabelleVorbereiten($b);
            $text = \App\Support\AbStruktur::segmentText($b['inhalt'] ?? []);
            $box = $b['quelle']['box'] ?? null;
            $summe += $l['groesse'] * 0.75 + match ($b['typ']) {
                'ueberschrift' => $l['ueberschrift_pt'] * 1.3 * $zeilen($b['text'] ?? ''),
                'anweisung' => $l['zeilenhoehe_pt'] * $zeilen($b['text'] ?? ''),
                'text', 'aufgabe' => $l['zeilenhoehe_pt'] * $zeilen($text) + $hoehe($b['kinder'] ?? []),
                'kasten' => $wortliste($b)
                    ? ($l['zeilenhoehe_pt'] + $l['groesse'] * 1.1) * ($wortlisteSatz($wortliste($b))[1] + 1) + $l['groesse']
                    : $l['zeilenhoehe_pt'] * ($zeilen($text) + 1) + $l['groesse'],
                'ankreuzen' => count($b['optionen'] ?? []) >= 2 && count($b['optionen']) <= 4 && collect($b['optionen'])->every(fn ($o) => mb_strlen($o) <= 12) && mb_strlen((string) ($b['frage'] ?? '')) <= 30
                    ? max($l['ankreuz_pt'], $l['zeilenhoehe_pt']) + $l['groesse'] * 0.7
                    : count($b['optionen'] ?? []) * ($l['ankreuz_pt'] + $l['groesse']) + (($b['frage'] ?? '') !== '' ? $l['zeilenhoehe_pt'] : 0),
                'tabelle' => array_sum(array_map(function ($zeile) use ($l, $zeichenBreite) {
                    $breite = $l['nutzbreite_pt'] / max(1, count($zeile));
                    $zeilenJeZelle = max(array_map(fn ($z) => max(1, (int) ceil(mb_strlen((string) $z) * $zeichenBreite($l['groesse']) / max(20, $breite - $l['groesse']))), $zeile ?: ['']));
                    return max($l['zeilenhoehe_pt'] * 1.2, $zeilenJeZelle * $l['zeilenhoehe_pt']) + $l['groesse'] * 0.6;
                }, $b['zeilen'] ?? [])),
                'reihe' => (int) ceil(count($b['eintraege'] ?? []) / $reiheSatz($b)) * ($l['zeilenhoehe_pt'] + $l['groesse'] * 0.5),
                'rechenfeld' => ! empty($b['im_raster'])
                    ? max($rasterReihen($b), count(\App\Services\Arbeitsblaetter\AbSatzService::rasterZeilen($b['inhalt'] ?? [], max(4, $l['raster_spalten'] - 2)))) * $l['raster_pt']
                    : $rasterReihen($b) * $l['raster_pt'] + ($text !== '' ? $l['zeilenhoehe_pt'] : 0),
                'schreiblinien' => (int) ($b['anzahl'] ?? 3) * ($lineatur($b) === 'grundschule' ? $l['gs_band_pt'] * 5.5 : $l['linienabstand_pt']),
                'zeichenflaeche' => (int) ($b['hoehe'] ?? 6) * $l['linienabstand_pt'],
                'bildgruppe' => $bildgruppeHoehe($b),
                'bild' => ($a = $aspekt($b)) ? $l['nutzbreite_pt'] * $bildBreite($b) / 100 * $a : 150,
                default => $l['zeilenhoehe_pt'],
            };
        }
        return $summe;
    };
    // Gruppen (Aufgabe mit Teilen) nur bis knapp halbe Seite zusammenhalten – sonst große Lücken;
    // ein einzelner Block (Tabelle, Raster, Kasten, Bild, Linien) bleibt ganz, solange er auf eine Seite passt
    $zusammen = fn (array $bausteine) => $avoid && $hoehe($bausteine) <= $l['nutzhoehe_pt'] * 0.45;
    // Vorsicht: ein „nicht teilen“-Block, der in Wahrheit höher als die Seite ist, schneidet DomPDF ab –
    // die Schätzung ist grob, daher nur bis gut der halben Seite
    // Tabellen/Raster bis 80 %: fehlt danach Text, setzt pdf() ohne Sperre neu (Sicherheitsnetz)
    $einzeln = fn (array $b) => $avoid && $hoehe([$b]) <= $l['nutzhoehe_pt'] * (in_array($b['typ'], ['tabelle', 'rechenfeld', 'bildgruppe'], true) ? 0.8 : 0.55);
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>{{ $titel }}</title>
    <style>
        @foreach($schriften as $familie => $dateien)
        @font-face { font-family: '{{ $familie }}'; font-style: normal; font-weight: normal; src: url('{{ $dateien[0] }}') format('truetype'); }
        @font-face { font-family: '{{ $familie }}'; font-style: normal; font-weight: bold; src: url('{{ $dateien[1] }}') format('truetype'); }
        @endforeach

        @page { size: {{ $l['format'] }} portrait; margin: {{ $mm($l['rand']) }} {{ $mm($l['rand']) }} {{ $mm($l['rand']) }} {{ $mm($l['rand_links']) }}; }

        /* Kein margin auf html: DomPDF nimmt ihn sonst statt des @page-Rands */
        body { margin: 0; padding: 0; }
        body {
            font-family: '{{ $l['schrift_familie'] }}', {!! in_array($l['schrift'], ['arial', 'verdana'], true) ? "'".$l['schrift_name']."', " : '' !!}'DejaVu Sans', sans-serif;
            font-size: {{ $l['groesse'] }}pt;
            font-weight: {{ $fett }};
            line-height: {{ $l['zeilenabstand'] }};
            letter-spacing: {{ $l['buchstabenabstand'] }}em;
            color: {{ $l['farbe_text'] }};
            background: {{ $l['farbe_hintergrund'] }};
        }
        @if($modus === 'html')
        html { background: #cbd5e1; }
        body { background: transparent; padding: 16px 0; }
        .ab-seite {
            width: {{ $l['seite_breite_mm'] }}mm; min-height: {{ $l['seite_hoehe_mm'] }}mm; box-sizing: border-box;
            margin: 0 auto; padding: {{ $mm($l['rand']) }} {{ $mm($l['rand']) }} {{ $mm($l['rand']) }} {{ $mm($l['rand_links']) }}; background: {{ $l['farbe_hintergrund'] }};
            box-shadow: 0 2px 10px rgba(15, 23, 42, .25);
        }
        @endif
        /* Seitenhintergrund im PDF: fester Rahmen wiederholt sich auf jeder Seite */
        .ab-hintergrund { position: fixed; top: -{{ $l['rand'] }}mm; left: -{{ $l['rand_links'] }}mm; right: -{{ $l['rand'] }}mm; bottom: -{{ $l['rand'] }}mm; background: {{ $l['farbe_hintergrund'] }}; z-index: -1; }

        h1 { font-size: {{ $l['ueberschrift_pt'] }}pt; font-weight: bold; margin: 0 0 {{ round($l['groesse'] * 0.6) }}pt; line-height: 1.25; }
        .ab-baustein { margin: 0 0 {{ round($l['groesse'] * 0.75) }}pt; }
        .ab-anweisung { font-weight: bold; }
        .ab-anweisung .ab-symbol { display: inline-block; margin-right: 4pt; }
        .ab-zusammen { page-break-inside: avoid; }
        /* Aufgabenkopf: Nummer in eigener Zelle (hängender Einzug per text-indent landet bei DomPDF am Papierrand) */
        table.ab-kopf { border-collapse: collapse; width: 100%; }
        table.ab-kopf td { padding: 0; vertical-align: top; }
        td.ab-nummer { font-weight: bold; width: {{ round($l['groesse'] * 1.8) }}pt; }
        .ab-kopf-rest { margin-left: {{ round($l['groesse'] * 1.8) }}pt; }
        p.ab-kopf-zeile { margin: {{ round($l['groesse'] * 0.35) }}pt 0 0 0; }
        /* Überschrift, Anweisung, Einleitung („… :“) und Aufgabenkopf nie allein am Seitenende */
        h1, .ab-anweisung, .ab-einleitung, .ab-kopf-bindet, .ab-kasten-titel { page-break-after: avoid; }
        /* Blatttitel: nie zeilenweise teilen und keine „nicht trennen“-Kette anstoßen (DomPDF teilte ihn sonst) */
        /* Blatttitel (meist aus dem Dateinamen) in Textgröße fett – spart im Großdruck Platz für den Anfang der Aufgaben */
        .ab-anweisung-lang { page-break-after: auto; }
        h1.ab-titel { page-break-after: auto; page-break-inside: avoid; font-size: {{ $l['groesse'] }}pt; }
        p, .ab-kopf-ohne, td { orphans: 2; widows: 2; }
        .ab-null { font-family: '{{ \App\Services\Arbeitsblaetter\AbSatzService::familie('liberation') }}', 'DejaVu Sans', sans-serif; }
        .ab-term { }
        .ab-striche { white-space: nowrap; }
        .ab-strich { display: inline-block; width: {{ max(2, round($l['groesse'] * 0.12, 1)) }}pt; height: {{ round($l['groesse'] * 1.1, 1) }}pt; background: {{ $l['farbe_text'] }}; margin-right: {{ round($l['groesse'] * 0.28, 1) }}pt; vertical-align: middle; }
        table.ab-bildgruppe { border-collapse: collapse; width: 100%; }
        table.ab-bildgruppe tr { page-break-inside: avoid; }
        table.ab-bildgruppe td { width: {{ round(100 / $rasterSpalten, 2) }}%; vertical-align: top; padding: 0 {{ round($l['groesse'] * 0.4) }}pt {{ round($l['groesse'] * 0.6) }}pt 0; }
        table.ab-bildgruppe img { display: block; {{ $l['invertiert'] && ! $l['bild_kontrast'] ? 'background: #fff; padding: 3pt;' : '' }} }
        .ab-bild-nr { font-weight: bold; display: block; margin-bottom: 2pt; }
        .ab-bild-linie { height: {{ $l['linienabstand_pt'] }}pt; border-bottom: {{ $l['linienstaerke'] }}pt solid {{ $l['farbe_linie'] }}; margin-right: {{ round($l['groesse'] * 0.4) }}pt; }
        .ab-strich-luecke { display: inline-block; width: {{ round($l['groesse'] * 0.6, 1) }}pt; }
        .ab-kinder { margin: {{ round($l['groesse'] * 0.4) }}pt 0 0 {{ round($l['groesse'] * 1.6) }}pt; }
        .ab-luecke {
            display: inline-block; vertical-align: baseline;
            border-bottom: {{ $l['linienstaerke'] }}pt solid {{ $l['farbe_linie'] }};
            height: {{ round($l['groesse'] * 1.05, 1) }}pt; margin: 0 {{ round($l['groesse'] * 0.2, 1) }}pt; max-width: 100%;
        }
        .ab-gs { margin-top: {{ round($l['gs_band_pt'] * 2.5, 1) }}pt; }
        .ab-gs:first-child { margin-top: 0; }
        .ab-gs div { height: {{ $l['gs_band_pt'] }}pt; }
        .ab-gs .ab-gs-o { border-top: {{ max(1, round($l['linienstaerke'] * 0.8, 2)) }}pt solid {{ $l['farbe_linie'] }}; }
        .ab-gs .ab-gs-m { background: {{ $l['farbe_mittelband'] }}; border-top: {{ max(1, round($l['linienstaerke'] * 0.8, 2)) }}pt solid {{ $l['farbe_linie'] }}; border-bottom: {{ $l['linienstaerke'] }}pt solid {{ $l['farbe_linie'] }}; }
        .ab-gs .ab-gs-u { border-bottom: {{ max(1, round($l['linienstaerke'] * 0.8, 2)) }}pt solid {{ $l['farbe_linie'] }}; }
        .ab-zeichenflaeche { border: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['farbe_linie'] }}; }
        table.ab-option { width: 100%; border-collapse: separate; border-spacing: 0; margin: {{ round($l['groesse'] * 0.35) }}pt 0; page-break-inside: avoid; }
        td.ab-kaestchen-zelle { width: {{ max($l['ankreuz_pt'], round($l['groesse'] * 1.1)) + 2 * max(1, $l['linienstaerke']) }}pt; padding: 0; vertical-align: middle; }
        img.ab-kaestchen { width: {{ max($l['ankreuz_pt'], round($l['groesse'] * 1.1)) }}pt; height: {{ max($l['ankreuz_pt'], round($l['groesse'] * 1.1)) }}pt; display: block; }
        td.ab-option-text { width: 100%; padding-left: 8pt; vertical-align: middle; }
        td.ab-option-frage { padding-right: {{ round($l['groesse'] * 1.2) }}pt; vertical-align: middle; white-space: nowrap; }
        td.ab-option-kurz { padding: 0 {{ round($l['groesse'] * 1.4) }}pt 0 {{ round($l['groesse'] * 0.4) }}pt; vertical-align: middle; white-space: nowrap; }
        .ab-kasten { border: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['farbe_linie'] }}; padding: {{ round($l['groesse'] * 0.5) }}pt {{ round($l['groesse'] * 0.7) }}pt; }
        table.ab-wortliste { border-collapse: collapse; width: 100%; }
        table.ab-wortliste td { vertical-align: top; padding: 0 {{ round($l['groesse'] * 0.6) }}pt 0 0; }
        .ab-kasten-titel { font-weight: bold; margin-bottom: {{ round($l['groesse'] * 0.25) }}pt; }
        table.ab-raster { border-collapse: collapse; }
        table.ab-raster td { width: {{ $l['raster_pt'] }}pt; height: {{ $l['raster_pt'] }}pt; padding: 0; border: {{ max(0.5, round($l['linienstaerke'] * 0.5, 2)) }}pt solid {{ $l['farbe_linie'] }}; }
        .ab-schreiblinien.ab-geteilt { margin-bottom: 0; }
        .ab-linie { height: {{ $l['linienabstand_pt'] }}pt; border-bottom: {{ $l['linienstaerke'] }}pt solid {{ $l['farbe_linie'] }}; }
        @if($l['invertiert'])
        /* Kontrast invertiert: Antwortflächen hell ausgespart – zum Lesen bleibt alles hell auf dunkel, geschrieben
           wird mit Stift auf Weiß (schwarze Flächen sind auf Papier nicht beschreibbar) */
        .ab-schreiblinien { background: #fff; padding: 0 {{ round($l['groesse'] * 0.3) }}pt {{ round($l['groesse'] * 0.3) }}pt; }
        .ab-schreiblinien .ab-linie, .ab-schreiblinien .ab-gs div { border-color: #000; }
        .ab-stapel-feld .ab-linie, .ab-bild-linie { background: #fff; border-bottom-color: #000; }
        /* Abstand zum (weißen) Bild, damit Bild und Antwortfeld nicht ineinanderfließen */
        .ab-bild-linie { margin-top: {{ round($l['groesse'] * 0.35, 1) }}pt; }
        /* Abstand nach oben: sonst deckt der weiße Balken einer umbrochenen Lücke die Nenner der Brüche darüber ab */
        .ab-luecke { background: #fff; border-bottom-color: #000; margin-top: {{ round($l['groesse'] * 0.45, 1) }}pt; height: {{ round($l['groesse'] * 1.5, 1) }}pt; vertical-align: middle; }
        .ab-zeichenflaeche { background: #fff; }
        table.ab-raster td { background: #fff; border-color: #000; }
        table.ab-tabelle td.ab-antwort { background: #fff; border-color: #000; color: #000; }
        /* Kästchen mindestens 1,2 × Schriftgröße – gut zu treffen und als Kästchen zu erkennen */
        img.ab-kaestchen { width: {{ max($l['ankreuz_pt'], round($l['groesse'] * 1.2)) }}pt; height: {{ max($l['ankreuz_pt'], round($l['groesse'] * 1.2)) }}pt; }
        td.ab-kaestchen-zelle { width: {{ max($l['ankreuz_pt'], round($l['groesse'] * 1.2)) + 4 }}pt; }
        @endif
        table.ab-tabelle { border-collapse: collapse; width: 100%; }
        table.ab-tabelle tr { page-break-inside: avoid; }
        table.ab-tabelle td, table.ab-tabelle th {
            border: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['farbe_linie'] }};
            padding: {{ round($l['groesse'] * 0.3) }}pt {{ round($l['groesse'] * 0.4) }}pt;
            height: {{ round($l['zeilenhoehe_pt'] * 1.2) }}pt; text-align: left; vertical-align: middle;
        }
        table.ab-tabelle th { font-weight: bold; }
        /* zweizeiliger Kopf: Oberbegriff über seinen Spalten, darunter H | Z | E */
        table.ab-tabelle th.ab-gruppe { text-align: center; }
        table.ab-tabelle th.ab-unterkopf { text-align: center; padding-left: 1pt; padding-right: 1pt; }
        /* Ziffernfelder (Stellenwerttafel): mittig */
        /* … und breit genug, um eine Ziffer hineinzuschreiben */
        table.ab-tabelle td.ab-ziffer { text-align: center; padding-left: 1pt; padding-right: 1pt; {!! $l['schrift'] === 'atkinson' ? "font-family: '".\App\Services\Arbeitsblaetter\AbSatzService::familie('liberation')."', 'DejaVu Sans', sans-serif;" : '' !!} }
        /* Grenze zwischen den Stellenwert-Gruppen (Tonnen | Kilogramm | Gramm, kg | g = Kommastelle) kräftig */
        table.ab-tabelle .ab-gruppenstart { border-left-width: {{ max(2.5, round($l['linienstaerke'] * 3, 1)) }}pt; }
        /* nur eine Einheit in der Zelle: Antwortfeld, die Einheit rechts („____ kg“) */
        table.ab-tabelle td.ab-einheit { text-align: right; }
        /* Kärtchen zum Anmalen/Zuordnen: jedes einzeln umrandet, hell (auch im invertierten Profil) */
        table.ab-karten { border-collapse: separate; border-spacing: {{ round($l['groesse'] * 0.4) }}pt; width: 100%; page-break-inside: avoid; }
        table.ab-karten tr { page-break-inside: avoid; }
        table.ab-karten td { border: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['invertiert'] ? '#000' : $l['farbe_linie'] }}; padding: {{ round($l['groesse'] * 0.35) }}pt {{ round($l['groesse'] * 0.4) }}pt; {{ $l['invertiert'] ? 'background: #fff; color: #000;' : '' }} }
        table.ab-karten td.ab-karte-leer { border: 0; background: transparent; }
        .ab-karten-rahmen { page-break-inside: avoid; }
        @if($l['invertiert'])
        /* auf weißen Feldern (Kärtchen, Antwortzellen) dunkle Bruch- und Periodenstriche */
        table.ab-karten .ab-bruch-z, td.ab-antwort .ab-bruch-z { border-bottom-color: #000; }
        table.ab-karten .ab-periode, td.ab-antwort .ab-periode { border-top-color: #000; }
        @endif
        /* neues Teilblatt (zweite Überschrift mit wieder Aufgabe 1) beginnt auf einer neuen Seite */
        .ab-neues-blatt { page-break-before: always; }
        /* Aufgabenreihe: Päckchen ohne Rahmen, eine Zeile teilt DomPDF nie */
        table.ab-reihe { border-collapse: collapse; width: 100%; }
        table.ab-reihe tr { page-break-inside: avoid; }
        table.ab-reihe td { padding: {{ round($l['groesse'] * 0.25) }}pt {{ round($l['groesse'] * 1.0) }}pt {{ round($l['groesse'] * 0.25) }}pt 0; vertical-align: bottom; }
        /* Eintragsfeld im Gitter (im_raster): eine Ziffer je Kästchen, kräftige Grundlinie zeigt, wohin geschrieben wird */
        table.ab-raster td.ab-raster-feld { border-bottom-width: {{ max(1.5, round($l['linienstaerke'] * 1.8, 1)) }}pt; }
        table.ab-raster td.ab-ergebnisstrich { border-bottom-width: {{ max(2, round($l['linienstaerke'] * 2.5, 1)) }}pt; }
        table.ab-raster td { text-align: center; vertical-align: middle; font-size: {{ round($l['raster_pt'] * 0.7, 1) }}pt; line-height: 1; {{ $l['invertiert'] ? 'color: #000;' : '' }} }
        .ab-reihe-liste p.ab-reihe-eintrag { margin: 0 0 {{ round($l['groesse'] * 0.5) }}pt; page-break-inside: avoid; }
        /* Lücke für ein Zeichen (<, >, =, eine Ziffer): Kästchen statt Linie */
        .ab-feld { display: inline-block; vertical-align: bottom; width: {{ round($l['groesse'] * 1.3, 1) }}pt; height: {{ round($l['groesse'] * 1.3, 1) }}pt; border: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['farbe_linie'] }}; margin: 0 {{ round($l['groesse'] * 0.25, 1) }}pt; {{ $l['invertiert'] ? 'background: #fff; border-color: #000;' : '' }} }
        table.ab-gitter td, table.ab-gitter th { width: {{ round($l['groesse'] * 1.7) }}pt; height: {{ round($l['groesse'] * 1.7) }}pt; padding: 0; text-align: center; vertical-align: middle; line-height: 1; }
        table.ab-tabelle thead { display: table-header-group; }
        table.ab-tabelle.ab-kopf-einmal thead { display: table-row-group; }
        /* DomPDF: passt die erste Zeile nicht mehr auf die Seite, bliebe der Kopf allein zurück und würde danach nie
           wiederholt – so wandern Kopf (und Überschrift davor) mit der ersten Zeile auf die nächste Seite */
        table.ab-tabelle tbody tr:first-child { page-break-before: avoid; }
        table.ab-tabelle thead tr { page-break-after: avoid; }
        .ab-stapel { border: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['farbe_linie'] }}; padding: {{ round($l['groesse'] * 0.3) }}pt {{ round($l['groesse'] * 0.5) }}pt; margin-bottom: {{ round($l['groesse'] * 0.4) }}pt; }
        /* Mathe: echter Bruch, Periodenstrich, Hochzahl */
        .ab-bruch { display: inline-block; vertical-align: text-bottom; text-align: center; font-size: 100%; line-height: 1.1; margin: 0 {{ round($l['groesse'] * 0.08, 1) }}pt; }
        .ab-bruch-z { display: block; border-bottom: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['farbe_text'] }}; padding: 0 {{ round($l['groesse'] * 0.1, 1) }}pt; }
        .ab-bruch-n { display: block; padding: 0 {{ round($l['groesse'] * 0.1, 1) }}pt; }
        /* Strich direkt über genau den Ziffern der Periode (overline säße am oberen Rand der Zeilenhöhe) */
        .ab-periode { font-family: 'DejaVu Sans', sans-serif; border-top: {{ max(1, $l['linienstaerke']) }}pt solid {{ $l['farbe_text'] }}; }
        sup.ab-hoch { font-size: 70%; vertical-align: super; line-height: 0; }
        .ab-zuordnen-links { margin: 0 0 {{ round($l['groesse'] * 0.3) }}pt; }
        .ab-zuordnen-rechts { margin: {{ round($l['groesse'] * 0.6) }}pt 0; padding-left: {{ round($l['groesse'] * 0.5) }}pt; }
        .ab-zuordnen-rechts p { margin: {{ round($l['groesse'] * 0.15) }}pt 0; }
        table.ab-zuordnen-antwort { border-collapse: collapse; }
        /* Einheit, die DomPDF nie teilen darf: eine einzige Tabellenzeile (wirkt auch verschachtelt, anders als page-break-inside) */
        table.ab-block { border-collapse: collapse; width: 100%; }
        table.ab-block > tbody > tr > td, table.ab-block > tr > td { padding: 0; border: 0; }
        table.ab-zuordnen-antwort td { padding: {{ round($l['groesse'] * 0.3) }}pt {{ round($l['groesse'] * 0.6) }}pt {{ round($l['groesse'] * 0.3) }}pt 0; }
        .ab-stapel-legende { margin-bottom: {{ round($l['groesse'] * 0.5) }}pt; font-weight: bold; }
        .ab-stapel-feld { margin: {{ round($l['groesse'] * 0.15) }}pt 0; }
        .ab-stapel-kopf { font-weight: bold; }
        td.ab-stapel-kreuz { padding: 0 {{ round($l['groesse'] * 1.2) }}pt 0 {{ round($l['groesse'] * 0.4) }}pt; vertical-align: middle; }
        .ab-bild { page-break-inside: avoid; text-align: left; }
        /* Invertiert ohne Kontrast-Aufbereitung: Bilder auf weißem Grund; mit Aufbereitung sind sie selbst invertiert */
        .ab-bild img { max-width: 100%; {{ $l['invertiert'] && ! $l['bild_kontrast'] ? 'background: #fff; padding: 4pt;' : '' }} }
        .ab-bild-fehlt { border: {{ $l['linienstaerke'] }}pt dashed {{ $l['farbe_linie'] }}; padding: 8pt; font-size: {{ max(12, round($l['groesse'] * 0.7)) }}pt; }
        .ab-fuss { position: fixed; bottom: -{{ max(4, $l['rand'] - 4) }}mm; left: 0; right: 0; font-size: 9pt; font-weight: normal; letter-spacing: 0; opacity: .7; }
        @if($modus === 'html')
        .ab-fuss { position: static; margin-top: 24pt; }
        .ab-leer { font-family: sans-serif; font-size: 12pt; color: #64748b; font-weight: normal; letter-spacing: 0; }
        @endif
    </style>
</head>
<body>
@if($modus === 'pdf')
    <div class="ab-hintergrund"></div>
    @if($fusszeile)<div class="ab-fuss">{{ $fusszeile }}</div>@endif
@endif
<div class="ab-seite">
    @php
        $erste = $struktur['bausteine'][0] ?? null;
        $titelDoppelt = \App\Services\Arbeitsblaetter\AbSatzService::titelDoppelt($titel, $struktur);
        // Überschrift/Anweisung bleibt bei dem, was direkt darauf folgt (Bild, Tabelle, Raster …)
        $einheiten = [];
        // Antworttabelle „Bild 1 | (leer)“ nach einem Bildraster: statt Hin- und Herblättern eine Schreiblinie direkt
        // unter jedem Bild (Beschriftung „Bild n“) – die Tabelle entfällt
        $bildTabelle = function (array $b) {
            if ($b['typ'] !== 'tabelle') {
                return false;
            }
            $zeilen = array_values($b['zeilen'] ?? []);
            if (! empty($b['kopfzeile']) && count($zeilen) > 1) {
                array_shift($zeilen);
            }
            return $zeilen && collect($zeilen)->every(fn ($z) => preg_match('/^\s*Bild\s*\d+\s*$/iu', (string) ($z[0] ?? ''))
                && collect(array_slice(array_values($z), 1))->every(fn ($c) => trim((string) $c) === ''));
        };
        $bilderBeschriften = function (array $liste) use ($bildTabelle) {
            $ergebnis = [];
            foreach ($liste as $b) {
                if ($bildTabelle($b)) {
                    // Ziel: das letzte Bildraster davor – direkt, eine Ebene tiefer (in der Aufgabe) oder mit einem Text dazwischen
                    for ($k = count($ergebnis) - 1; $k >= max(0, count($ergebnis) - 2); $k--) {
                        if ($ergebnis[$k]['typ'] === 'bildgruppe') {
                            $ergebnis[$k]['_linie'] = true;
                            $ergebnis[$k]['_bildwort'] = true;
                            continue 2;
                        }
                        $kinder = $ergebnis[$k]['kinder'] ?? [];
                        foreach (array_reverse(array_keys($kinder)) as $ki) {
                            if ($kinder[$ki]['typ'] === 'bildgruppe') {
                                $ergebnis[$k]['kinder'][$ki]['_linie'] = true;
                                $ergebnis[$k]['kinder'][$ki]['_bildwort'] = true;
                                continue 3;
                            }
                        }
                    }
                }
                $ergebnis[] = $b;
            }
            return $ergebnis;
        };
        $vorbereiten = fn (array $liste) => $liste ? array_merge(...array_map(fn ($b) => $tabelleTeilen($tabelleVorbereiten($b)), array_values($liste))) : [];
        $liste = $bilderBeschriften($gruppieren($vorbereiten(array_map(function ($b) use ($gruppieren, $bilderBeschriften, $vorbereiten) {
            if (! empty($b['kinder'])) {
                $b['kinder'] = $bilderBeschriften($gruppieren($vorbereiten($b['kinder'])));
            }
            return $b;
        }, $struktur['bausteine']))));
        // Überschriften/Anweisungen (auch mehrere hintereinander) nie allein am Seitenende: sie bleiben beim
        // nächsten Baustein – auch bei einer Aufgabe, solange sie keine Tabellen/Kästen enthält (verschachteltes
        // „nicht teilen“ verliert in DomPDF Rahmen)
        // kurze Tabellen (bis knapp halbe Seite) auch: ein Tabellenkopf am Seitenende ohne Zeilen hilft niemandem
        $bindbar = fn (array $b) => in_array($b['typ'], ['bild', 'rechenfeld', 'schreiblinien', 'zeichenflaeche', 'ankreuzen', 'kasten', 'text', 'tabelle', 'reihe'], true)
            || ($b['typ'] === 'aufgabe' && ! collect($b['kinder'] ?? [])->contains(fn ($k) => in_array($k['typ'], ['tabelle', 'kasten', 'bildgruppe'], true)));
        for ($i = 0; $i < count($liste); $i++) {
            $b = $liste[$i];
            if (in_array($b['typ'], ['ueberschrift', 'anweisung'], true)) {
                $lauf = [$b];
                $j = $i + 1;
                while (isset($liste[$j]) && in_array($liste[$j]['typ'], ['ueberschrift', 'anweisung'], true)) {
                    $lauf[] = $liste[$j++];
                }
                // Namens-/Datumszeile gehört zur Überschrift und bindet selbst weiter an den folgenden Block
                if (isset($liste[$j]) && $liste[$j]['typ'] === 'text' && preg_match('/^\s*(name|datum)\b/iu', \App\Support\AbStruktur::segmentText($liste[$j]['inhalt'] ?? []))) {
                    $lauf[] = $liste[$j++];
                }
                if (isset($liste[$j]) && $bindbar($liste[$j]) && $zusammen(array_merge($lauf, [$liste[$j]]))) {
                    $lauf[] = $liste[$j++];
                }
                $einheiten[] = $lauf;
                $i = $j - 1;
                continue;
            }
            $naechster = $liste[$i + 1] ?? null;
            $frage = $b['typ'] === 'text' || ($b['typ'] === 'aufgabe' && empty($b['kinder']));
            if ($frage && $naechster
                && in_array($naechster['typ'], ['bild', 'rechenfeld', 'schreiblinien', 'zeichenflaeche', 'ankreuzen', 'kasten', 'tabelle'], true)
                && $zusammen([$b, $naechster])) {
                $einheit = [$b, $naechster];
                $i++;
                // Beispiel: Ausgangswert – Tafel – Ergebnis/Merksatz bleiben zusammen
                $danach = $liste[$i + 1] ?? null;
                if ($naechster['typ'] === 'tabelle' && $danach && $danach['typ'] === 'text' && mb_strlen(\App\Support\AbStruktur::segmentText($danach['inhalt'] ?? [])) <= 200
                    && $zusammen(array_merge($einheit, [$danach]))) {
                    $einheit[] = $danach;
                    $i++;
                }
                $einheiten[] = $einheit;
            } elseif ($frage && ($naechster['typ'] ?? '') === 'schreiblinien' && (int) ($naechster['anzahl'] ?? 3) > 2
                && $zusammen([$b, array_merge($naechster, ['anzahl' => 2])])) {
                // viele Linien: die Frage bleibt wenigstens mit den ersten zwei zusammen, der Rest darf umbrechen
                $einheiten[] = [$b, array_merge($naechster, ['anzahl' => 2, '_geteilt' => true])];
                $einheiten[] = [array_merge($naechster, ['anzahl' => (int) $naechster['anzahl'] - 2, '_fortsetzung' => true])];
                $i++;
            } else {
                $einheiten[] = [$b];
            }
        }
    @endphp
    @if($titel !== '' && ! $titelDoppelt)
        <h1 class="ab-titel">{{ $titel }}</h1>
    @endif

    @php
        // geschätzte Füllhöhe der ersten Seite: ein Block, der dort nicht mehr passt, darf umbrechen, statt die
        // erste Seite fast leer zu lassen (nur Titel und Name)
        $ersteSeiteY = $titel !== '' && ! $titelDoppelt ? $l['ueberschrift_pt'] * 1.3 * 2 : 0;
    @endphp
    @php
        // Mehrere Blätter in einer Erfassung: eine weitere Überschrift, nach der wieder Aufgabe 1 kommt, obwohl es
        // schon eine Aufgabe 1 gab → neues Teilblatt auf neuer Seite
        $schonEins = false;
        $neuesBlatt = [];
        foreach ($einheiten as $ei => $einheit) {
            $erste = $einheit[0];
            $mitName = collect($einheit)->contains(fn ($e) => $e['typ'] === 'text' && preg_match('/^\s*name\b/iu', \App\Support\AbStruktur::segmentText($e['inhalt'] ?? [])));
            if ($erste['typ'] === 'ueberschrift' && $ei > 0 && $mitName) {
                // eigenes Namensfeld = eigenes Teilblatt
                $neuesBlatt[$ei] = true;
            } elseif ($erste['typ'] === 'ueberschrift' && $ei > 0 && $schonEins) {
                for ($k = $ei; $k < count($einheiten); $k++) {
                    $a = collect($einheiten[$k])->firstWhere('typ', 'aufgabe');
                    if ($a) {
                        $neuesBlatt[$ei] = ($a['nummer'] ?? '') === '1';
                        break;
                    }
                }
            }
            $schonEins = $schonEins || collect($einheit)->contains(fn ($e) => $e['typ'] === 'aufgabe' && ($e['nummer'] ?? '') === '1');
        }
    @endphp
    @forelse($einheiten as $einheit)
        @if(! empty($neuesBlatt[$loop->index]))<div class="ab-neues-blatt"></div>@endif
        @php
            $hEinheit = $hoehe($einheit);
            $loesen = $ersteSeiteY !== null && $ersteSeiteY < $l['nutzhoehe_pt'] * 0.5 && $ersteSeiteY + $hEinheit > $l['nutzhoehe_pt'] * 0.95;
            $ersteSeiteY = $ersteSeiteY !== null && $ersteSeiteY + $hEinheit < $l['nutzhoehe_pt'] ? $ersteSeiteY + $hEinheit : null;
        @endphp
        @if(count($einheit) > 1 && $loesen)
            @foreach($einheit as $b)@include('pdf.arbeitsblatt-baustein', ['b' => $b, 'imPaar' => true])@endforeach
        @elseif(count($einheit) > 1)
            {{-- nur Überschriften/Anweisungen (der folgende Block war zu groß): sie bleiben trotzdem bei dessen Anfang --}}
            {{-- nicht am Blattanfang: passt die Kette nicht auf eine Seite, setzt DomPDF davor um → leere erste Seite --}}
            <div class="ab-zusammen {{ ! $loop->first && collect($einheit)->every(fn ($e) => in_array($e['typ'], ['ueberschrift', 'anweisung'], true)) ? 'ab-kopf-bindet' : '' }}">
                @foreach($einheit as $b)@include('pdf.arbeitsblatt-baustein', ['b' => $b, 'imPaar' => true])@endforeach
            </div>
        @else
            @include('pdf.arbeitsblatt-baustein', ['b' => $einheit[0]])
        @endif
    @empty
        @if($modus === 'html')
            <p class="ab-leer">Noch keine Bausteine – links im Editor hinzufügen.</p>
        @endif
    @endforelse

    @if($modus === 'html' && $fusszeile)<div class="ab-fuss">{{ $fusszeile }}</div>@endif
</div>
</body>
</html>
