<?php

namespace App\Services\Arbeitsblaetter;

use App\Models\Arbeitsblaetter\AngepasstesBlatt;
use App\Support\AbProfil;
use App\Support\AbStruktur;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Setzt ein Blatt (Struktur + Profilwerte) neu: PDF über DomPDF, HTML-Vorschau aus derselben
 * Blade-Vorlage (`pdf/arbeitsblatt.blade.php`) und optional DOCX über PHPWord.
 *
 * Schrift, Größe, Abstände, Farben und Format kommen ausschließlich aus dem Profil.
 */
class AbSatzService
{
    public const SCHRIFT_DATEIEN = [
        'atkinson' => ['AtkinsonHyperlegible-Regular.ttf', 'AtkinsonHyperlegible-Bold.ttf'],
        'liberation' => ['LiberationSans-Regular.ttf', 'LiberationSans-Bold.ttf'],
        'dejavu' => ['DejaVuSans.ttf', 'DejaVuSans-Bold.ttf'],
        // Microsoft-Schriften: dürfen nicht mitgeliefert werden – die Schule legt ihre lizenzierten
        // Dateien in `config('arbeitsblaetter.schriften_pfad')` ab, sonst greift die Ersatzschrift.
        'arial' => ['arial.ttf', 'arialbd.ttf'],
        'verdana' => ['verdana.ttf', 'verdanab.ttf'],
    ];

    /** Ersatz, wenn die Microsoft-Schrift fehlt: Liberation Sans ist maßgleich zu Arial, DejaVu Sans ähnelt Verdana. */
    public const ERSATZ = [
        'arial' => 'liberation',
        'verdana' => 'dejavu',
    ];

    /** Schriften, die die Schule selbst bereitstellen kann. */
    public static function eigeneSchriften(): array
    {
        return array_keys(self::ERSATZ);
    }

    /**
     * Pfad einer Schriftdatei (eigene Schriften in resources/fonts, DejaVu von DomPDF, Arial/Verdana aus dem
     * Schriftordner der Schule). Fehlt Arial/Verdana, wird die Ersatzschrift geliefert.
     */
    public static function schriftPfad(string $schrift, int $schnitt = 0): ?string
    {
        if (isset(self::ERSATZ[$schrift])) {
            return self::originalPfad($schrift, $schnitt) ?? self::schriftPfad(self::ERSATZ[$schrift], $schnitt);
        }
        $datei = self::SCHRIFT_DATEIEN[$schrift][$schnitt] ?? null;
        if (! $datei) {
            return null;
        }
        $pfad = $schrift === 'dejavu'
            ? base_path('vendor/dompdf/dompdf/lib/fonts/'.$datei)
            : resource_path('fonts/arbeitsblaetter/'.$datei);

        return is_file($pfad) ? $pfad : null;
    }

    /** Datei der Microsoft-Schrift im Schriftordner der Schule (Groß-/Kleinschreibung egal) oder null. */
    public static function originalPfad(string $schrift, int $schnitt = 0): ?string
    {
        $datei = self::SCHRIFT_DATEIEN[$schrift][$schnitt] ?? null;
        $ordner = rtrim((string) config('arbeitsblaetter.schriften_pfad'), '/');
        if (! $datei || $ordner === '' || ! is_dir($ordner)) {
            return null;
        }
        // tatsächlichen Dateinamen aus dem Verzeichnis nehmen (Windows unterscheidet Groß-/Kleinschreibung nicht)
        foreach (scandir($ordner) ?: [] as $name) {
            if (strtolower($name) === strtolower($datei) && is_file($ordner.'/'.$name)) {
                return $ordner.'/'.$name;
            }
        }

        return null;
    }

    /**
     * Interner Familienname für @font-face. DomPDF merkt sich Familie → Datei dauerhaft (storage/fonts);
     * der Name enthält deshalb die genutzte Datei, damit z. B. nach dem Laden der echten Verdana nicht
     * weiter die zuvor genutzte Ersatzschrift erscheint.
     */
    public static function familie(string $schrift): string
    {
        $pfad = (string) self::schriftPfad($schrift, 0).'|'.(string) self::schriftPfad($schrift, 1);

        return 'ab-'.$schrift.'-'.substr(md5($pfad), 0, 8);
    }

    /** Wird für die Schrift die Ersatzschrift verwendet? */
    public static function nutztErsatz(string $schrift): bool
    {
        return isset(self::ERSATZ[$schrift]) && (! self::originalPfad($schrift, 0) || ! self::originalPfad($schrift, 1));
    }

    /** Bezeichnung für die Auswahl, z. B. „Verdana (Ersatz: DejaVu Sans)“. */
    public static function schriftLabel(string $schrift): string
    {
        $name = AbProfil::SCHRIFTEN[$schrift] ?? $schrift;

        return self::nutztErsatz($schrift) ? $name.' (Ersatz: '.AbProfil::SCHRIFTEN[self::ERSATZ[$schrift]].')' : $name;
    }

    /** Sind alle mitgelieferten Schriften vorhanden? Liefert die fehlenden Dateien (Arial/Verdana zählen nicht). */
    public static function fehlendeSchriften(): array
    {
        $fehlt = [];
        foreach (self::SCHRIFT_DATEIEN as $schrift => $dateien) {
            if (isset(self::ERSATZ[$schrift])) {
                continue;
            }
            foreach ($dateien as $i => $datei) {
                if (! self::schriftPfad($schrift, $i)) {
                    $fehlt[] = $datei;
                }
            }
        }

        return $fehlt;
    }

