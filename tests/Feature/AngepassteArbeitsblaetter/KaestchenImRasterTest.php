<?php

namespace Tests\Feature\AngepassteArbeitsblaetter;

use App\Services\Arbeitsblaetter\AbSatzService;
use App\Services\Arbeitsblaetter\Ki\ErkennerVorgaben;
use App\Support\AbProfil;
use App\Support\AbStruktur;
use Tests\TestCase;
use Tests\Traits\ArbeitsblaetterTestHilfen;

/**
 * Praxistest 12/2026 (1. Mathematikarbeit, halbschriftlich): Aufgabe und Hilfszeilen stehen im Original IN den
 * Kästchen, damit die Ziffern stellengerecht eingetragen werden – das ist ein rechenfeld mit im_raster, kein
 * Text mit Linien über einem leeren Gitter.
 */
class KaestchenImRasterTest extends TestCase
{
    use ArbeitsblaetterTestHilfen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arbeitsblaetterEinrichten();
    }

    private function halbschriftlich(): array
    {
        return ['typ' => 'rechenfeld', 'reihen' => 6, 'im_raster' => true, 'inhalt' => [
            ['typ' => 'text', 'text' => "542 + 49 =\n\n"],
            ['typ' => 'luecke', 'laenge' => 3], ['typ' => 'text', 'text' => ' + '], ['typ' => 'luecke', 'laenge' => 2],
            ['typ' => 'text', 'text' => ' = '], ['typ' => 'luecke', 'laenge' => 3],
            ['typ' => 'text', 'text' => "\n\n"],
            ['typ' => 'luecke', 'laenge' => 3], ['typ' => 'text', 'text' => ' + '], ['typ' => 'luecke', 'laenge' => 1],
            ['typ' => 'text', 'text' => ' = '], ['typ' => 'luecke', 'laenge' => 3],
        ]];
    }

    public function test_struktur_behaelt_im_raster_und_zeilenwechsel(): void
    {
        $s = AbStruktur::normalisieren(['bausteine' => [
            $this->halbschriftlich(),
            ['typ' => 'rechenfeld', 'reihen' => 3, 'im_raster' => false],
            ['typ' => 'text', 'inhalt' => [['typ' => 'text', 'text' => 'Name: '], ['typ' => 'luecke', 'laenge' => 20], ['typ' => 'text', 'text' => "\nDatum: "], ['typ' => 'luecke', 'laenge' => 10]]],
        ]]);
        [$raster, $frei, $kopf] = $s['bausteine'];

        $this->assertTrue($raster['im_raster']);
        $this->assertSame("542 + 49 =\n\n", $raster['inhalt'][0]['text']);
        $this->assertSame("\n\n", $raster['inhalt'][6]['text'], 'reiner Zeilenwechsel zwischen zwei Lücken bleibt erhalten');
        $this->assertArrayNotHasKey('im_raster', $frei, 'freies Gitter bleibt wie bisher');
        $this->assertSame("\nDatum: ", $kopf['inhalt'][2]['text'], 'Zeilenwechsel am Segmentanfang bleibt');
    }

    public function test_raster_zeilen_ein_zeichen_je_kaestchen_luecke_je_stelle(): void
    {
        $reihen = AbSatzService::rasterZeilen($this->halbschriftlich()['inhalt'], 20);

        $this->assertCount(5, $reihen, 'Aufgabe, Leerreihe, Hilfszeile, Leerreihe, Hilfszeile');
        $zeichen = fn (array $reihe) => implode('', array_map(fn ($c) => $c['feld'] ? '□' : ($c['z'] ?? '·'), $reihe));
        $this->assertSame('·542·+·49·=', $zeichen($reihen[0]));
        $this->assertSame([], $reihen[1]);
        $this->assertSame('·□□□·+·□□·=·□□□', $zeichen($reihen[2]));
        $this->assertSame('·□□□·+·□·=·□□□', $zeichen($reihen[4]));

        // zu schmal: erst Leerkästchen weg, dann umbrechen
        $eng = AbSatzService::rasterZeilen($this->halbschriftlich()['inhalt'], 10);
        $this->assertSame('□□□+□□=□□□', $zeichen($eng[2]));
        $this->assertCount(10, $eng[2]);
    }

    public function test_satz_legt_aufgabe_ins_gitter_statt_darueber(): void
    {
        $html = app(AbSatzService::class)->html($this->blatt([], [
            ['typ' => 'aufgabe', 'nummer' => '1', 'inhalt' => [['typ' => 'text', 'text' => 'Rechne halbschriftlich!']], 'kinder' => [$this->halbschriftlich()]],
        ]), AbProfil::normalisieren(['groesse' => 24]), 'pdf');

        $this->assertStringContainsString('<td class="">5</td><td class="">4</td><td class="">2</td>', $html);
        $this->assertSame(15, substr_count($html, '<td class="ab-raster-feld">'), 'je Stelle ein Eintragsfeld (3+2+3 und 3+1+3)');
        $this->assertStringNotContainsString('542 + 49 =</', $html, 'die Aufgabe steht nicht als Text über dem Gitter');

        $blatt = $this->blatt([], [$this->halbschriftlich()]);
        $this->assertStringStartsWith('PK', app(AbSatzService::class)->docx($blatt, AbProfil::normalisieren([])));
        $this->assertStringStartsWith('%PDF', app(AbSatzService::class)->pdf($blatt, AbProfil::normalisieren([])));
    }

    public function test_schema_prompt_und_gutachter_kennen_rechenfeld_raster(): void
    {
        foreach ([true, false] as $grenzen) {
            $rechenfeld = collect(ErkennerVorgaben::schema($grenzen)['properties']['bausteine']['items']['anyOf'])
                ->first(fn ($t) => in_array('rechenfeld', $t['properties']['typ']['enum'], true));
            // eigener Typname im selben Zweig – ein zusätzliches Feld sprengte Anthropics Grammatik-Grenze
            $this->assertContains(ErkennerVorgaben::RECHENFELD_RASTER, $rechenfeld['properties']['typ']['enum']);
            $this->assertArrayNotHasKey('im_raster', $rechenfeld['properties']);
        }
        $this->assertStringContainsString('rechenfeld_raster', ErkennerVorgaben::PROMPT);
        $this->assertStringContainsString('rechenfeld_raster', ErkennerVorgaben::GUTACHTER_PROMPT);

        $roh = ErkennerVorgaben::zuRoh(['seiten' => 1, 'bausteine' => [['id' => 'b1', 'typ' => 'rechenfeld', 'reihen' => 4, 'im_raster' => true, 'inhalt' => []]]]);
        $this->assertSame('rechenfeld_raster', $roh['bausteine'][0]['typ']);
        $this->assertArrayNotHasKey('im_raster', $roh['bausteine'][0]);

        // KI-Antwort → Struktur; Gitterzeilen werden nie zu Fließtext verbunden
        $s = ErkennerVorgaben::struktur(['seiten' => 1, 'bausteine' => [
            ['typ' => 'rechenfeld_raster', 'reihen' => 4, 'inhalt' => [['typ' => 'text', 'text' => "542 + 49 =\nweiter"]]],
            ['typ' => 'rechenfeld', 'reihen' => 3],
        ]]);
        $this->assertSame('rechenfeld', $s['bausteine'][0]['typ']);
        $this->assertTrue($s['bausteine'][0]['im_raster']);
        $this->assertSame("542 + 49 =\nweiter", $s['bausteine'][0]['inhalt'][0]['text']);
        $this->assertArrayNotHasKey('im_raster', $s['bausteine'][1]);
    }
}
