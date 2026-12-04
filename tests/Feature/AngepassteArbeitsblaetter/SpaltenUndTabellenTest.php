<?php

namespace Tests\Feature\AngepassteArbeitsblaetter;

use App\Services\Arbeitsblaetter\AbSatzService;
use App\Services\Arbeitsblaetter\Ki\AbErkenner;
use App\Services\Arbeitsblaetter\Ki\AbErkennung;
use App\Services\Arbeitsblaetter\Ki\AbErkennungFehler;
use App\Services\Arbeitsblaetter\Ki\ErkennerVorgaben;
use App\Services\Arbeitsblaetter\Ki\SeitenweiseErkenner;
use App\Support\AbProfil;
use App\Support\AbStruktur;
use Tests\TestCase;
use Tests\Traits\ArbeitsblaetterTestHilfen;

/**
 * Spaltenerkennung und Tabellensatz aus dem Praxistest 12/2026 (Mathe Klasse 4, Gewichte):
 * Aufgabenreihen statt Tabellen, gedrehte breite Tabellen, zweizeilige Köpfe (Stellenwerttafel),
 * Einheiten-Zellen, Zahl + Einheit untrennbar, Fotos seitenweise erkennen.
 */
class SpaltenUndTabellenTest extends TestCase
{
    use ArbeitsblaetterTestHilfen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arbeitsblaetterEinrichten();
    }

    private function html(array $bausteine, array $profil = ['groesse' => 24]): string
    {
        return app(AbSatzService::class)->html($this->blatt([], $bausteine), AbProfil::normalisieren($profil), 'pdf');
    }

    public function test_aufgabenreihe_wird_normalisiert(): void
    {
        $s = AbStruktur::normalisieren(['bausteine' => [
            ['typ' => 'reihe', 'spalten' => 3, 'eintraege' => ['5 t _ 5100 kg', '1234 g = ______ kg', '']],
            ['typ' => 'reihe', 'zeilen' => [['4,04 kg', '', '4000 g']]],
            ['typ' => 'reihe', 'spalten' => 99, 'eintraege' => array_fill(0, 80, '1 + 1 = ___')],
        ]]);

        [$a, $b, $c] = $s['bausteine'];
        $this->assertSame(3, $a['spalten']);
        $this->assertCount(2, $a['eintraege'], 'leere Einträge entfallen');
        $this->assertSame(['typ' => 'luecke', 'laenge' => 1], $a['eintraege'][0][1], 'ein „_“ = Kästchen für ein Zeichen');
        $this->assertSame(6, $a['eintraege'][1][1]['laenge']);
        $this->assertSame('luecke', $b['eintraege'][0][1]['typ'], 'Tabellenzeile → Eintrag, leere Zelle → Lücke');
        $this->assertSame(6, $c['spalten']);
        $this->assertCount(AbStruktur::MAX_EINTRAEGE, $c['eintraege']);
        $this->assertStringContainsString("5 t ___ 5100 kg\n1234 g = ______ kg", AbStruktur::klartext($s));
    }

    public function test_schema_und_prompt_kennen_die_aufgabenreihe(): void
    {
        foreach ([true, false] as $grenzen) {
            $typen = collect(ErkennerVorgaben::schema($grenzen)['properties']['bausteine']['items']['anyOf'])
                ->flatMap(fn ($t) => $t['properties']['typ']['enum']);
            $this->assertContains('reihe', $typen);
        }
        $this->assertStringContainsString('reihe: Aufgabenreihe', ErkennerVorgaben::PROMPT);
        $this->assertStringContainsString('Spalten erkennen', ErkennerVorgaben::PROMPT);
    }

    public function test_einspaltige_gefuellte_tabelle_wird_wortspeicher(): void
    {
        $s = ErkennerVorgaben::struktur(['bausteine' => [
            ['typ' => 'tabelle', 'zeilen' => [['3,512 kg'], ['3 kg 512 g'], ['0,1 t'], ['250 g']]],
        ]]);

        $this->assertSame('kasten', $s['bausteine'][0]['typ']);
        $this->assertSame("3,512 kg\n3 kg 512 g\n0,1 t\n250 g", AbStruktur::segmentText($s['bausteine'][0]['inhalt']));
    }

    public function test_aufgabenreihe_im_satz_mit_kaestchen_und_spalten_nach_platz(): void
    {
        $reihe = ['typ' => 'reihe', 'spalten' => 3, 'eintraege' => array_fill(0, 6, [['typ' => 'text', 'text' => '5 t '], ['typ' => 'luecke', 'laenge' => 1], ['typ' => 'text', 'text' => ' 5100 kg']])];

        $gross = $this->html([$reihe], ['groesse' => 44]);
        $this->assertStringContainsString('class="ab-baustein ab-reihe-liste', $gross, 'Großdruck: eine Aufgabe je Zeile, als Absätze');
        $this->assertSame(6, substr_count($gross, '<p class="ab-reihe-eintrag">'));
        $this->assertStringContainsString('class="ab-feld"', $gross);

        $klein = $this->html([$reihe], ['groesse' => 12]);
        $this->assertStringContainsString('class="ab-baustein ab-reihe"', $klein);
        $this->assertStringContainsString('style="width: 33.33%"', $klein, 'kleine Schrift: höchstens so viele Spalten wie im Original');
    }

    public function test_breite_flache_tabelle_wird_gedreht_kopfspalte_wird_kopfzeile(): void
    {
        $html = $this->html([['typ' => 'tabelle', 'zeilen' => [
            ['kg', '2270 kg', '', '', '', '', '456 kg'],
            ['t kg', '', '3 t 50 kg', '', '', '5 t 250 g', ''],
            ['t', '', '', '0,52 t', '0,001 t', '', ''],
        ]]]);

        $this->assertSame(7, substr_count($html, '<tr>') - substr_count($html, '<table class="ab-block">'), 'Kopfzeile + 6 Zeilen statt 3 Zeilen mit 7 Spalten');
        $this->assertStringContainsString('<thead><tr><th>kg</th><th>t kg</th><th>t</th></tr></thead>', $html);
    }

    public function test_stellenwerttafel_mit_zweizeiligem_kopf_bleibt_raster(): void
    {
        $kopf1 = ['Start', 'Tonnen', 'Tonnen', 'Tonnen', 'Kilogramm', 'Kilogramm', 'Kilogramm', 'Gramm', 'Gramm', 'Gramm'];
        $kopf2 = ['', 'H', 'Z', 'E', 'H', 'Z', 'E', 'H', 'Z', 'E'];
        $zeilen = [$kopf1, $kopf2, ['4 t 250 kg', '', '', '4', '2', '5', '0', '', '', '']];
        foreach (['45 kg 30 g', '7 kg 560 g', '32100 kg', '1 t', '10 t 50 kg', '3758 kg', '55 kg 4 g'] as $start) {
            $zeilen[] = array_merge([$start], array_fill(0, 9, ''));
        }

        $html = $this->html([['typ' => 'tabelle', 'kopfzeile' => true, 'zeilen' => $zeilen]], ['groesse' => 24, 'fett' => true]);

        $this->assertMatchesRegularExpression('/<th class="ab-gruppe ab-gruppenstart" colspan="3">Tonnen<\/th>/', $html);
        $this->assertMatchesRegularExpression('/<th class="ab-gruppe ab-gruppenstart" colspan="3">Kilogramm<\/th>/', $html, 'kräftige Linie zwischen den Stellenwert-Gruppen');
        $this->assertStringContainsString('<th rowspan="2"', $html, 'Einzelspalte „Start“ über beide Kopfzeilen');
        $this->assertSame(9, substr_count($html, 'class="ab-unterkopf '));
        $this->assertStringContainsString('class="ab-antwort ab-ziffer"', $html);
        $this->assertStringNotContainsString('ab-stapel-liste"', $html, 'Zahlentabellen werden nie in Blöcke zerlegt');
        $this->assertStringNotContainsString('class="ab-kaestchen"', $html, 'H/Z/E-Spalten sind keine Ankreuzspalten');
    }

    public function test_einheit_in_leerer_zelle_ist_antwortfeld_und_bleibt_bei_der_zahl(): void
    {
        $html = $this->html([['typ' => 'tabelle', 'kopfzeile' => true, 'zeilen' => [['immer 1 kg', ''], ['115 g', 'g'], ['½ kg', 'g']]]]);

        $this->assertStringContainsString('class="ab-antwort ab-einheit"', $html);
        $this->assertSame("115\u{00A0}g und 3\u{00A0}t", AbSatzService::einheitenBinden('115 g und 3 t'));
        $this->assertSame('5 times', AbSatzService::einheitenBinden('5 times'));
        $this->assertStringContainsString("<span class=\"ab-null\">45\u{00A0}kg\u{00A0}30\u{00A0}g</span>", AbSatzService::textHtml('45 kg 30 g', AbProfil::layout(AbProfil::normalisieren([]))),
            'zusammengesetzte Größe als Ganzes in der Null-Spanne (DomPDF bricht an Span-Grenzen um)');
        $this->assertStringContainsString('<span class="ab-bruch">', AbSatzService::textHtml('½ kg', AbProfil::layout(AbProfil::normalisieren([]))), 'Bruchzeichen werden echte Brüche');
        $this->assertStringContainsString('<span class="ab-bruch">', AbSatzService::textHtml('3/4 t', AbProfil::layout(AbProfil::normalisieren([]))), 'Bruch mit Einheit');
    }

    public function test_stellenwerttafel_wird_geteilt_statt_geschrumpft_und_rechengitter_mit_zeichen(): void
    {
        $kopf1 = ['Start', 'Tonnen', 'Tonnen', 'Tonnen', 'Kilogramm', 'Kilogramm', 'Kilogramm', 'Gramm', 'Gramm', 'Gramm', 'umwandeln in'];
        $kopf2 = ['', 'H', 'Z', 'E', 'H', 'Z', 'E', 'H', 'Z', 'E', ''];
        $html = $this->html([
            ['typ' => 'tabelle', 'kopfzeile' => true, 'zeilen' => [$kopf1, $kopf2, ['4 t 250 kg', '', '', '4', '2', '5', '0', '', '', '', 'kg'], ['20,564 kg', '', '', '', '', '', '', '', '', '', 't kg']]],
            ['typ' => 'aufgabe', 'nummer' => '3', 'inhalt' => [['typ' => 'text', 'text' => 'Addiere schriftlich.']], 'kinder' => [
                ['typ' => 'text', 'inhalt' => [['typ' => 'text', 'text' => "3,512 kg\n754 g\n4 kg 20 g"]]],
                ['typ' => 'rechenfeld', 'reihen' => 5, 'inhalt' => [['typ' => 'text', 'text' => '+ g g g g']]],
            ]],
        ]);

        $this->assertMatchesRegularExpression('/<th[^>]*>Start<\/th>\s*<th[^>]*>umwandeln in<\/th>/', $html, 'Antwortspalte als eigene Tabelle');
        $this->assertDoesNotMatchRegularExpression('/font-size: (1[0-6](\.\d)?)pt/', $html, 'Stellentafel bleibt nah an der Profilschrift');
        $this->assertStringNotContainsString('+ g g g g', $html, 'Zeichen der Vorgabe stehen im Gitter, nicht als Text');
        $this->assertStringContainsString('class="ab-ergebnisstrich">+</td>', $html);
        $this->assertSame(4, substr_count($html, '>g</td>'), 'Einheit in der Einerspalte: drei Summanden + Ergebnis');
    }

    public function test_beispiele_einer_reihe_stehen_vorn(): void
    {
        $html = $this->html([['typ' => 'reihe', 'spalten' => 3, 'eintraege' => ['1346 g = ___ kg', '1234 g = 1,234 kg', '1567 g = ___ kg']]]);

        $this->assertLessThan(strpos($html, '1346'), strpos($html, '1234'));
    }

    public function test_kurze_ankreuzoptionen_stehen_in_einer_zeile(): void
    {
        $html = $this->html([['typ' => 'ankreuzen', 'frage' => 'Elefant', 'optionen' => ['kg', 't']]]);

        $this->assertStringContainsString('ab-option-zeile', $html);
        $this->assertStringContainsString('<td class="ab-option-frage">Elefant</td>', $html);
    }

    public function test_docx_mit_aufgabenreihe(): void
    {
        $blatt = $this->blatt([], [['typ' => 'reihe', 'spalten' => 2, 'eintraege' => ['5 t _ 5100 kg', '1234 g = ____ kg']]]);

        $this->assertStringStartsWith('PK', app(AbSatzService::class)->docx($blatt, AbProfil::normalisieren([])));
        $this->assertStringStartsWith('%PDF', app(AbSatzService::class)->pdf($blatt, AbProfil::normalisieren([])));
    }

    public function test_fotos_werden_einzeln_erkannt_und_zu_lange_pdfs_geteilt(): void
    {
        $innen = new class implements AbErkenner
        {
            public array $aufrufe = [];

            public function konfiguriert(): bool { return true; }

            public function anbieter(): string { return 'fake'; }

            public function modell(): string { return 'fake'; }

            public function erkennen(array $seiten, ?string $textHinweis = null): AbErkennung
            {
                $this->aufrufe[] = count($seiten);

                return new AbErkennung(['seiten' => count($seiten), 'bausteine' => [['id' => 'x', 'typ' => 'ueberschrift', 'text' => 'Seite']]], count($seiten), 0.1, 'fake', 'fake');
            }
        };
        $foto = ['inhalt' => 'x', 'mime' => 'image/jpeg'];
        $e = (new SeitenweiseErkenner($innen))->erkennen([$foto, $foto, $foto]);

        $this->assertSame([1, 1, 1], $innen->aufrufe);
        $this->assertCount(3, $e->struktur['bausteine']);

        // ein PDF-Abschnitt aus mehreren Seiten bricht an der Längengrenze ab → Seite für Seite
        $pdf = new \setasign\Fpdi\Fpdi();
        $pdf->AddPage();
        $pdf->AddPage();
        $ganz = $pdf->Output('S');
        $zuLang = new class($ganz) implements AbErkenner
        {
            public array $aufrufe = [];

            public function __construct(private string $ganz) {}

            public function konfiguriert(): bool { return true; }

            public function anbieter(): string { return 'fake'; }

            public function modell(): string { return 'fake'; }

            public function erkennen(array $seiten, ?string $textHinweis = null): AbErkennung
            {
                $ganzesPdf = $seiten[0]['inhalt'] === $this->ganz;
                $this->aufrufe[] = $ganzesPdf ? 'ganz' : 'seite';
                if ($ganzesPdf) {
                    throw new AbErkennungFehler(AbErkennungFehler::ZU_LANG);
                }

                return new AbErkennung(['seiten' => 1, 'bausteine' => []], 1, 0.1, 'fake', 'fake');
            }
        };
        $e = (new SeitenweiseErkenner($zuLang))->erkennen([['inhalt' => $ganz, 'mime' => 'application/pdf']]);
        $this->assertSame(2, $e->seiten);
        $this->assertSame(['ganz', 'seite', 'seite'], $zuLang->aufrufe);
    }
}