    /** HTML (Vorschau im Editor bzw. Grundlage für das PDF). */
    public function html(AngepasstesBlatt $blatt, array $profilWerte, string $modus = 'html', ?array $struktur = null, ?string $fusszeile = null, ?string $titel = null): string
    {
        $struktur = AbStruktur::normalisieren($struktur ?? $blatt->strukturGueltig());
        $layout = AbProfil::layout($profilWerte);
        $layout['schrift_familie'] = self::familie($layout['schrift']);

        return view('pdf.arbeitsblatt', [
            'titel' => $titel ?? (string) $blatt->titel,
            'struktur' => $struktur,
            'l' => $layout,
            'modus' => $modus,
            'schriften' => $this->schriften($layout['schrift'], $modus),
            'bild' => $this->bildQuelle($blatt, $layout, $modus),
            'bildMasse' => $this->bildMasse($blatt),
            'fusszeile' => $fusszeile,
        ])->render();
    }

    /** PDF als Binärinhalt. */
    public function pdf(AngepasstesBlatt $blatt, array $profilWerte, ?array $struktur = null, ?string $fusszeile = null): string
    {
        $inhalt = $this->pdfSetzen($blatt, $profilWerte, $struktur, $fusszeile);

        // Sicherheitsnetz: Ein „nicht teilen“-Block, der in Wahrheit höher als eine Seite ist, schneidet DomPDF ab.
        // Fehlen Wörter im Ergebnis, wird ohne Umbruchsperre neu gesetzt – lieber geteilt als unvollständig.
        if (($profilWerte['aufgabe_nicht_teilen'] ?? false) && $this->fehlendeWoerter($inhalt, $struktur ?? $blatt->strukturGueltig())) {
            $inhalt = $this->pdfSetzen($blatt, array_merge($profilWerte, ['aufgabe_nicht_teilen' => false]), $struktur, $fusszeile);
        }

        return $inhalt;
    }

    /**
     * Wörter der Struktur (ohne Bildbeschreibungen und Strichlisten), die im gesetzten PDF fehlen.
     *
     * @return list<string>
     */
    public function fehlendeWoerter(string $pdf, array $struktur): array
    {
        $ohneBilder = function (array $liste) use (&$ohneBilder) {
            $liste = array_filter($liste, fn ($b) => ($b['typ'] ?? '') !== 'bild');

            return array_values(array_map(function ($b) use ($ohneBilder) {
                if (! empty($b['kinder'])) {
                    $b['kinder'] = $ohneBilder($b['kinder']);
                }
                // Tabellenköpfe zählen nicht: Ankreuz-Blöcke und Spaltenpaare setzen sie bewusst verkürzt oder gar nicht
                if (($b['typ'] ?? '') === 'tabelle' && ! empty($b['kopfzeile']) && count($b['zeilen'] ?? []) > 1) {
                    $b['zeilen'] = array_slice($b['zeilen'], 1);
                }

                return $b;
            }, $liste));
        };
        $struktur = AbStruktur::normalisieren($struktur);
        $struktur['bausteine'] = $ohneBilder($struktur['bausteine']);
        $woerter = fn (string $t) => array_count_values(array_filter(
            preg_split('/[^\p{L}]+/u', mb_strtolower($t)) ?: [],
            // „Periode“ wird als Strich über den Ziffern gesetzt (textHtml())
            fn ($w) => mb_strlen($w) >= 3 && ! preg_match('/^[il]+$/u', $w) && $w !== 'periode',
        ));

        try {
            $text = (new \Smalot\PdfParser\Parser)->parseContent($pdf)->getText();
        } catch (\Throwable) {
            return []; // Prüfung nicht möglich – Ergebnis nicht verwerfen
        }
        $ist = $woerter($text);
        // Die Textextraktion klebt Nachbarzellen von Tabellen zusammen („VaterSofa“) – dann als Teilstück zählen
        $gequetscht = mb_strtolower(preg_replace('/[^\p{L}]+/u', '', $text) ?? '');
        $fehlt = [];
        foreach ($woerter(AbStruktur::klartext($struktur)) as $wort => $anzahl) {
            if (($ist[$wort] ?? 0) < $anzahl && substr_count($gequetscht, $wort) < $anzahl) {
                $fehlt[] = $wort;
            }
        }

        return $fehlt;
    }

    private function pdfSetzen(AngepasstesBlatt $blatt, array $profilWerte, ?array $struktur, ?string $fusszeile): string
    {
        $layout = AbProfil::layout($profilWerte);
        $this->schriftCacheSicherstellen();

        $pdf = Pdf::loadHTML($this->html($blatt, $profilWerte, 'pdf', $struktur, $fusszeile));
        $pdf->setPaper($layout['format'], 'portrait');
        // Schriftordner der Schule (Arial/Verdana) darf außerhalb des Projekts liegen → in den chroot aufnehmen
        $chroot = array_values(array_filter([realpath(base_path()), realpath((string) config('arbeitsblaetter.schriften_pfad')) ?: null]));
        // Abbildungen kommen als Data-URI – config/dompdf.php erlaubt data:// nicht, daher hier ausdrücklich
        $protokolle = ['data://' => ['rules' => []], 'file://' => ['rules' => []]];
        $pdf->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans', 'chroot' => $chroot, 'allowedProtocols' => $protokolle], true);

        return $pdf->output();
    }

