<?php

namespace Tests\Feature\AngepassteArbeitsblaetter;

use App\Models\Arbeitsblaetter\AbGutachtenLog;
use App\Models\Arbeitsblaetter\AbKiVerbrauch;
use App\Models\Arbeitsblaetter\AngepasstesBlatt;
use App\Services\Arbeitsblaetter\AbSatzService;
use App\Services\Arbeitsblaetter\Ki\AbErkennungFehler;
use App\Services\Arbeitsblaetter\Ki\AnthropicErkenner;
use App\Services\Arbeitsblaetter\Ki\ErkennerVorgaben;
use App\Support\AbProfil;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Tests\Traits\ArbeitsblaetterTestHilfen;

/**
 * KI-Gutachter nach der Erkennung (Einstellung „ab_ki_gutachten“) und zusätzlicher Heftrand im Sehprofil.
 */
class GutachtenTest extends TestCase
{
    use ArbeitsblaetterTestHilfen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arbeitsblaetterEinrichten();
    }

    private function hochladen(): AngepasstesBlatt
    {
        $this->actingAs($this->lehrkraft());
        $this->post(route('arbeitsblaetter.store'), [
            'art' => 'kamera',
            'titel' => 'Gewichte',
            'dateien' => [UploadedFile::fake()->createWithContent('seite-1.jpg', $this->bildInhalt())],
        ]);

        return AngepasstesBlatt::firstOrFail();
    }

    public function test_korrektur_des_gutachters_wird_uebernommen_und_befunde_gemeldet(): void
    {
        $this->erkenner->struktur = ['seiten' => 1, 'bausteine' => [
            ['typ' => 'ueberschrift', 'text' => 'Gewichte'],
            ['typ' => 'aufgabe', 'nummer' => '1', 'inhalt' => [['typ' => 'text', 'text' => 'Wird das Gewicht in kg oder t gemessen?']]],
            ['typ' => 'ankreuzen', 'frage' => 'Bus', 'optionen' => ['kg', 't'], 'teil_von_aufgabe' => true],
        ]];
        $this->erkenner->gutachten = [
            'befunde' => [
                ['schwere' => 'kritisch', 'kategorie' => 'abschreibfehler', 'text' => 'Das Bild zeigt einen Zug, keinen Bus – korrigiert.'],
                ['schwere' => 'klein', 'text' => 'Die Überschrift stimmt.'],
            ],
            'geaendert' => true,
            'seiten' => 1,
            'bausteine' => [
                ['typ' => 'ueberschrift', 'text' => 'Gewichte', 'teil_von_aufgabe' => false],
                ['typ' => 'aufgabe', 'nummer' => '1', 'inhalt' => [['typ' => 'text', 'text' => 'Wird das Gewicht in kg oder t gemessen?']], 'teil_von_aufgabe' => false],
                ['typ' => 'ankreuzen', 'frage' => 'Zug', 'optionen' => ['kg', 't'], 'teil_von_aufgabe' => true],
            ],
        ];

        $blatt = $this->hochladen();

        $this->assertCount(1, $this->erkenner->gutachtenAufrufe);
        $this->assertSame('Zug', $blatt->strukturGueltig()['bausteine'][1]['kinder'][0]['frage']);
        $hinweise = $blatt->ki_hinweise;
        $this->assertStringContainsString('geprüft und korrigiert', $hinweise[0]);
        $this->assertStringContainsString('Gutachten (kritisch): Das Bild zeigt einen Zug', $hinweise[1]);
        $this->assertNotContains('Gutachten (klein): Die Überschrift stimmt.', $hinweise, 'Bestätigungen sind keine Befunde');
        $this->assertEquals(4.5, (float) AbKiVerbrauch::sum('kosten_cent'), 'Erkennung 3 ct + Gutachten 1,5 ct');
    }

    public function test_korrektur_die_inhalt_verliert_wird_verworfen(): void
    {
        $this->erkenner->gutachten = [
            'befunde' => [['schwere' => 'wichtig', 'text' => 'Aufgabe 1 war doppelt – entfernt.']],
            'geaendert' => true,
            'bausteine' => [['typ' => 'ueberschrift', 'text' => 'Brüche']],
        ];

        $blatt = $this->hochladen();

        $this->assertSame('aufgabe', $blatt->strukturGueltig()['bausteine'][2]['typ'], 'Erkennung bleibt');
        $this->assertStringContainsString('nicht übernommen', $blatt->ki_hinweise[0]);
    }

    public function test_abgeschaltet_oder_fehlgeschlagen(): void
    {
        $this->abEinstellung('ab_ki_gutachten', '0');
        $this->hochladen();
        $this->assertCount(0, $this->erkenner->gutachtenAufrufe);

        $this->abEinstellung('ab_ki_gutachten', '1');
        cache()->flush();
        AngepasstesBlatt::query()->forceDelete();
        $this->erkenner->gutachtenFehler = new AbErkennungFehler('Die KI ist überlastet (HTTP 529).', true, 529);
        $blatt = $this->hochladen();

        $this->assertSame(AngepasstesBlatt::ZU_PRUEFEN, $blatt->status, 'Gutachten-Fehler hält die Erkennung nicht auf');
        $this->assertStringContainsString('konnte das Ergebnis nicht prüfen', implode(' ', $blatt->ki_hinweise));
    }

    public function test_einstellung_ist_schaltbar(): void
    {
        $this->actingAs($this->lehrkraft(['create adapted worksheets', 'edit settings']));
        $this->get(route('arbeitsblaetter.einstellungen'))->assertOk()->assertSee('KI-Gutachter prüft jede Erkennung');
    }

    public function test_anthropic_gutachten_sendet_struktur_und_bilder_mit_staerkerem_modell(): void
    {
        config(['arbeitsblaetter.ki.schluessel' => 'test', 'arbeitsblaetter.ki.modell' => 'claude-haiku-5-5', 'arbeitsblaetter.ki.nachfrage_modell' => 'claude-sonnet-5-5']);
        Http::fake(['*' => Http::response([
            'model' => 'claude-sonnet-5-5',
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 10000, 'output_tokens' => 2000],
            'content' => [['type' => 'text', 'text' => json_encode(['befunde' => [], 'geaendert' => false, 'seiten' => 1, 'bausteine' => []])]],
        ])]);
        $struktur = ErkennerVorgaben::struktur(['bausteine' => [['typ' => 'reihe', 'eintraege' => ['5 t _ 5100 kg']]]]);

        $g = app(AnthropicErkenner::class)->gutachten([['inhalt' => 'x', 'mime' => 'image/jpeg']], $struktur);

        $this->assertNull($g->struktur);
        $this->assertSame([], $g->hinweise());
        $this->assertEquals(4.0, $g->kostenCent, 'Sonnet-Preise: 10k × 2 €/M + 2k × 10 €/M');
        Http::assertSent(function ($r) {
            $text = collect($r['messages'][0]['content'])->where('type', 'text')->pluck('text')->implode("\n");

            return $r['model'] === 'claude-sonnet-5-5' && str_contains($r['system'], 'unabhängige Gutachterin')
                && str_contains($text, '"typ":"reihe"') && collect($r['messages'][0]['content'])->contains('type', 'image');
        });
    }

    public function test_gutachter_log_fuer_die_weiterentwicklung(): void
    {
        $this->erkenner->gutachten = [
            'befunde' => [
                ['schwere' => 'kritisch', 'kategorie' => 'fehlt', 'text' => 'Spalte „umwandeln in“ fehlte – ergänzt.'],
                ['schwere' => 'wichtig', 'kategorie' => 'gibtsnicht', 'text' => 'Kasten stand vor der Aufgabe – verschoben.'],
            ],
            'geaendert' => true,
            'bausteine' => [
                ['typ' => 'ueberschrift', 'text' => 'Brüche'],
                ['typ' => 'anweisung', 'text' => 'Ergänze die fehlenden Zahlen.'],
                ['typ' => 'aufgabe', 'nummer' => '1', 'inhalt' => [['typ' => 'text', 'text' => '3/4 = '], ['typ' => 'luecke', 'laenge' => 4], ['typ' => 'text', 'text' => '/8']]],
                ['typ' => 'tabelle', 'zeilen' => [['Start', 'umwandeln in'], ['4 t 250 kg', 'kg']], 'kopfzeile' => true],
            ],
        ];
        $blatt = $this->hochladen();

        $log = AbGutachtenLog::sole();
        $this->assertSame($blatt->id, $log->blatt_id);
        $this->assertSame(AbGutachtenLog::KORRIGIERT, $log->ergebnis);
        $this->assertSame(1, (int) $log->befunde_kritisch);
        $this->assertSame(['fehlt', 'sonstiges'], array_column($log->befunde, 'kategorie'), 'unbekannte Kategorie → sonstiges');
        $this->assertSame('fake-1', $log->erkennung_modell);
        $this->assertSame('fake-gutachter', $log->gutachter_modell);
        $this->assertSame(ErkennerVorgaben::promptVersion(ErkennerVorgaben::PROMPT), $log->erkennung_prompt);
        $this->assertNotEmpty($log->struktur_vorher['bausteine']);
        $this->assertSame('tabelle', $log->struktur_nachher['bausteine'][3]['typ']);
        $this->assertEquals(1.5, $log->kosten_cent);

        // Fehlschlag wird ebenfalls festgehalten
        AngepasstesBlatt::query()->forceDelete();
        $this->erkenner->gutachtenFehler = new AbErkennungFehler('Die KI ist überlastet (HTTP 529).', true, 529);
        $this->hochladen();
        $fehler = AbGutachtenLog::latest('id')->first();
        $this->assertSame(AbGutachtenLog::FEHLER, $fehler->ergebnis);
        $this->assertStringContainsString('HTTP 529', $fehler->fehler);

        // Auswertung + Export
        $pfad = storage_path('app/temp/gutachten-test.jsonl');
        @mkdir(dirname($pfad), 0755, true);
        $this->artisan('arbeitsblaetter:gutachten-auswerten', ['--export' => $pfad])
            ->expectsOutputToContain('2 Begutachtungen')
            ->expectsOutputToContain('Inhalt fehlt')
            ->assertSuccessful();
        $zeilen = array_map('json_decode', file($pfad, FILE_IGNORE_NEW_LINES));
        $this->assertCount(2, $zeilen);
        $this->assertSame('korrigiert', $zeilen[0]->ergebnis);
        $this->assertObjectHasProperty('struktur_vorher', $zeilen[0]);
        @unlink($pfad);

        // Übersicht in den Einstellungen und Aufbewahrung
        $this->actingAs($this->lehrkraft(['create adapted worksheets', 'edit settings']));
        $this->get(route('arbeitsblaetter.einstellungen'))->assertOk()->assertSee('KI-Gutachter (30 Tage)')->assertSee('2 Blätter begutachtet, 1 korrigiert', false);
        // Export auch in der Weboberfläche: gestreamt als JSONL, wahlweise ohne Strukturen, nur mit „edit settings“
        $antwort = $this->get(route('arbeitsblaetter.einstellungen.gutachten-export', ['tage' => 90]));
        $antwort->assertOk()->assertDownload();
        $web = array_map('json_decode', array_filter(explode("\n", $antwort->streamedContent())));
        $this->assertCount(2, $web);
        $this->assertObjectHasProperty('struktur_vorher', $web[0]);
        $ohne = array_map('json_decode', array_filter(explode("\n", $this->get(route('arbeitsblaetter.einstellungen.gutachten-export', ['ohne_struktur' => 1]))->streamedContent())));
        $this->assertObjectNotHasProperty('struktur_vorher', $ohne[0]);
        $this->assertSame('fehlt', $ohne[0]->befunde[0]->kategorie);
        $this->actingAs($this->lehrkraft());
        $this->get(route('arbeitsblaetter.einstellungen.gutachten-export'))->assertForbidden();

        AbGutachtenLog::query()->update(['created_at' => now()->subDays(400)]);
        $this->assertSame(2, AbGutachtenLog::bereinigen());
    }

    public function test_heftrand_vergroessert_den_linken_rand(): void
    {
        $ohne = AbProfil::layout(AbProfil::normalisieren([]));
        $mit = AbProfil::layout(AbProfil::normalisieren(['heftrand' => 20]));

        $this->assertSame(35, $mit['rand_links']);
        $this->assertEqualsWithDelta($ohne['nutzbreite_pt'] - 20 * 72 / 25.4, $mit['nutzbreite_pt'], 0.2);
        $this->assertSame(AbProfil::hash(['groesse' => 20]), AbProfil::hash(['groesse' => 20, 'heftrand' => 0]), 'Heftrand 0 lässt bestehende Fassungen gültig');
        $this->assertNotSame(AbProfil::hash([]), AbProfil::hash(['heftrand' => 20]));
        $this->assertSame(5, AbProfil::normalisieren(['rand' => 2])['rand'], 'schmaler Rand bis 5 mm');

        $html = app(AbSatzService::class)->html($this->blatt(), AbProfil::normalisieren(['heftrand' => 20]), 'pdf');
        $this->assertStringContainsString('margin: 15mm 15mm 15mm 35mm', $html);
        $this->assertStringStartsWith('PK', app(AbSatzService::class)->docx($this->blatt(), AbProfil::normalisieren(['heftrand' => 20])));
    }
}
