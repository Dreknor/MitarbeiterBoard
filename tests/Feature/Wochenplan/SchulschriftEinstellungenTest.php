<?php

namespace Tests\Feature\Wochenplan;

use App\Services\Wochenplan\WpPdfService;
use App\Services\Wochenplan\WpSchulschriftService;
use App\Services\Wochenplan\WpWordService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Schulausgangsschrift auf der Einstellungsseite installieren: freie „Playwrite DE SAS“ laden
 * (Prüfsumme), eigene Datei hochladen, Probe-PDF, entfernen, Konsole.
 */
class SchulschriftEinstellungenTest extends TestCase
{
    private string $ordner;

    private string $schrift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ordner = sys_get_temp_dir().'/wp-sas-'.uniqid();
        config(['arbeitsblaetter.schriften_pfad' => $this->ordner]);
        // irgendeine TrueType-Schrift als Ersatz für die echte Datei
        $this->schrift = (string) file_get_contents(base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf'));
        config([
            'wochenplan.schulschrift.download.url' => 'https://fonts.example.test/PlaywriteDESAS.ttf',
            'wochenplan.schulschrift.download.sha256' => hash('sha256', $this->schrift),
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ordner);
        parent::tearDown();
    }

    public function test_seite_zeigt_stand_und_braucht_recht(): void
    {
        $this->actingAsWithPermission('view wochenplan');
        $this->get(route('wp.einstellungen'))->assertForbidden();
        $this->post(route('wp.einstellungen.schulschrift.laden'))->assertForbidden();

        $this->actingAsWithPermission('edit settings');
        $this->get(route('wp.einstellungen'))->assertOk()
            ->assertSee('Schulausgangsschrift')->assertSee('nicht installiert')->assertSee('Playwrite DE SAS');
    }

    public function test_freie_schrift_laden_pruefen_und_entfernen(): void
    {
        Http::fake(['fonts.example.test/*' => Http::response($this->schrift)]);
        $this->actingAsWithPermission('edit settings');

        $this->post(route('wp.einstellungen.schulschrift.laden'))
            ->assertRedirect(route('wp.einstellungen'))->assertSessionHas('type', 'success');

        $service = app(WpSchulschriftService::class);
        $this->assertTrue($service->vorhanden());
        $this->assertSame('playwrite', $service->stand()['quelle']);
        $this->assertSame('Playwrite DE SAS', $service->wordName());
        $this->assertSame('Playwrite DE SAS', WpWordService::wordSchrift('Schulausgangsschrift'));
        $this->assertNotNull(app(WpPdfService::class)->schulschriftPfade());

        $this->get(route('wp.einstellungen'))->assertSee('installiert')->assertSee('Schriftprobe');
        $probe = $this->get(route('wp.einstellungen.schulschrift.probe'))->assertOk();
        $this->assertStringStartsWith('%PDF', $probe->getContent());

        $this->delete(route('wp.einstellungen.schulschrift.entfernen'))->assertRedirect();
        $this->assertFalse($service->vorhanden());
        $this->assertNull(app(WpPdfService::class)->schulschriftPfade());
        $this->get(route('wp.einstellungen.schulschrift.probe'))->assertNotFound();
    }

    public function test_falsche_pruefsumme_wird_abgelehnt(): void
    {
        Http::fake(['fonts.example.test/*' => Http::response($this->schrift.'manipuliert')]);
        $this->actingAsWithPermission('edit settings');

        $this->post(route('wp.einstellungen.schulschrift.laden'))->assertSessionHas('type', 'danger');
        $this->assertFalse(app(WpSchulschriftService::class)->vorhanden());
    }

    public function test_eigene_schrift_hochladen(): void
    {
        $this->actingAsWithPermission('edit settings');
        $datei = UploadedFile::fake()->createWithContent('sas.ttf', $this->schrift);

        // Lizenz muss bestätigt werden, nur TrueType
        $this->post(route('wp.einstellungen.schulschrift.hochladen'), ['schrift' => $datei])->assertSessionHasErrors('lizenz');
        $this->post(route('wp.einstellungen.schulschrift.hochladen'), [
            'schrift' => UploadedFile::fake()->createWithContent('sas.ttf', str_repeat('x', 2000)), 'lizenz' => 1,
        ])->assertSessionHasErrors('schrift');
        $this->post(route('wp.einstellungen.schulschrift.hochladen'), [
            'schrift' => UploadedFile::fake()->createWithContent('sas.otf', $this->schrift), 'lizenz' => 1,
        ])->assertSessionHasErrors('schrift');

        $this->post(route('wp.einstellungen.schulschrift.hochladen'), [
            'schrift' => $datei,
            'schrift_fett' => UploadedFile::fake()->createWithContent('sas-fett.ttf', $this->schrift),
            'lizenz' => 1,
        ])->assertRedirect(route('wp.einstellungen'))->assertSessionHas('type', 'success');

        $stand = app(WpSchulschriftService::class)->stand();
        $this->assertTrue($stand['vorhanden']);
        $this->assertTrue($stand['fett']);
        $this->assertSame('eigene', $stand['quelle']);
        // Name aus der Schriftdatei (für Word)
        $this->assertSame('DejaVu Sans', $stand['name']);
        $this->assertSame('DejaVu Sans', WpWordService::wordSchrift('Schulausgangsschrift'));

        // ohne fetten Schnitt ersetzt: alter fetter Schnitt verschwindet
        $this->post(route('wp.einstellungen.schulschrift.hochladen'), ['schrift' => $datei, 'lizenz' => 1]);
        $this->assertFalse(app(WpSchulschriftService::class)->stand()['fett']);
    }

    public function test_konsole(): void
    {
        Http::fake(['fonts.example.test/*' => Http::response($this->schrift)]);

        $this->artisan('wochenplan:schulschrift')->expectsOutputToContain('Keine Schulausgangsschrift')->assertSuccessful();
        $this->artisan('wochenplan:schulschrift', ['--laden' => true])->expectsOutputToContain('Playwrite DE SAS')->assertSuccessful();
        $this->assertTrue(app(WpSchulschriftService::class)->vorhanden());
        $this->artisan('wochenplan:schulschrift', ['--entfernen' => true])->assertSuccessful();
        $this->assertFalse(app(WpSchulschriftService::class)->vorhanden());
        $this->artisan('wochenplan:schulschrift', ['--datei' => '/gibt/es/nicht.ttf'])->assertFailed();
    }
}