    /** DOCX als Binärinhalt (dieselbe Struktur, Profilschrift und -größe). */
    public function docx(AngepasstesBlatt $blatt, array $profilWerte, ?array $struktur = null, ?string $fusszeile = null): string
    {
        $struktur = AbStruktur::normalisieren($struktur ?? $blatt->strukturGueltig());
        $l = AbProfil::layout($profilWerte);

        $word = new PhpWord();
        // Word nutzt immer den echten Namen (Arial/Verdana sind auf Schulrechnern vorhanden)
        $word->setDefaultFontName($l['schrift_name']);
        $word->setDefaultFontSize((int) round($l['groesse']));
        $word->setDefaultParagraphStyle([
            'spacing' => Converter::pointToTwip(round($l['groesse'] * 0.5)),
            'lineHeight' => $l['zeilenabstand'],
        ]);
        $schrift = ['bold' => $l['fett'], 'spacing' => (int) round($l['buchstabenabstand'] * $l['groesse'] * 20)];

        $rand = Converter::cmToTwip($l['rand'] / 10);
        $abschnitt = $word->addSection([
            'paperSize' => $l['format'],
            'marginTop' => $rand, 'marginBottom' => $rand, 'marginLeft' => Converter::cmToTwip($l['rand_links'] / 10), 'marginRight' => $rand,
        ]);
        if ($fusszeile) {
            $abschnitt->addFooter()->addText($fusszeile, ['size' => 9]);
        }

        if (trim((string) $blatt->titel) !== '' && ! self::titelDoppelt((string) $blatt->titel, $struktur)) {
            $abschnitt->addText($blatt->titel, array_merge($schrift, ['bold' => true, 'size' => (int) round($l['ueberschrift_pt'])]));
        }

        $temp = [];
        foreach ($struktur['bausteine'] as $b) {
            $this->docxBaustein($abschnitt, $b, $l, $schrift, $blatt, $temp, 0);
        }

        $pfad = $this->tempDatei('ab_docx_', 'docx');
        $word->save($pfad, 'Word2007');
        $inhalt = (string) file_get_contents($pfad);
        @unlink($pfad);
        foreach ($temp as $datei) {
            @unlink($datei);
        }

        return $inhalt;
    }

    /**
     * Text eines Bausteins als HTML für den Satz (escaped, Zeilenumbrüche):
     * - Strichlisten („IIII“, „| | |“) werden echte, gut zählbare Striche in Fünfergruppen.
     * - Rechenterme und Brüche („7/25“, „2 · 5 = 10“, „2 2/11“) brechen nicht mitten im Term um.
     * - Atkinson Hyperlegible hat eine Null mit Schrägstrich („Ø“-Verwechslung, v. a. in Mathe) –
     *   Nullen werden mit einer Schrift ohne Schrägstrich gesetzt.
     */
    /** Einheiten, die nie von ihrer Zahl getrennt werden („5100 kg“, „3/4 t“, „1,50 €“). */
    public const EINHEITEN = 'mg|g|kg|t|mm|cm|dm|m|km|ml|cl|l|hl|ct|€|s|min|h|°C|%|m²|m³|cm²|dm²|km²|cm³';

    /** Leerzeichen zwischen Zahl und Einheit → geschütztes Leerzeichen (Satz und Breitenschätzung). */
    public static function einheitenBinden(string $text): string
    {
        $text = preg_replace('/(\d|[½¼¾])[ \t]+('.self::EINHEITEN.')(?![\p{L}\d])/u', "$1\u{00A0}$2", $text) ?? $text;

        // zusammengesetzte Größe („4 t 250 kg“, „3 kg 1 g“) bleibt eine Einheit – sonst liest das Kind zwei Angaben
        return preg_replace('/(\x{00A0}(?:'.self::EINHEITEN.'))[ \t]+(?=\d[\d.,\/]*\x{00A0}(?:'.self::EINHEITEN.')(?![\p{L}\d]))/u', "$1\u{00A0}", $text) ?? $text;
    }

    /**
     * Rechenfeld mit `im_raster`: Vorgabe Kästchen für Kästchen ins Gitter legen – je Zeile der Vorgabe eine
     * Kästchenreihe, jedes Zeichen ein Kästchen, Leerraum ein leeres Kästchen, eine Lücke so viele Eintragsfelder
     * wie ihre Länge (eine Ziffer je Kästchen, damit Einer, Zehner, Hunderter untereinander stehen).
     * Eine Zeile, die nicht passt, verliert erst ihre Leerkästchen und wird dann umbrochen.
     *
     * @return list<list<array{z: ?string, feld: bool}>> Reihen mit Zellen (z = Zeichen, feld = Eintragsfeld)
     */
    public static function rasterZeilen(array $inhalt, int $spalten): array
    {
        $spalten = max(1, $spalten);
        $zeilen = [[]];
        foreach ($inhalt as $s) {
            if (($s['typ'] ?? '') === 'luecke') {
                $n = max(1, min($spalten, (int) ($s['laenge'] ?? 3)));
                for ($i = 0; $i < $n; $i++) {
                    $zeilen[count($zeilen) - 1][] = ['z' => null, 'feld' => true];
                }

                continue;
            }
            foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", (string) ($s['text'] ?? ''))) as $i => $teil) {
                if ($i > 0) {
                    $zeilen[] = [];
                }
                foreach (mb_str_split($teil) as $zeichen) {
                    $aktuell = &$zeilen[count($zeilen) - 1];
                    if (preg_match('/^\s$/u', $zeichen)) {
                        // Leerraum: höchstens ein leeres Kästchen, nie am Zeilenanfang
                        $letzte = $aktuell ? $aktuell[count($aktuell) - 1] : null;
                        if ($letzte && ($letzte['z'] !== null || $letzte['feld'])) {
                            $aktuell[] = ['z' => null, 'feld' => false];
                        }
                    } else {
                        $aktuell[] = ['z' => $zeichen, 'feld' => false];
                    }
                    unset($aktuell);
                }
            }
        }

