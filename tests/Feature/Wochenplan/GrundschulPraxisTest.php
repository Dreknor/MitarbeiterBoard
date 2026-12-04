<?php

namespace Tests\Feature\Wochenplan;

use App\Models\Klasse;
use App\Models\Schueler;
use App\Models\Wochenplan\WpAufgabe;
use App\Models\Wochenplan\WpBaustein;
use App\Models\Wochenplan\WpFormatvorlage;
use App\Models\Wochenplan\WpPlan;
use App\Services\Wochenplan\WochenplanService;
use App\Services\Wochenplan\WpPdfService;
use App\Services\Wochenplan\WpWordService;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use Tests\Traits\WochenplanTestHilfen;

/**
 * Wochenplan im Grundschulalltag: „Nächste Woche“ zählt KW und Länge mit, Feiertage im Wochenraster,
 * optionales Symbol je Aufgabe, Formatvorlage „Schulanfang“ mit Schulausgangsschrift.
 */
class GrundschulPraxisTest extends TestCase
{
    use WochenplanTestHilfen;

    private Klasse $klasse;

    private WochenplanService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nextcloudFake(false);
        $this->klasse = Klasse::factory()->create();
        $this->service = app(WochenplanService::class);
        $this->actingAs($this->paedagoge([$this->klasse]));
    }

    // ─── Nächste Woche ───────────────────────────────────────────────────────

    public function test_name_zaehlt_kalenderwoche_und_plannummer_mit(): void
    {
        $start = Carbon::parse('2026-11-23');

        $this->assertSame('Wochenplan KW 49', WochenplanService::nameFortschreiben('Wochenplan KW 48', $start, 1));
        $this->assertSame('Wochenplan KW 50/51', WochenplanService::nameFortschreiben('Wochenplan KW 48/49', $start, 2));
        $this->assertSame('Plan Kw.49', WochenplanService::nameFortschreiben('Plan Kw.48', $start, 1));
        $this->assertSame('4. Wochenplan Klasse 1', WochenplanService::nameFortschreiben('3. Wochenplan Klasse 1', $start, 1));
        $this->assertSame('Advent', WochenplanService::nameFortschreiben('Advent', $start, 1));
        // Jahreswechsel: 2026 hat 53 ISO-Wochen
        $this->assertSame('KW 1', WochenplanService::nameFortschreiben('KW 53', Carbon::parse('2026-12-28'), 1));
    }

    public function test_fortschreiben_schliesst_an_und_zaehlt_mit(): void
    {
        $plan = $this->klassenplan($this->klasse, [
            'name' => 'Wochenplan KW 48/49', 'gueltig_von' => '2026-11-23', 'gueltig_bis' => '2026-12-04',
        ]);
        $kind = Schueler::factory()->create(['klasse_id' => $this->klasse->id, 'vorname' => 'Ida', 'nachname' => 'Kern']);
        $this->service->kinderplanErstellen($plan, $kind);

        $this->assertSame(2, WochenplanService::wochenAnzahl($plan->gueltig_von, $plan->gueltig_bis));

        $this->post(route('wp.fortschreiben', $plan), ['mit_kinderplaenen' => 1])->assertRedirect();

        $neu = WpPlan::where('klasse_id', $this->klasse->id)->whereNull('schueler_id')->where('id', '!=', $plan->id)->firstOrFail();
        $this->assertSame('2026-12-07', $neu->gueltig_von->toDateString());
        $this->assertSame('2026-12-18', $neu->gueltig_bis->toDateString());
        $this->assertSame('Wochenplan KW 50/51', $neu->name);
        $this->assertSame('Wochenplan KW 50/51 – Ida Kern', WpPlan::where('parent_plan_id', $neu->id)->value('name'));
    }

    public function test_einwoechiger_plan_rueckt_eine_woche_weiter(): void
    {
        $plan = $this->klassenplan($this->klasse, ['name' => 'Wochenplan KW 48', 'gueltig_von' => '2026-11-23', 'gueltig_bis' => '2026-11-27']);

        $neu = $this->service->fortschreiben($plan, false, auth()->user());

        $this->assertSame('2026-11-30', $neu->gueltig_von->toDateString());
        $this->assertSame('Wochenplan KW 49', $neu->name);
        $this->getJson(route('wp.daten', $plan))->assertJsonPath('plan.wochen', 1);
    }

    // ─── Feiertage ───────────────────────────────────────────────────────────

    public function test_feiertage_im_wochenraster(): void
    {
        // Sachsen: Buß- und Bettag am Mittwoch, 18.11.2026
        $plan = $this->klassenplan($this->klasse, ['gueltig_von' => '2026-11-16', 'gueltig_bis' => '2026-11-27', 'taegliche_uebungen_aktiv' => true]);
        $this->service->uebungAnlegen($plan, 'Lesen', '📖');
        $this->service->uebungAnlegen($plan, 'Matherad', '5+5');

        $this->assertSame(['2026-11-18' => 'Buß- und Bettag'], $plan->feiertage());

        $html = $this->pdfHtml($plan->fresh());
        $this->assertMatchesRegularExpression('/<td colspan="2" class="fehlt feiertag">Buß- und Bettag<\/td>/', $html);
        $this->assertSame(1, substr_count($html, 'Buß- und Bettag'));

        // Word: der Feiertag steht auch dort im Raster
        $pfad = app(WpWordService::class)->generate($plan->fresh());
        $this->assertStringContainsString('Buß- und Bettag', $this->docxText($pfad));
    }

    public function test_feiertage_in_den_anderen_layouts(): void
    {
        foreach (['wochenplan.pdf.gross', 'wochenplan.pdf.individuell'] as $template) {
            $fv = WpFormatvorlage::factory()->create(['blade_template' => $template, 'created_by' => auth()->id()]);
            $plan = $this->klassenplan($this->klasse, [
                'gueltig_von' => '2026-11-16', 'gueltig_bis' => '2026-11-20', 'taegliche_uebungen_aktiv' => true, 'formatvorlage_id' => $fv->id,
            ]);
            $this->service->uebungAnlegen($plan, 'Lesen', null);

            $pdf = app(WpPdfService::class)->generate($plan->fresh());
            $this->assertStringStartsWith('%PDF', $pdf->output(), $template);
        }
    }

    public function test_ohne_feiertag_bleibt_das_raster_unveraendert(): void
    {
        $plan = $this->klassenplan($this->klasse, ['gueltig_von' => '2026-11-23', 'gueltig_bis' => '2026-11-27', 'taegliche_uebungen_aktiv' => true]);
        $this->service->uebungAnlegen($plan, 'Lesen', '📖');

        $this->assertSame([], $plan->feiertage());
        $this->assertStringNotContainsString('class="fehlt feiertag"', $this->pdfHtml($plan->fresh()));
    }

    // ─── Symbol je Aufgabe ───────────────────────────────────────────────────

    public function test_symbol_wird_gespeichert_geaendert_und_entfernt(): void
    {
        $plan = $this->klassenplan($this->klasse);
        $fach = $this->fachMitAufgaben($plan, []);

        $this->postJson(route('wp.aufgabe.store', [$plan, $fach]), ['aufgabe' => 'Schneide die Bilder aus', 'symbol' => '✂️'])
            ->assertOk()->assertJsonPath('plan.faecher.0.aufgaben.0.symbol', '✂️');
        $aufgabe = WpAufgabe::where('wp_plan_fach_id', $fach->id)->firstOrFail();

        $this->putJson(route('wp.aufgabe.update', [$plan, $aufgabe]), ['symbol' => '  '])
            ->assertOk()->assertJsonPath('plan.faecher.0.aufgaben.0.symbol', null);
        $this->putJson(route('wp.aufgabe.update', [$plan, $aufgabe]), ['symbol' => str_repeat('x', 41)])->assertStatus(422);

        // ohne Symbol im Request bleibt es unverändert
        $aufgabe->update(['symbol' => '📖']);
        $this->putJson(route('wp.aufgabe.update', [$plan, $aufgabe]), ['aufgabe' => 'Lies Seite 4'])
            ->assertOk()->assertJsonPath('plan.faecher.0.aufgaben.0.symbol', '📖');
    }

    public function test_symbol_im_pdf_word_abgleich_und_bibliothek(): void
    {
        $plan = $this->klassenplan($this->klasse);
        $fach = $this->fachMitAufgaben($plan, [
            ['aufgabe' => 'Erste Aufgabe', 'symbol' => '✏️'],
            ['aufgabe' => 'Zweite Aufgabe'],
        ]);

        $html = $this->pdfHtml($plan->fresh());
        // Symbol als Strichzeichnung in eigener Zelle zwischen Nummer und Text, kein rohes Emoji
        $this->assertMatchesRegularExpression('/class="nr">1\.<\/td>\s*<td class="sym">&nbsp;<img src="data:image\/svg\+xml;base64,[^"]+"[^>]*><\/td>\s*<td>\s*Erste Aufgabe/', $html);
        $this->assertMatchesRegularExpression('/class="nr">2\.<\/td>\s*<td>\s*Zweite Aufgabe/', $html);
        $this->assertStringNotContainsString('✏', $html);

        $this->assertStringContainsString('✏️ Erste Aufgabe', $this->docxText(app(WpWordService::class)->generate($plan->fresh())));

        // Kinderplan übernimmt das Symbol, Abgleich überträgt Änderungen
        $kind = Schueler::factory()->create(['klasse_id' => $this->klasse->id]);
        $kp = $this->service->kinderplanErstellen($plan, $kind);
        $this->assertSame('✏️', $kp->aufgaben()->where('aufgabe', 'Erste Aufgabe')->value('wp_aufgaben.symbol'));

        $erste = $fach->aufgaben()->where('aufgabe', 'Erste Aufgabe')->firstOrFail();
        $this->service->aufgabeAendern($erste, ['symbol' => '📖']);
        $this->assertSame(1, $this->service->abgleichVorschau($kp->fresh())['summe']['aktualisiert']);
        $this->service->abgleichen($kp->fresh());
        $this->assertSame('📖', $kp->aufgaben()->where('aufgabe', 'Erste Aufgabe')->value('wp_aufgaben.symbol'));

        // Bibliothek
        $this->postJson(route('wp.aufgabe.bibliothek', [$plan, $erste]))->assertOk();
        $this->assertSame('📖', WpBaustein::where('aufgabe', 'Erste Aufgabe')->value('symbol'));
        $this->getJson(route('wp.bibliothek.index'))->assertJsonPath('bausteine.0.symbol', '📖');
    }

    public function test_alle_symbole_der_schnellauswahl_werden_gezeichnet(): void
    {
        foreach (array_keys(WpAufgabe::SYMBOLE) as $symbol) {
            $html = WpAufgabe::symbolAlsPdfHtml($symbol);
            $this->assertStringContainsString('data:image/svg+xml;base64,', $html, $symbol);
        }
        $this->assertSame('', WpAufgabe::symbolAlsPdfHtml(null));
    }

    // ─── Formatvorlage „Schulanfang“ ─────────────────────────────────────────

    public function test_formatvorlage_schulanfang_mit_schulausgangsschrift(): void
    {
        $fv = WpFormatvorlage::schulanfangAnlegen(auth()->id());
        $this->assertSame($fv->id, WpFormatvorlage::schulanfangAnlegen(auth()->id())->id, 'nur einmal anlegen');
        $this->assertSame('Schulausgangsschrift', $fv->schriftart);
        $this->assertSame(16, $fv->config('typografie.schriftgroesse_pt'));

        $plan = $this->klassenplan($this->klasse, ['formatvorlage_id' => $fv->id]);
        $this->fachMitAufgaben($plan, [['aufgabe' => 'Male das Haus an', 'symbol' => '🎨']]);
        $pdfService = app(WpPdfService::class);

        // ohne Schriftdatei: serifenlos, PDF entsteht trotzdem
        config(['arbeitsblaetter.schriften_pfad' => sys_get_temp_dir().'/wp-ohne-schrift-'.uniqid()]);
        $this->assertNull($pdfService->schulschriftPfade());
        $this->assertSame('Helvetica, Arial, sans-serif', $pdfService->schriftCss('Schulausgangsschrift', false, false));
        $this->assertStringStartsWith('%PDF', $pdfService->generate($plan->fresh())->output());

        // mit Schriftdatei der Schule: eingebettet (hier eine beliebige TrueType-Schrift als Ersatz)
        $ordner = sys_get_temp_dir().'/wp-schriften-'.uniqid();
        File::ensureDirectoryExists($ordner);
        // DejaVu Serif kommt sonst in keinem Wochenplan vor – so lässt sich die Einbettung nachweisen
        File::copy(base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif.ttf'), $ordner.'/schulausgangsschrift.ttf');
        config(['arbeitsblaetter.schriften_pfad' => $ordner]);

        try {
            $this->assertSame($ordner.'/schulausgangsschrift.ttf', $pdfService->schulschriftPfade()['normal']);
            $this->assertSame("'WpSchulschrift', Helvetica, sans-serif", $pdfService->schriftCss('Schulausgangsschrift', false, true));

            $html = view('wochenplan.pdf.standard', [
                'plan' => $plan->fresh(), 'formatvorlage' => $fv, 'config' => $fv->layout_config,
                'schriftCss' => "'WpSchulschrift', Helvetica, sans-serif", 'schulschrift' => $pdfService->schulschriftPfade(),
            ])->render();
            $this->assertStringContainsString("font-family: 'WpSchulschrift'", $html);
            $this->assertStringContainsString('font-size: 16pt', $html);

            $pdf = $pdfService->generate($plan->fresh())->output();
            $this->assertStringStartsWith('%PDF', $pdf);
            // wirklich eingebettet (chroot muss den Schriftordner erlauben)
            $this->assertStringContainsString('DejaVuSerif', $pdf);
        } finally {
            File::deleteDirectory($ordner);
        }

        // Word nennt die installierte Schrift
        $this->assertSame('Schulausgangsschrift', WpWordService::wordSchrift('Schulausgangsschrift'));
        $this->assertSame('Comic Sans MS', WpWordService::wordSchrift("'Comic Sans MS', cursive"));
        $this->assertSame('Arial', WpWordService::wordSchrift(null));
    }

    // ─── Hilfen ──────────────────────────────────────────────────────────────

    private function pdfHtml(WpPlan $plan): string
    {
        $plan->load(['planFaecher.aufgaben', 'planFaecher.fach', 'taeglicheUebungen', 'klasse', 'formatvorlage']);
        $fv = $plan->getEffectiveFormatvorlage();

        return view('wochenplan.pdf.standard', [
            'plan' => $plan, 'formatvorlage' => $fv, 'config' => $fv->layout_config ?? [], 'schriftCss' => 'Helvetica', 'comicSans' => null,
        ])->render();
    }

    private function docxText(string $pfad): string
    {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($pfad) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
