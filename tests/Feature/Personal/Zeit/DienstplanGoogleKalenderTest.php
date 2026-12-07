<?php

namespace Tests\Feature\Personal\Zeit;

use App\Models\personal\EmployeData;
use App\Models\personal\Roster;
use App\Models\personal\WorkingTime;
use App\Models\User;
use App\Services\Personal\Zeit\DienstKalenderService;
use App\Services\Personal\Zeit\RosterService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Dienste landen im Google-Kalender – auch wenn ein Plan aus einer Vorlage/Woche kopiert wird,
 * nicht nur beim Ändern einzelner Arbeitszeiten.
 */
class DienstplanGoogleKalenderTest extends TestCase
{
    use ZeitTestHelpers;

    private \App\Models\Group $abteilung;
    private User $planer;
    private User $ma;
    private GoogleKalenderFake $google;

    protected function setUp(): void
    {
        parent::setUp();
        $this->neuesModell();
        Carbon::setTestNow('2026-09-23 10:00:00');
        Notification::fake();

        $this->google = new GoogleKalenderFake();
        $this->app->instance(DienstKalenderService::class, $this->google);

        $this->abteilung = $this->abteilung();
        $this->planer = $this->rechte(User::factory()->create(), 'create roster');
        $this->planer->groups_rel()->attach($this->abteilung->id);
        $this->ma = $this->mitarbeiter(vertrag: ['department_id' => $this->abteilung->id]);
        EmployeData::factory()->create(['user_id' => $this->ma->id, 'google_calendar_link' => 'kalender@group.calendar.google.com']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function vorlage(): Roster
    {
        $vorlage = Roster::factory()->create(['department_id' => $this->abteilung->id, 'start_date' => '2026-09-21', 'type' => 'template']);
        WorkingTime::create(['roster_id' => $vorlage->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-22', 'start' => '08:00', 'end' => '14:00']);
        WorkingTime::create(['roster_id' => $vorlage->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-23', 'start' => '09:00', 'end' => '15:00']);

        return $vorlage;
    }

    public function test_neuer_plan_aus_vorlage_traegt_alle_dienste_ein(): void
    {
        $vorlage = $this->vorlage();
        $this->assertCount(0, $this->google->ereignisse, 'Vorlagen werden nie eingetragen');

        $this->actingAs($this->planer)->post(route('roster.store'), [
            'department_id' => $this->abteilung->id,
            'start_date' => '2026-09-28',
            'type' => 'normal',
            'used_template' => $vorlage->id,
        ])->assertRedirect();

        $roster = Roster::where('type', 'normal')->firstOrFail();
        $zeiten = $roster->working_times()->get();
        $this->assertCount(2, $zeiten);
        $this->assertCount(2, $this->google->ereignisse);
        $this->assertTrue($zeiten->every(fn ($z) => $z->googleCalendarId !== null));
        $this->assertSame(['2026-09-29 08:00', '2026-09-30 09:00'], collect($this->google->ereignisse)->pluck('start')->sort()->values()->all());
    }

    public function test_in_weitere_wochen_kopieren_traegt_dienste_ein(): void
    {
        $roster = Roster::factory()->create(['department_id' => $this->abteilung->id, 'start_date' => '2026-09-28', 'type' => 'normal']);
        $this->actingAs($this->planer)->postJson(route('roster.working-time.store'), [
            'roster_id' => $roster->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-29', 'start' => '08:00', 'end' => '14:00',
        ])->assertOk();
        $this->assertCount(1, $this->google->ereignisse);

        $this->actingAs($this->planer)->post(route('roster.copy', $roster->id), ['wochen' => ['2026-10-05', '2026-10-12']])->assertRedirect();

        $this->assertCount(3, $this->google->ereignisse);
        $this->assertSame(0, WorkingTime::whereNull('googleCalendarId')->count());
    }

    public function test_tag_leeren_entfernt_kalendereintraege(): void
    {
        $roster = Roster::factory()->create(['department_id' => $this->abteilung->id, 'start_date' => '2026-09-28', 'type' => 'normal']);
        $this->actingAs($this->planer)->postJson(route('roster.working-time.store'), [
            'roster_id' => $roster->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-29', 'start' => '08:00', 'end' => '14:00',
        ])->assertOk();
        $this->assertCount(1, $this->google->ereignisse);

        $this->actingAs($this->planer)->deleteJson(route('roster.trash-day', $roster->id), ['roster_id' => $roster->id, 'date' => '2026-09-29'])->assertOk();

        $this->assertCount(0, $this->google->ereignisse);
    }

    public function test_zuruecksetzen_hinterlaesst_keine_doppelten_eintraege(): void
    {
        $roster = Roster::factory()->create(['department_id' => $this->abteilung->id, 'start_date' => '2026-09-28', 'type' => 'normal']);
        $rosters = app(RosterService::class);
        $rosters->arbeitszeitSetzen($roster, $this->ma->id, '2026-09-29', '08:00', '14:00', null);
        $rosters->veroeffentlichen($roster, $this->planer, false);
        $rosters->snapshotErstellen($roster);

        $rosters->arbeitszeitSetzen($roster->fresh(), $this->ma->id, '2026-09-30', '10:00', '12:00', null);
        $this->assertCount(2, $this->google->ereignisse);

        $rosters->aenderungenZuruecksetzen($roster->fresh());

        $this->assertCount(1, $this->google->ereignisse);
        $this->assertSame('2026-09-29 08:00', collect($this->google->ereignisse)->first()['start']);
        $this->assertNotNull($roster->working_times()->firstOrFail()->googleCalendarId);
    }

    public function test_befehl_traegt_fehlende_dienste_nach(): void
    {
        $roster = Roster::factory()->create(['department_id' => $this->abteilung->id, 'start_date' => '2026-09-28', 'type' => 'normal']);
        WorkingTime::create(['roster_id' => $roster->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-29', 'start' => '08:00', 'end' => '14:00']);
        WorkingTime::create(['roster_id' => $roster->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-30', 'start' => null, 'end' => null]);
        $this->assertCount(0, $this->google->ereignisse);

        $this->artisan('dienstplan:google-kalender')->assertSuccessful();
        $this->artisan('dienstplan:google-kalender')->assertSuccessful();

        $this->assertCount(1, $this->google->ereignisse);
    }

    public function test_funktion_steht_im_titel_und_wird_mit_geaendert(): void
    {
        $vorlage = Roster::factory()->create(['department_id' => $this->abteilung->id, 'start_date' => '2026-09-21', 'type' => 'template']);
        WorkingTime::create(['roster_id' => $vorlage->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-22', 'start' => '08:00', 'end' => '14:00', 'function' => 'Frühdienst']);
        WorkingTime::create(['roster_id' => $vorlage->id, 'employe_id' => $this->ma->id, 'date' => '2026-09-23', 'start' => '09:00', 'end' => '15:00']);

        $roster = app(RosterService::class)->anlegen($this->abteilung, Carbon::parse('2026-09-28'), 'normal', null, $vorlage);

        $titel = collect($this->google->ereignisse)->sortBy('start')->pluck('titel')->values()->all();
        $this->assertSame(['Dienst: Frühdienst', 'Dienst'], $titel);

        app(RosterService::class)->arbeitszeitSetzen($roster, $this->ma->id, '2026-09-30', '09:00', '15:00', 'Spätdienst');
        $this->assertContains('Dienst: Spätdienst', collect($this->google->ereignisse)->pluck('titel')->all());
        $this->assertCount(2, $this->google->ereignisse);

        // Altbestand ohne Funktion im Titel: --vorhandene bringt bestehende Einträge auf Stand
        $id = WorkingTime::whereDate('date', '2026-09-29')->value('googleCalendarId');
        $this->google->ereignisse[$id]['titel'] = 'Dienst';
        $this->artisan('dienstplan:google-kalender')->assertSuccessful();
        $this->assertSame('Dienst', $this->google->ereignisse[$id]['titel']);
        $this->artisan('dienstplan:google-kalender', ['--vorhandene' => true])->assertSuccessful();
        $this->assertSame('Dienst: Frühdienst', $this->google->ereignisse[$id]['titel']);
        $this->assertCount(2, $this->google->ereignisse);
    }

    public function test_ohne_hinterlegten_kalender_kein_aufruf(): void
    {
        $ohne = $this->mitarbeiter(vertrag: ['department_id' => $this->abteilung->id]);
        $roster = Roster::factory()->create(['department_id' => $this->abteilung->id, 'start_date' => '2026-09-28', 'type' => 'normal']);
        WorkingTime::create(['roster_id' => $roster->id, 'employe_id' => $ohne->id, 'date' => '2026-09-29', 'start' => '08:00', 'end' => '14:00']);

        $this->assertSame(['eingetragen' => 0, 'fehler' => 0], $this->google->planAbgleichen($roster));
        $this->assertCount(0, $this->google->ereignisse);
    }
}

class GoogleKalenderFake extends DienstKalenderService
{
    /** @var array<string, array{kalender: string, start: string, ende: string}> */
    public array $ereignisse = [];

    private int $naechsteId = 1;

    protected function ereignisAnlegen(string $kalender, string $titel, CarbonInterface $start, CarbonInterface $ende): string
    {
        $id = 'evt'.$this->naechsteId++;
        $this->ereignisse[$id] = ['kalender' => $kalender, 'titel' => $titel, 'start' => $start->format('Y-m-d H:i'), 'ende' => $ende->format('Y-m-d H:i')];

        return $id;
    }

    protected function ereignisAktualisieren(string $kalender, string $id, string $titel, CarbonInterface $start, CarbonInterface $ende): void
    {
        $this->ereignisse[$id] = ['kalender' => $kalender, 'titel' => $titel, 'start' => $start->format('Y-m-d H:i'), 'ende' => $ende->format('Y-m-d H:i')];
    }

    protected function ereignisLoeschen(string $kalender, string $id): void
    {
        unset($this->ereignisse[$id]);
    }
}