        $reihen = [];
        foreach ($zeilen as $zeile) {
            while ($zeile && ! $zeile[count($zeile) - 1]['feld'] && $zeile[count($zeile) - 1]['z'] === null) {
                array_pop($zeile);
            }
            if (count($zeile) > $spalten) {
                $zeile = array_values(array_filter($zeile, fn ($c) => $c['feld'] || $c['z'] !== null));
            }
            if ($zeile && count($zeile) < $spalten) {
                array_unshift($zeile, ['z' => null, 'feld' => false]); // ein Kästchen Rand wie im Heft
            }
            foreach ($zeile ? array_chunk($zeile, $spalten) : [[]] as $stueck) {
                $reihen[] = $stueck;
            }
        }
        // Leerzeilen am Ende sind freie Kästchenreihen – die zählt `reihen`
        while ($reihen && $reihen[count($reihen) - 1] === []) {
            array_pop($reihen);
        }

        return $reihen;
    }

    /** Zelle, in der nur eine Einheit steht: Antwortfeld mit vorgedruckter Einheit („___ kg“). */
    public static function nurEinheit(string $zelle): bool
    {
        // auch Vorlagen wie „, kg“, „t   kg“, „, t“ (Komma und Einheiten vorgedruckt, Zahlen fehlen)
        return (bool) preg_match('/^\s*[,.:]?\s*(?:'.self::EINHEITEN.')(?:\s+[,.:]?\s*(?:'.self::EINHEITEN.'))*\s*$/u', $zelle);
    }

    /** Antwortvorlage „t kg“ / „, kg“: vor jedem vorgedruckten Teil Platz für die Zahl. */
    public static function einheitenVorlageHtml(string $zelle, array $l): string
    {
        $teile = preg_split('/\s+/u', trim(preg_replace('/([,.:])/u', ' $1 ', $zelle) ?? $zelle)) ?: [];
        // in em: die Tabellenschrift kann kleiner sein als die Profilgröße
        // Platz für bis zu drei handgeschriebene Ziffern vor jedem vorgedruckten Teil („___ t ___ kg“, „___ , ___ kg“)
        $platz = '<span style="display: inline-block; width: 2.8em"></span>';

        return implode('', array_map(fn ($t) => $platz.e($t), array_filter($teile, fn ($t) => $t !== '')));
    }

    public static function textHtml(string $text, array $l): string
    {
        $text = (string) $text;
        if (preg_match('/^\s*(?:[I|l]\s*){2,}\s*$/u', $text)) {
            $anzahl = preg_match_all('/[I|l]/u', $text);
            $html = '';
            for ($i = 1; $i <= $anzahl; $i++) {
                $html .= '<span class="ab-strich"></span>'.($i % 5 === 0 && $i < $anzahl ? '<span class="ab-strich-luecke"></span>' : '');
            }

            return '<span class="ab-striche" title="'.$anzahl.'">'.$html.'</span>';
        }

        $text = self::matheMarken(self::einheitenBinden($text));
        $nullErsetzen = ($l['schrift'] ?? '') === 'atkinson';
        // Terme: Zahl (Operator Zahl)+ bzw. gemischte Zahl „2 2/11“ – als Ganzes zusammenhalten
        $zahl = '(?:\d+\s\d+\/\d+|\(?\d+(?:[.,]\d+)?\)?)';
        $teile = preg_split('/('.$zahl.'(?:\s?[\/:·×x*+\-−–=<>]\s?'.$zahl.')+|\d+\s\d+\/\d+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $html = '';
        // DomPDF bricht an JEDER Span-Grenze um (auch mitten in „−0,1“) und zwischen mehreren nowrap-Spans gar nicht
        // mehr (Listen liefen über den Rand). Deshalb: Terme über geschützte Leerzeichen zusammenhalten, und eine
        // Zahl bzw. ein kurzer Term mit Null steht als Ganzes in der Ersatzschrift (Atkinsons Null ist durchgestrichen).
        $nullSpan = fn (string $s) => '<span class="ab-null">'.$s.'</span>';
        foreach ($teile as $i => $teil) {
            $stueck = e($teil);
            $term = $i % 2 === 1 && mb_strlen($teil) <= 14;
            if ($term) {
                $stueck = str_replace(' ', '&nbsp;', $stueck);
                if ($nullErsetzen && str_contains($teil, '0')) {
                    $stueck = $nullSpan($stueck);
                }
                $html .= '<span class="ab-term">'.$stueck.'</span>';

                continue;
            }
            if ($nullErsetzen) {
                // Entities („&#039;“) bleiben heil
                // die Einheit gehört mit in die Spanne – DomPDF bricht an Span-Grenzen trotz geschütztem Leerzeichen um („30 | g“)
                // ganze (zusammengesetzte) Größe in eine Spanne, sobald irgendwo eine Null vorkommt
                $u = '(?:'.self::EINHEITEN.')(?![\p{L}\d])';
                $stueck = preg_replace_callback('/(?<![&#\d])[−-]?\d[\d.,]*(?<=\d)(?![\d;])(?:\x{00A0}'.$u.'(?:\x{00A0}\d[\d.,]*\x{00A0}'.$u.')*)?/u',
                    fn ($m) => str_contains($m[0], '0') ? $nullSpan($m[0]) : $m[0], $stueck) ?? $stueck;
            }
            $html .= $stueck;
        }

        // Periode: Rahmen oben an einem Inline-Span in DejaVu Sans – knapp über genau diesen Ziffern, volle Breite.
        // (inline-block verschob die Ziffer, U+0305 klebte auf ihr, overline in Atkinson schwebte zu hoch)
        $html = preg_replace_callback('/\x{E000}(.*?)\x{E001}/u', fn ($m) => '<span class="ab-periode">'.strip_tags($m[1]).'</span>', $html) ?? $html;

        return strtr(nl2br($html, false), [
            self::HOCH[0] => '<sup class="ab-hoch">', self::HOCH[1] => '</sup>',
            self::BRUCH[0] => '<span class="ab-bruch"><span class="ab-bruch-z">', self::BRUCH[1] => '</span><span class="ab-bruch-n">', self::BRUCH[2] => '</span></span>',
        ]);
    }

    /** Platzhalter (Private Use Area) für den Mathe-Satz – überstehen das Escapen und werden am Ende zu HTML. */
    private const PERIODE = ["\u{E000}", "\u{E001}"];

    private const HOCH = ["\u{E002}", "\u{E003}"];

    private const BRUCH = ["\u{E004}", "\u{E005}", "\u{E006}"];

    /**
     * Mathe so, wie sie auf dem Papier steht: „0,16 (Periode 16)“ → Strich über 16, „x^2“ → Hochzahl,
     * „2 2/11“ und „3/4“ → echter Bruch (Zähler über Nenner). Brüche nur in Texten, die nach Mathe aussehen
     * (Rechenzeichen, gemischte Zahl, „Bruch“) – „Klasse 5/6“ bleibt, wie es ist.
     */
    private static function matheMarken(string $text): string
    {
        $text = preg_replace_callback('/(\d+[,.]\d*?)(\d+)\s*\(\s*Periode\s+(\d+)\s*\)/iu', function ($m) {
            $zahl = $m[1].$m[2];

            return str_ends_with($zahl, $m[3])
                ? substr($zahl, 0, -strlen($m[3])).self::PERIODE[0].$m[3].self::PERIODE[1]
                : $m[0];
        }, $text) ?? $text;
        $text = preg_replace('/\^\s*\(?([−\-]?\d+)\)?/u', self::HOCH[0].'$1'.self::HOCH[1], $text) ?? $text;

        // Bruchzeichen (½, ¼ …) sind im Druck winzig – wie „1/2“ als echter Bruch setzen
        $zeichen = ['½' => '1/2', '¼' => '1/4', '¾' => '3/4', '⅓' => '1/3', '⅔' => '2/3', '⅛' => '1/8', '⅕' => '1/5', '⅒' => '1/10'];
        $text = preg_replace_callback('/(\d?)\s?([½¼¾⅓⅔⅛⅕⅒])/u', fn ($m) => ($m[1] !== '' ? $m[1].' ' : '').$zeichen[$m[2]], $text) ?? $text;
        $bruch = '(?<![\d\/.,])(\d{1,4})\/(\d{1,4})(?![\d\/])';
        $mathe = preg_match('/[=+·×:\x{E002}]|[(−\-]\d+\/\d|\d\s\d+\/\d|br(u|ü)ch/iu', $text) || preg_match('/^\s*[(−\-]?\d+\/\d+\)?\s*$/u', $text)
            // Bruch mit Einheit („1/2 t“, „3/4 kg“) ist immer ein Bruch, kein Datum oder „Klasse 5/6“
            || preg_match('/\d\/\d+[\s\x{00A0}]('.self::EINHEITEN.')(?![\p{L}\d])/u', $text);
        if ($mathe && preg_match('/'.$bruch.'/u', $text)) {
            // gemischte Zahl: Ganzes und Bruch nicht trennen
            $text = preg_replace('/(\d)[\s\x{00A0}]+(?=\d{1,4}\/\d)/u', "$1\u{00A0}", $text) ?? $text;
            $text = preg_replace('/'.$bruch.'/u', self::BRUCH[0].'$1'.self::BRUCH[1].'$2'.self::BRUCH[2], $text) ?? $text;
        }

        return $text;
    }

    /**
     * Steckt der Titel schon in der ersten Überschrift (oder umgekehrt, z. B. Dateiname
     * „06 d4 akkusativobjekt 1“ ↔ „Das Akkusativobjekt 1“)? Dann nicht doppelt ausgeben.
     * Verglichen werden die Wörter ab 4 Buchstaben: stecken alle des einen im anderen, ist es doppelt.
     */
    public static function titelDoppelt(string $titel, array $struktur): bool
    {
        // Titel aus einem Dateinamen („05 d2 offene geschlossene silben 1“) wird nie gedruckt –
        // auch nicht, wenn die Erkennung keine Überschrift gefunden hat
        if (preg_match('/\d/u', $titel) && mb_strtolower($titel) === $titel) {
            return true;
        }
        $erste = $struktur['bausteine'][0] ?? null;
        if (! $erste || $erste['typ'] !== 'ueberschrift') {
            return false;
        }
        $woerter = fn ($t) => array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $t)) ?: [],
            fn ($w) => mb_strlen($w) >= 4
        ));
        $a = $woerter($titel);
        $b = $woerter($erste['text'] ?? '');
        if (! $a || ! $b) {
            return mb_strtolower(trim($titel)) === mb_strtolower(trim((string) ($erste['text'] ?? '')));
        }

        return ! array_diff($b, $a) || ! array_diff($a, $b);
    }

    // ─── intern: HTML/PDF ────────────────────────────────────────────────────

    /** @return array<string, array{0: string, 1: string}> Familie → [normal, fett] */
    private function schriften(string $schrift, string $modus): array
    {
        $ergebnis = [];
        // Atkinson: Zahlen mit Null stehen in Liberation Sans (Atkinsons Null ist durchgestrichen) –
        // maßlich nah an Atkinson, DejaVu fiel sichtbar größer und breiter aus
        $benoetigt = $schrift === 'atkinson' ? ['atkinson', 'liberation'] : [$schrift];
        foreach (array_keys(self::SCHRIFT_DATEIEN) as $name) {
            if (! in_array($name, $benoetigt, true)) {
                continue;
            }
            $dateien = [];
            foreach ([0, 1] as $schnitt) {
                $pfad = self::schriftPfad($name, $schnitt);
                if (! $pfad) {
                    continue 2;
                }
                $dateien[] = $modus === 'pdf'
                    ? $pfad
                    : route('arbeitsblaetter.schrift', ['schrift' => $name, 'schnitt' => $schnitt ? 'fett' : 'normal']);
            }
            $ergebnis[self::familie($name)] = $dateien;
        }

        return $ergebnis;
    }

    /**
     * Seitenverhältnis (Höhe/Breite) der gespeicherten Abbildung – nach Feinschnitt und Rand weicht es
     * von der KI-Box ab; die Höhenschätzung für den Seitenumbruch braucht das echte.
     */
    private function bildMasse(AngepasstesBlatt $blatt): \Closure
    {
        $medien = $blatt->exists ? $blatt->getMedia(AngepasstesBlatt::ABBILDUNGEN)->keyBy('id') : collect();
        $cache = [];

        return function (int $mediaId) use ($medien, &$cache): ?float {
            if (! array_key_exists($mediaId, $cache)) {
                $pfad = $medien->get($mediaId)?->getPath();
                $masse = $pfad && is_file($pfad) ? @getimagesize($pfad) : false;
                $cache[$mediaId] = $masse && $masse[0] > 0 ? $masse[1] / $masse[0] : null;
            }

            return $cache[$mediaId];
        };
    }

    private function bildQuelle(AngepasstesBlatt $blatt, array $layout, string $modus): \Closure
    {
        $medien = $blatt->exists ? $blatt->getMedia(AngepasstesBlatt::ABBILDUNGEN)->keyBy('id') : collect();

        return function (int $mediaId) use ($medien, $blatt, $layout, $modus): ?string {
            /** @var Media|null $media */
            $media = $medien->get($mediaId);
            if (! $media) {
                return null;
            }
            $invertieren = $layout['bild_kontrast'] && $layout['invertiert'];
            if ($modus !== 'pdf') {
                $darstellung = $layout['bild_kontrast'] ? ['darstellung' => $invertieren ? 'invertiert' : 'kontrast'] : [];

                return route('arbeitsblaetter.abbildungen.show', [$blatt, $media->id] + $darstellung);
            }
            $inhalt = $this->bildInhalt($media, $layout['bild_kontrast'], $invertieren);

            return $inhalt ? 'data:image/png;base64,'.base64_encode($inhalt) : null;
        };
    }

    /**
     * Bildinhalt als PNG, bei Bedarf kontrastreich: Graustufen, Mitteltöne abgedunkelt (feine
     * Linien und helle Farben bleiben sichtbar und unterscheidbar), Papierweiß bleibt weiß.
     * `$invertieren` (Schema Weiß auf Schwarz): danach umkehren – weiße Linien auf Schwarz.
     */
    public function bildInhalt(Media $media, bool $kontrast, bool $invertieren = false): ?string
    {
        try {
            $roh = file_get_contents($media->getPath());
        } catch (\Throwable) {
            return null;
        }
        if ($roh === false || $roh === '') {
            return null;
        }
        if (! function_exists('imagecreatefromstring')) {
            return $roh;
        }
        $bild = @imagecreatefromstring($roh);
        if (! $bild) {
            return null;
        }
        if ($kontrast) {
            $bild = $this->kontrastBild($bild, $invertieren);
        }
        ob_start();
        imagepng($bild, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($bild);

        return $png;
    }

    /**
     * Kontrastfassung über eine Tonwertkurve auf der Graupalette (schnell, keine Pixelschleife):
     * Papierweiß (≥ 240) bleibt weiß, alles andere wird kräftig abgedunkelt – feine, helle Linien
     * (z. B. Ausmalraster in Hellblau) werden deutlich sichtbar, Farbflächen bleiben als Grautöne
     * unterscheidbar. Invertiert: stärkere Kurve, danach umgekehrt (helle Linien auf Schwarz).
     */
    private function kontrastBild(\GdImage $bild, bool $invertieren): \GdImage
    {
        $b = imagesx($bild);
        $h = imagesy($bild);
        // Transparenz auf weißes Papier legen
        $flach = imagecreatetruecolor($b, $h);
        imagefill($flach, 0, 0, imagecolorallocate($flach, 255, 255, 255));
        imagecopy($flach, $bild, 0, 0, 0, 0, $b, $h);
        imagedestroy($bild);

        // Farbige Grafiken/Fotos (Halloween-Figuren, Karten): Graustufen + Tonkurve zerstören helle Motive
        // (das weiße Gespenst verschwindet) – sie bleiben, wie sie sind, auf heller Fläche
        if ($this->farbig($flach)) {
            return $flach;
        }

        imagefilter($flach, IMG_FILTER_GRAYSCALE);
        // kein Weichzeichnen: feine helle Linien (Ausmalraster) würden sonst zu Papier
        imagetruecolortopalette($flach, false, 256);
        $weiss = 215; // helle Flächen/Raster/Papiergrau werden Papier – nur Linien und Formen bleiben
        for ($i = 0, $n = imagecolorstotal($flach); $i < $n; $i++) {
            $grau = imagecolorsforindex($flach, $i)['red'];
            if ($grau >= $weiss) {
                $neu = 255;
            } else {
                $neu = $invertieren
                    ? (int) round(80 * ($grau / $weiss) ** 1.4)
                    : (int) round(130 * ($grau / $weiss) ** 1.8);
            }
            if ($invertieren) {
                $neu = 255 - $neu;
            }
            imagecolorset($flach, $i, $neu, $neu, $neu);
        }
        imagepalettetotruecolor($flach);

        return $flach;
    }

    /** Mehr als 12 % der nicht-weißen Bildpunkte deutlich farbig (Stichprobe)? Dann keine Kontrastkurve. */
    private function farbig(\GdImage $bild): bool
    {
        $b = imagesx($bild);
        $h = imagesy($bild);
        $schritt = max(1, (int) floor(sqrt($b * $h / 20000)));
        $inhalt = 0;
        $bunt = 0;
        for ($y = 0; $y < $h; $y += $schritt) {
            for ($x = 0; $x < $b; $x += $schritt) {
                $f = imagecolorat($bild, $x, $y);
                $r = ($f >> 16) & 255;
                $g = ($f >> 8) & 255;
                $bl = $f & 255;
                $max = max($r, $g, $bl);
                $min = min($r, $g, $bl);
                if ($min >= 235) {
                    continue; // Papier
                }
                $inhalt++;
                if ($max - $min >= 60) {
                    $bunt++;
                }
            }
        }

        return $inhalt > 0 && $bunt / $inhalt > 0.12;
    }

    /** DomPDF braucht ein beschreibbares Schrift-Verzeichnis für die Metriken. */
    private function schriftCacheSicherstellen(): void
    {
        foreach ([config('dompdf.options.font_dir'), config('dompdf.options.font_cache')] as $verzeichnis) {
            if ($verzeichnis && ! is_dir($verzeichnis)) {
                @mkdir($verzeichnis, 0755, true);
            }
        }
    }

    // ─── intern: DOCX ─────────────────────────────────────────────────────────

    private function docxBaustein($ziel, array $b, array $l, array $schrift, AngepasstesBlatt $blatt, array &$temp, int $ebene): void
    {
        $einzug = ['indentation' => ['left' => Converter::cmToTwip($ebene * 1.0)]];
        $farbe = $l['farbe_linie'] === '#ffffff' ? '000000' : ltrim($l['farbe_linie'], '#');
        $linie = (int) round($l['linienstaerke'] * 8); // Rahmen in Achtel-Punkt

        switch ($b['typ']) {
            case 'ueberschrift':
                $ziel->addText($b['text'], array_merge($schrift, ['bold' => true, 'size' => (int) round($l['ueberschrift_pt'])]), $einzug);
                break;

            case 'anweisung':
                $ziel->addText($b['text'], array_merge($schrift, ['bold' => true]), $einzug);
                break;

            case 'text':
            case 'aufgabe':
                $absatz = $ziel->addTextRun(array_merge($einzug, ['keepNext' => $b['typ'] === 'aufgabe' && $l['aufgabe_nicht_teilen']]));
                if (($b['nummer'] ?? '') !== '') {
                    $absatz->addText($b['nummer'].'  ', array_merge($schrift, ['bold' => true]));
                }
                foreach ($b['inhalt'] ?? [] as $s) {
                    $absatz->addText(
                        ($s['typ'] ?? '') === 'luecke' ? ' '.str_repeat('_', max(6, (int) round(max($l['luecke_min'] / 4, $s['laenge'] * 1.4)))).' ' : (string) $s['text'],
                        $schrift
                    );
                }
                foreach ($b['kinder'] ?? [] as $kind) {
                    $this->docxBaustein($ziel, $kind, $l, $schrift, $blatt, $temp, $ebene + 1);
                }
                break;

            case 'ankreuzen':
                if (($b['frage'] ?? '') !== '') {
                    $ziel->addText($b['frage'], $schrift, array_merge($einzug, ['keepNext' => true]));
                }
                foreach ($b['optionen'] ?? [] as $oi => $option) {
                    $an = in_array($oi, $b['angekreuzt'] ?? [], true);
                    $ziel->addText((! empty($b['mehrfach']) ? ($an ? '☒' : '☐') : ($an ? '⊗' : '○')).'  '.$option, $schrift, $einzug);
                }
                break;

            case 'tabelle':
                $tabelle = $ziel->addTable(['borderSize' => max(4, $linie), 'borderColor' => $farbe, 'cellMargin' => 80, 'width' => 100 * 50, 'unit' => 'pct']);
                foreach ($b['zeilen'] ?? [] as $i => $zeile) {
                    $tabelle->addRow(Converter::pointToTwip($l['zeilenhoehe_pt'] * 1.2), ['cantSplit' => true]);
                    foreach ($zeile as $zelle) {
                        $tabelle->addCell()->addText($zelle, array_merge($schrift, ['bold' => $schrift['bold'] || ($i === 0 && ! empty($b['kopfzeile']))]));
                    }
                }
                break;

            case 'reihe':
                // Aufgabenreihe: eine Aufgabe je Absatz (Word bricht selbst um), Kästchen für Ein-Zeichen-Lücken
                foreach ($b['eintraege'] ?? [] as $eintrag) {
                    $text = '';
                    foreach ($eintrag as $s) {
                        $text .= ($s['typ'] ?? '') === 'luecke'
                            ? ((int) $s['laenge'] <= 1 ? ' ☐ ' : ' '.str_repeat('_', max(6, (int) round(max($l['luecke_min'] / 4, $s['laenge'] * 1.4)))).' ')
                            : (string) $s['text'];
                    }
                    $ziel->addText(self::einheitenBinden(trim(preg_replace('/ {2,}/u', ' ', $text) ?? $text)), $schrift, $einzug);
                }
                break;

            case 'kasten':
                $kasten = $ziel->addTable(['borderSize' => max(4, $linie), 'borderColor' => $farbe, 'cellMargin' => 120, 'width' => 100 * 50, 'unit' => 'pct']);
                $kasten->addRow(null, ['cantSplit' => true]);
                $zelle = $kasten->addCell();
                if (($b['titel'] ?? '') !== '') {
                    $zelle->addText($b['titel'], array_merge($schrift, ['bold' => true]));
                }
                foreach (explode("\n", AbStruktur::segmentText($b['inhalt'] ?? [])) as $zeile) {
                    $zelle->addText($zeile, $schrift);
                }
                break;

            case 'rechenfeld':
                $imRaster = ! empty($b['im_raster']) && ! empty($b['inhalt']);
                if (! empty($b['inhalt']) && ! $imRaster) {
                    $ziel->addText(AbStruktur::segmentText($b['inhalt']), $schrift, $einzug);
                }
                $rasterInhalt = $imRaster ? self::rasterZeilen($b['inhalt'], $l['raster_spalten']) : [];
                $raster = $ziel->addTable(['borderSize' => 4, 'borderColor' => $farbe, 'cellMargin' => 0]);
                $kante = Converter::pointToTwip($l['raster_pt']);
                $rasterSchrift = array_merge($schrift, ['size' => round($l['raster_pt'] * 0.7, 1)]);
                for ($r = 0; $r < max((int) $b['reihen'], count($rasterInhalt)); $r++) {
                    $raster->addRow($kante, ['exactHeight' => true, 'cantSplit' => true]);
                    for ($c = 0; $c < $l['raster_spalten']; $c++) {
                        $zelle = $rasterInhalt[$r][$c] ?? null;
                        $feld = $raster->addCell($kante, ($zelle['feld'] ?? false) ? ['borderBottomSize' => 18, 'borderBottomColor' => $farbe, 'valign' => 'center'] : ['valign' => 'center']);
                        if (($zelle['z'] ?? null) !== null) {
                            $feld->addText($zelle['z'], $rasterSchrift, ['alignment' => 'center', 'spaceAfter' => 0]);
                        }
                    }
                }
                break;

            case 'schreiblinien':
                $lineatur = ($l['lineatur'] ?? 'original') !== 'original' ? $l['lineatur'] : ($b['lineatur'] ?? 'einfach');
                if ($lineatur === 'grundschule') {
                    // Vierliniensystem: drei gleich hohe Bänder, das mittlere grau hinterlegt
                    $band = Converter::pointToTwip($l['gs_band_pt']);
                    $duenn = max(2, (int) round($linie * 0.6));
                    for ($i = 0; $i < (int) $b['anzahl']; $i++) {
                        $tabelle = $ziel->addTable(['width' => 100 * 50, 'unit' => 'pct', 'cellMargin' => 0]);
                        $tabelle->addRow($band, ['exactHeight' => true])->addCell(null, ['borderTopSize' => $duenn, 'borderTopColor' => $farbe]);
                        $tabelle->addRow($band, ['exactHeight' => true])->addCell(null, ['bgColor' => 'D4D4D4', 'borderTopSize' => $duenn, 'borderTopColor' => $farbe, 'borderBottomSize' => max(4, $linie), 'borderBottomColor' => $farbe]);
                        $tabelle->addRow($band, ['exactHeight' => true])->addCell(null, ['borderBottomSize' => $duenn, 'borderBottomColor' => $farbe]);
                        $ziel->addText('', ['size' => max(8, (int) round($l['gs_band_pt'] * 2.5))], ['spaceAfter' => 0, 'spaceBefore' => 0]);
                    }
                    break;
                }
                for ($i = 0; $i < (int) $b['anzahl']; $i++) {
                    $ziel->addText('', $schrift, array_merge($einzug, [
                        'borderBottomSize' => max(4, $linie), 'borderBottomColor' => $farbe,
                        'spaceBefore' => Converter::pointToTwip(max(0, $l['linienabstand_pt'] - $l['groesse'])),
                        'spaceAfter' => 0, 'lineHeight' => 1.0,
                    ]));
                }
                break;

            case 'zeichenflaeche':
                $tabelle = $ziel->addTable(['borderSize' => max(4, $linie), 'borderColor' => $farbe, 'width' => 100 * 50, 'unit' => 'pct']);
                $tabelle->addRow(Converter::pointToTwip((int) $b['hoehe'] * $l['linienabstand_pt']), ['exactHeight' => true])->addCell();
                $ziel->addText('', $schrift);
                break;

            case 'bild':
                $media = ! empty($b['media_id']) ? $blatt->getMedia(AngepasstesBlatt::ABBILDUNGEN)->firstWhere('id', (int) $b['media_id']) : null;
                $inhalt = $media ? $this->bildInhalt($media, $l['bild_kontrast']) : null;
                if ($inhalt) {
                    $pfad = $this->tempDatei('ab_bild_', 'png');
                    file_put_contents($pfad, $inhalt);
                    $temp[] = $pfad;
                    $breiteMm = ($l['seite_breite_mm'] - $l['rand'] - $l['rand_links']) * min(1, max(0.15, ($b['quelle']['box'][2] ?? 0.45) - ($b['quelle']['box'][0] ?? 0)) * $l['bildfaktor']);
                    try {
                        $ziel->addImage($pfad, array_merge($einzug, ['width' => Converter::cmToPoint($breiteMm / 10)]));
                    } catch (\Throwable $e) {
                        Log::info('Abbildung konnte nicht in DOCX eingefügt werden', ['blatt' => $blatt->id, 'fehler' => $e->getMessage()]);
                    }
                } else {
                    $ziel->addText('[Abbildung'.(($b['beschreibung'] ?? '') !== '' ? ': '.$b['beschreibung'] : '').']', $schrift, $einzug);
                }
                break;
        }
    }

    private function tempDatei(string $praefix, string $endung): string
    {
        $verzeichnis = storage_path('app/temp');
        if (! is_dir($verzeichnis)) {
            @mkdir($verzeichnis, 0755, true);
        }

        return $verzeichnis.'/'.uniqid($praefix, true).'.'.$endung;
    }
}
