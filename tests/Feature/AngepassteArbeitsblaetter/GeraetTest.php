<?php

namespace Tests\Feature\AngepassteArbeitsblaetter;

use App\Models\Arbeitsblaetter\AbFassung;
use App\Models\Arbeitsblaetter\AbGeraet;
use App\Models\Arbeitsblaetter\AngepasstesBlatt;
use App\Models\Klasse;
use App\Models\Schueler;
use App\Models\User;
use App\Services\Arbeitsblaetter\AbGeraetService;
use App\Services\Arbeitsblaetter\AbKiBudget;
use App\Services\Arbeitsblaetter\SehprofilService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use Tests\Traits\ArbeitsblaetterTestHilfen;

/**
 * „Blatt anpassen“ auf dem gekoppelten iPad eines Kindes (Schulbegleitung ohne Board-Zugang):
 * Kopplung per QR-Code, Ablauf wie im Schnellmodus, nur das eigene Kind, Lösen.
 */
class GeraetTest extends TestCase
{
    use ArbeitsblaetterTestHilfen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arbeitsblaetterEinrichten();
    }

    /** @return array{0: AbGeraet, 1: string} gekoppeltes Gerät und Cookie-Token */
    private function gekoppelt(Schueler $kind, User $lehrkraft): array
    {
        $dienst = app(AbGeraetService::class);
        [, $kopplung] = $dienst->kopplungStarten($kind, $lehrkraft);

        return $dienst->koppeln($kopplung);
    }

    private function alsGeraet(string $token): self
    {
        return $this->withCredentials()->withCookie(AbGeraet::COOKIE, $token);
    }

    public function test_lehrkraft_der_klasse_koppelt_per_qr_code(): void
    {
        $klasse = Klasse::factory()->create();
        $kind = $this->kindMitProfil($klasse);
        $kind->update(['vorname' => 'Lina']);
        $lehrkraft = $this->lehrkraft(['create adapted worksheets'], [$klasse]);
        $this->actingAs($lehrkraft);

        $this->get(route('arbeitsblaetter.profile'))->assertOk()->assertSee('iPad');

        $antwort = $this->postJson(route('arbeitsblaetter.profile.geraete.koppeln', $kind), ['name' => 'iPad Lina'])
            ->assertOk()->assertJsonStructure(['url', 'qr', 'bis', 'geraete'])->json();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $antwort['qr']);
        $this->assertFalse($antwort['geraete'][0]['gekoppelt']);

        // iPad öffnet den QR-Code → dauerhaftes Cookie, weiter zur Startseite
        auth()->logout();
        $this->get($antwort['url'])->assertRedirect(route('ab-geraet.start'))->assertCookie(AbGeraet::COOKIE);
        $geraet = AbGeraet::firstOrFail();
        $this->assertTrue($geraet->istGekoppelt());
        $this->assertSame($lehrkraft->id, (int) $geraet->gekoppelt_von);
        $this->assertNull($geraet->kopplung_hash);

        // ein QR-Code gilt nur einmal
        $this->get($antwort['url'])->assertStatus(410)->assertSee('nicht mehr gültig');
    }

    public function test_koppeln_nur_mit_recht_klasse_und_aktivem_profil(): void
    {
        $klasse = Klasse::factory()->create();
        $kind = $this->kindMitProfil($klasse);

        $this->actingAs($this->lehrkraft(['create adapted worksheets']));
        $this->postJson(route('arbeitsblaetter.profile.geraete.koppeln', $kind))->assertForbidden();

        $this->actingAs($this->lehrkraft(['create adapted worksheets', 'manage visual profiles']));
        $this->postJson(route('arbeitsblaetter.profile.geraete.koppeln', $kind))->assertOk();

        $ohneProfil = Schueler::factory()->create(['klasse_id' => $klasse->id]);
        $this->postJson(route('arbeitsblaetter.profile.geraete.koppeln', $ohneProfil))->assertStatus(422);
    }

    public function test_abgelaufener_qr_code_koppelt_nicht(): void
    {
        $kind = $this->kindMitProfil();
        [, $kopplung] = app(AbGeraetService::class)->kopplungStarten($kind, $this->lehrkraft(['manage visual profiles']));
        $this->travel(AbGeraet::KOPPLUNG_MINUTEN + 1)->minutes();

        $this->get(route('ab-geraet.koppeln', $kopplung))->assertStatus(410);
        $this->assertNull(AbGeraet::firstOrFail()->token_hash);
    }

    public function test_ohne_kopplung_nur_neutraler_hinweis(): void
    {
        $this->get(route('ab-geraet.start'))->assertForbidden()->assertSee('nicht (mehr) eingerichtet');
        $this->withCookie(AbGeraet::COOKIE, 'falsch')->get(route('ab-geraet.start'))->assertForbidden();
        $this->postJson(route('ab-geraet.store'))->assertForbidden();
    }

    public function test_ipad_vom_foto_bis_zur_fassung(): void
    {
        $klasse = Klasse::factory()->create();
        $kind = $this->kindMitProfil($klasse);
        $lehrkraft = $this->lehrkraft(['create adapted worksheets'], [$klasse]);
        [$geraet, $token] = $this->gekoppelt($kind, $lehrkraft);

        $this->alsGeraet($token)->get(route('ab-geraet.start'))->assertOk()
            ->assertSee($kind->vorname)->assertSee('Blatt fotografieren')->assertDontSee($kind->nachname);

        $antwort = $this->alsGeraet($token)->postJson(route('ab-geraet.store'), [
            'art' => 'kamera',
            'dateien' => [UploadedFile::fake()->createWithContent('seite-1.jpg', $this->bildInhalt())],
        ])->assertOk();

        $blatt = AngepasstesBlatt::firstOrFail();
        $antwort->assertJson(['url' => route('ab-geraet.blatt', $blatt->id)]);
        $this->assertSame($geraet->id, (int) $blatt->erstellt_von_geraet_id);
        $this->assertSame($lehrkraft->id, (int) $blatt->erstellt_von, 'Ersteller ist die koppelnde Lehrkraft');
        $this->assertSame(['kinder' => [$kind->id], 'vorlagen' => []], $blatt->schnell_ziele);

        $this->alsGeraet($token)->get(route('ab-geraet.blatt', $blatt->id))->assertOk()->assertSee('Bilder passen');
        $daten = $this->alsGeraet($token)->getJson(route('ab-geraet.daten', $blatt->id))->assertOk()->json('blatt');
        $this->alsGeraet($token)->get($daten['originale'][0]['url'])->assertOk();

        $fertig = $this->alsGeraet($token)->postJson(route('ab-geraet.fertig', $blatt->id), ['version' => $daten['version']])
            ->assertOk()->assertJsonCount(1, 'fassungen')->json();

        $blatt->refresh();
        $this->assertSame(AngepasstesBlatt::FREIGEGEBEN, $blatt->status);
        $this->assertNull($blatt->geprueft_von, 'ohne Lehrkraft freigegeben = ungeprüft');
        $fassung = AbFassung::where('blatt_id', $blatt->id)->firstOrFail();
        $this->assertSame($kind->id, (int) $fassung->schueler_id);

        $pdf = $this->alsGeraet($token)->get($fertig['fassungen'][0]['ansehen'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $pdf->headers->get('Content-Disposition'));

        // Nextcloud-Ablage wie gewohnt
        $this->assertNotEmpty($this->abNextcloud->dateien);

        // Liste „Zuletzt angepasst“ und Bibliothek
        $this->alsGeraet($token)->get(route('ab-geraet.start'))->assertSee($blatt->titel)->assertSee('Öffnen');
        $this->actingAs($lehrkraft)->get(route('arbeitsblaetter.index'))->assertSee('über iPad von '.$kind->vorname.' erzeugt – ungeprüft');
    }

    public function test_ipad_sieht_nur_eigene_blaetter_und_sein_kind(): void
    {
        $klasse = Klasse::factory()->create();
        $kind = $this->kindMitProfil($klasse);
        $anderes = $this->kindMitProfil($klasse);
        $lehrkraft = $this->lehrkraft(['create adapted worksheets'], [$klasse]);
        [, $token] = $this->gekoppelt($kind, $lehrkraft);

        $fremdesBlatt = $this->blatt(['erstellt_von' => $lehrkraft->id]);
        $this->alsGeraet($token)->get(route('ab-geraet.blatt', $fremdesBlatt->id))->assertNotFound();
        $this->alsGeraet($token)->getJson(route('ab-geraet.daten', $fremdesBlatt->id))->assertNotFound();

        // Fassung eines anderen Kindes: nein; Fassung des eigenen Kindes (von einer Lehrkraft erzeugt): ja
        $ausgabe = app(\App\Services\Arbeitsblaetter\AbAusgabeService::class);
        $fremd = $ausgabe->fassung($fremdesBlatt, $anderes);
        $eigen = $ausgabe->fassung($fremdesBlatt, $kind);
        $this->alsGeraet($token)->get(route('ab-geraet.fassung', $fremd->id))->assertNotFound();
        $this->alsGeraet($token)->get(route('ab-geraet.fassung', $eigen->id))->assertOk();
        $this->alsGeraet($token)->get(route('ab-geraet.start'))->assertSee($fremdesBlatt->titel)->assertDontSee($anderes->vorname.' ');
    }

    public function test_veraltete_fassung_wird_beim_oeffnen_neu_gesetzt(): void
    {
        $kind = $this->kindMitProfil();
        $lehrkraft = $this->lehrkraft(['manage visual profiles', 'create adapted worksheets']);
        [, $token] = $this->gekoppelt($kind, $lehrkraft);
        $blatt = $this->blatt(['erstellt_von' => $lehrkraft->id]);
        $fassung = app(\App\Services\Arbeitsblaetter\AbAusgabeService::class)->fassung($blatt, $kind);

        app(SehprofilService::class)->speichern($kind, null, ['groesse' => 30], true, $lehrkraft);
        $this->assertSame(AbFassung::VERALTET, $fassung->fresh()->status);

        $this->alsGeraet($token)->get(route('ab-geraet.fassung', $fassung->id))->assertOk();
        $this->assertSame(AbFassung::AKTUELL, $fassung->fresh()->status);
    }

    public function test_loesen_und_inaktives_profil_sperren_das_ipad(): void
    {
        $klasse = Klasse::factory()->create();
        $kind = $this->kindMitProfil($klasse);
        $lehrkraft = $this->lehrkraft(['create adapted worksheets'], [$klasse]);
        [$geraet, $token] = $this->gekoppelt($kind, $lehrkraft);

        app(SehprofilService::class)->speichern($kind, null, [], false, $lehrkraft);
        $this->alsGeraet($token)->get(route('ab-geraet.start'))->assertForbidden()->assertSee('nicht (mehr) eingerichtet');
        app(SehprofilService::class)->speichern($kind, null, [], true, $lehrkraft);
        $this->alsGeraet($token)->get(route('ab-geraet.start'))->assertOk();

        $this->actingAs($lehrkraft)->getJson(route('arbeitsblaetter.profile.geraete', $kind))->assertOk()->assertJsonPath('geraete.0.gekoppelt', true);
        $this->actingAs($this->lehrkraft(['create adapted worksheets']))->deleteJson(route('arbeitsblaetter.geraete.loesen', $geraet))->assertForbidden();
        $this->actingAs($lehrkraft)->deleteJson(route('arbeitsblaetter.geraete.loesen', $geraet))->assertOk()->assertJsonCount(0, 'geraete');

        auth()->logout();
        $this->alsGeraet($token)->get(route('ab-geraet.start'))->assertForbidden();
    }

    public function test_ohne_ki_oder_budget_kein_upload(): void
    {
        $kind = $this->kindMitProfil();
        [, $token] = $this->gekoppelt($kind, $this->lehrkraft(['manage visual profiles']));
        $datei = fn () => [UploadedFile::fake()->createWithContent('a.jpg', $this->bildInhalt())];

        $this->mock(AbKiBudget::class, fn ($m) => $m->shouldReceive('sperrgrund')->andReturn('aufgebraucht'));
        $this->alsGeraet($token)->get(route('ab-geraet.start'))->assertOk()->assertSee('Heute nicht möglich');
        $this->alsGeraet($token)->postJson(route('ab-geraet.store'), ['dateien' => $datei()])->assertStatus(422)->assertJsonValidationErrors('dateien');
        $this->assertSame(0, AngepasstesBlatt::count());
    }
}
