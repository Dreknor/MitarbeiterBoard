<?php

namespace Tests\Feature\Rooms;

use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Befunde aus dem Praxistest der Raumbuchung (Lehrkraft am Notebook/iPad, 01.12.2026).
 */
class RaumbuchungPraxistestTest extends TestCase
{
    private Room $raum;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00')); // Dienstag
        $this->raum = Room::factory()->create(['bookable' => true, 'name' => 'Aula']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function abWoche(string $montag, string $typ): void
    {
        DB::table('vertretungsplan_weeks')->insert([
            'week' => $montag, 'type' => $typ, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Room::wochenTypenVergessen();
    }

    private function lehrkraft(): User
    {
        return $this->actingAsWithPermission('view roomBooking', 'create roomBooking');
    }

    private function einzeltermin(array $daten = []): \Illuminate\Testing\TestResponse
    {
        // null = Feld weglassen
        return $this->post('rooms/bookings', array_filter(array_merge([
            'room_id' => $this->raum->id, 'is_recurring' => '0', 'booking_date' => '2026-12-07',
            'start' => '08:00', 'end' => '08:45', 'name' => 'Elternabend',
        ], $daten), fn ($v) => $v !== null));
    }

    // ── B2: fehlendes Buchungsrecht ─────────────────────────────────────────

    /** @test */
    public function ohne_buchungsrecht_kein_formular_und_verstaendliche_meldung_statt_403(): void
    {
        $this->actingAsWithPermission('view roomBooking');

        $this->get('rooms/rooms/'.$this->raum->id)
            ->assertOk()
            ->assertDontSee('id="bookingPanel"', false)
            ->assertSee('zum Buchen fehlt dir die Berechtigung');

        $this->from('rooms/rooms/'.$this->raum->id)->einzeltermin()
            ->assertRedirect('rooms/rooms/'.$this->raum->id)
            ->assertSessionHas('Meldung', fn ($m) => str_contains($m, 'keine Berechtigung'));

        $this->assertSame(0, RoomBooking::count());
    }

    /** @test */
    public function migration_vergibt_buchungsrecht_an_rollen_mit_leserecht_nur_wenn_noch_niemand_es_hat(): void
    {
        $migration = require base_path('database/migrations/2026_12_01_120000_raumbuchung_recht_vergeben.php');

        // Vor August 2026 durfte buchen, wer „manage recurring themes“ hatte
        Permission::findOrCreate('view roomBooking', 'web');
        Permission::findOrCreate('manage recurring themes', 'web');
        $mitarbeiter = Role::findOrCreate('Mitarbeiter', 'web');
        $mitarbeiter->givePermissionTo('view roomBooking', 'manage recurring themes');
        $nurAnsehen = Role::findOrCreate('Hort', 'web');
        $nurAnsehen->givePermissionTo('view roomBooking');
        $ohneRaumplan = Role::findOrCreate('Sekretariat', 'web');
        $ohneRaumplan->givePermissionTo('manage recurring themes');

        $migration->up();

        $this->assertTrue($mitarbeiter->fresh()->hasPermissionTo('create roomBooking'));
        $this->assertFalse($nurAnsehen->fresh()->hasPermissionTo('create roomBooking'));
        $this->assertFalse($ohneRaumplan->fresh()->hasPermissionTo('create roomBooking'));

        // Bewusste Zuordnung bleibt: erneuter Lauf ändert nichts
        $mitarbeiter->revokePermissionTo('create roomBooking');
        $leitung = Role::findOrCreate('Leitung', 'web');
        $leitung->givePermissionTo('create roomBooking');
        $migration->up();
        $this->assertFalse($mitarbeiter->fresh()->hasPermissionTo('create roomBooking'));
    }

    // ── H1: Kollisionen mit A/B-Wochen ──────────────────────────────────────

    /** @test */
    public function einzeltermin_kollidiert_mit_ab_woche_wenn_woche_unbekannt_oder_passend(): void
    {
        $this->lehrkraft();
        RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'weekday' => 1, 'week' => 'A', 'start' => '07:45', 'end' => '08:30', 'name' => 'REe',
        ]);

        // A/B-Woche unbekannt → vorsichtshalber belegt
        $this->einzeltermin()->assertSessionHas('Meldung', fn ($m) => str_contains($m, '„REe“'));
        $this->assertSame(1, RoomBooking::count());

        // B-Woche → A-Termin findet nicht statt
        $this->abWoche('2026-12-07', 'B');
        $this->einzeltermin()->assertSessionHas('type', 'success');
        $this->assertSame(2, RoomBooking::count());
    }

    /** @test */
    public function einzeltermin_in_a_woche_kollidiert_mit_a_termin(): void
    {
        $this->lehrkraft();
        $this->abWoche('2026-12-07', 'A');
        RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'weekday' => 1, 'week' => 'A', 'start' => '07:45', 'end' => '08:30',
        ]);

        $this->einzeltermin()->assertSessionHas('collision_is_recurring', true);
        $this->assertSame(1, RoomBooking::count());
    }

    /** @test */
    public function jede_woche_kollidiert_mit_a_termin_und_kuenftigem_einzeltermin(): void
    {
        $this->lehrkraft();
        $a = $this->raum->hasBookingCollision('08:00', '08:45', 1, null, null);
        $this->assertNull($a);

        RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'weekday' => 1, 'week' => 'A', 'start' => '07:45', 'end' => '08:30',
        ]);
        $this->assertNotNull($this->raum->hasBookingCollision('08:00', '08:45', 1, null, null));
        $this->assertNotNull($this->raum->hasBookingCollision('08:00', '08:45', 1, null, 'A'));
        $this->assertNull($this->raum->hasBookingCollision('08:00', '08:45', 1, null, 'B'));

        // Künftiger Einzeltermin am Donnerstag
        RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'is_recurring' => false, 'booking_date' => '2026-12-10', 'weekday' => 4,
            'start' => '09:00', 'end' => '10:00',
        ]);
        $this->assertNotNull($this->raum->hasBookingCollision('09:30', '10:30', 4, null, null));
        // Vergangene Einzeltermine stören nicht
        RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'is_recurring' => false, 'booking_date' => '2026-11-27', 'weekday' => 5,
            'start' => '09:00', 'end' => '10:00',
        ]);
        $this->assertNull($this->raum->hasBookingCollision('09:00', '10:00', 5, null, null));
    }

    /** @test */
    public function vp_stornierung_gibt_den_raum_auch_beim_buchen_frei(): void
    {
        $this->lehrkraft();
        $this->abWoche('2026-12-07', 'A');
        RoomBooking::factory()->create(['room_id' => $this->raum->id, 'weekday' => 1, 'start' => '08:00', 'end' => '08:45']);
        RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'is_recurring' => false, 'booking_date' => '2026-12-07', 'weekday' => 1,
            'start' => '08:00', 'end' => '08:45', 'source' => 'indiware_vp', 'cancelled' => true,
        ]);

        $this->einzeltermin()->assertSessionHas('type', 'success');
    }

    // ── H3 / M3: wiederkehrende Buchungen ───────────────────────────────────

    /** @test */
    public function ohne_angabe_ist_eine_buchung_ein_einzeltermin(): void
    {
        $this->lehrkraft();

        $this->einzeltermin(['is_recurring' => null])->assertSessionHas('type', 'success');

        $this->assertFalse(RoomBooking::first()->is_recurring);
    }

    /** @test */
    public function wiederkehrend_nur_mit_bestaetigung_und_ganz_oder_gar_nicht(): void
    {
        $this->lehrkraft();
        $daten = [
            'room_id' => $this->raum->id, 'is_recurring' => '1', 'weekdays' => ['1', '4'],
            'start' => '09:00', 'end' => '09:45', 'name' => 'Chor', 'week' => '',
        ];

        $this->post('rooms/bookings', $daten)
            ->assertSessionHasErrors('unbefristet_bestaetigt')
            ->assertSessionHas('formular', 'recurring');
        $this->assertSame(0, RoomBooking::count());

        // Donnerstag belegt → auch Montag wird nicht angelegt
        RoomBooking::factory()->create(['room_id' => $this->raum->id, 'weekday' => 4, 'start' => '09:30', 'end' => '10:00', 'name' => 'Theater']);
        $this->post('rooms/bookings', $daten + ['unbefristet_bestaetigt' => '1'])
            ->assertSessionHas('Meldung', fn ($m) => str_starts_with($m, 'Nichts gebucht') && str_contains($m, 'Theater'));
        $this->assertSame(1, RoomBooking::count());

        RoomBooking::where('name', 'Theater')->delete();
        $this->post('rooms/bookings', $daten + ['unbefristet_bestaetigt' => '1'])->assertSessionHas('type', 'success');
        $this->assertEqualsCanonicalizing([1, 4], RoomBooking::pluck('weekday')->map(fn ($t) => (int) $t)->all());
    }

    // ── H2: Rechte an Buchungen ─────────────────────────────────────────────

    /** @test */
    public function fremde_buchungen_nur_ansehen_eigene_aendern_und_loeschen(): void
    {
        $andere = User::factory()->create(['name' => 'Frau Beispiel']);
        $fremd  = RoomBooking::factory()->create(['room_id' => $this->raum->id, 'users_id' => $andere->id, 'name' => 'Fremd']);
        $ich    = $this->lehrkraft();
        $eigen  = RoomBooking::factory()->create(['room_id' => $this->raum->id, 'users_id' => $ich->id, 'name' => 'Eigen', 'weekday' => 2]);

        $this->get('rooms/booking/'.$fremd->id)
            ->assertOk()
            ->assertSee('Frau Beispiel')
            ->assertDontSee('Änderungen speichern');

        $this->delete('rooms/booking/'.$fremd->id)->assertSessionHas('Meldung', fn ($m) => str_contains($m, 'nicht löschen'));
        $this->put('rooms/bookings/'.$fremd->id, [
            'room_id' => $this->raum->id, 'start' => '11:00', 'end' => '12:00', 'name' => 'Gekapert', 'weekday' => 3,
        ])->assertSessionHas('Meldung', fn ($m) => str_contains($m, 'nicht ändern'));
        $this->assertSame('Fremd', $fremd->fresh()->name);
        $this->assertNotNull($fremd->fresh());

        $this->get('rooms/booking/'.$eigen->id)->assertSee('Änderungen speichern');
        $this->delete('rooms/booking/'.$eigen->id)->assertSessionHas('type', 'success');
        $this->assertNull(RoomBooking::find($eigen->id));
    }

    /** @test */
    public function raumverwaltung_darf_alles_stundenplan_eintraege_nur_sie(): void
    {
        $verwaltung = $this->createUserWithPermission('view roomBooking', 'manage rooms');
        $lehrkraft  = $this->createUserWithPermission('view roomBooking', 'create roomBooking');
        $import     = RoomBooking::factory()->create(['room_id' => $this->raum->id, 'users_id' => $lehrkraft->id, 'source' => 'indiware_xml']);

        $this->assertFalse($lehrkraft->can('update', $import));
        $this->assertTrue($verwaltung->can('delete', $import));
    }

    /** @test */
    public function beim_bearbeiten_wird_aus_einem_einzeltermin_ein_wiederkehrender(): void
    {
        $ich     = $this->lehrkraft();
        $booking = RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'users_id' => $ich->id, 'is_recurring' => false,
            'booking_date' => '2026-12-10', 'weekday' => 4, 'start' => '09:00', 'end' => '10:00',
        ]);

        $this->put('rooms/bookings/'.$booking->id, [
            'room_id' => $this->raum->id, 'is_recurring' => '1', 'weekday' => '4', 'week' => 'B',
            'start' => '09:00', 'end' => '10:00', 'name' => 'Jetzt jede B-Woche',
        ])->assertSessionHasErrors('unbefristet_bestaetigt');
        $this->assertFalse($booking->fresh()->is_recurring);

        $this->put('rooms/bookings/'.$booking->id, [
            'room_id' => $this->raum->id, 'is_recurring' => '1', 'weekday' => '4', 'week' => 'B',
            'start' => '09:00', 'end' => '10:00', 'name' => 'Jetzt jede B-Woche', 'unbefristet_bestaetigt' => '1',
        ])->assertSessionHas('type', 'success');

        $booking->refresh();
        $this->assertTrue($booking->is_recurring);
        $this->assertNull($booking->booking_date);
        $this->assertSame('B', $booking->week);
    }

    /** @test */
    public function serie_bleibt_bearbeitbar_wenn_ein_einzeltermin_sie_schon_ueberschreibt(): void
    {
        $ich   = $this->lehrkraft();
        $serie = RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'users_id' => $ich->id, 'weekday' => 1, 'start' => '08:00', 'end' => '09:00', 'name' => 'Chor',
        ]);
        // Kollegin hat den 07.12. ausdrücklich überschrieben
        $this->einzeltermin([
            'start' => '08:00', 'end' => '08:45', 'ueberschreibe_wiederkehrend' => '1', 'colliding_booking_id' => $serie->id,
        ])->assertSessionHas('type', 'success');

        $this->put('rooms/bookings/'.$serie->id, [
            'room_id' => $this->raum->id, 'is_recurring' => '1', 'weekday' => '1',
            'start' => '08:00', 'end' => '09:00', 'name' => 'Schulchor',
        ])->assertSessionHas('type', 'success');
        $this->assertSame('Schulchor', $serie->fresh()->name);

        // Neue Überschneidungen an einem anderen Tag werden weiter erkannt
        RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'is_recurring' => false, 'booking_date' => '2026-12-09', 'weekday' => 3,
            'start' => '08:30', 'end' => '09:30', 'name' => 'Elterngespräch',
        ]);
        $this->put('rooms/bookings/'.$serie->id, [
            'room_id' => $this->raum->id, 'is_recurring' => '1', 'weekday' => '3',
            'start' => '08:00', 'end' => '09:00', 'name' => 'Schulchor',
        ])->assertSessionHas('Meldung', fn ($m) => str_contains($m, 'Elterngespräch'));
    }

    /** @test */
    public function verschobener_einzeltermin_kann_serientermin_ueberschreiben(): void
    {
        $ich   = $this->lehrkraft();
        $serie = RoomBooking::factory()->create(['room_id' => $this->raum->id, 'weekday' => 1, 'start' => '10:00', 'end' => '11:00', 'name' => 'Theater']);
        $einzel = RoomBooking::factory()->create([
            'room_id' => $this->raum->id, 'users_id' => $ich->id, 'is_recurring' => false,
            'booking_date' => '2026-12-07', 'weekday' => 1, 'start' => '08:00', 'end' => '08:45',
        ]);
        $daten = ['room_id' => $this->raum->id, 'is_recurring' => '0', 'booking_date' => '2026-12-07', 'start' => '10:00', 'end' => '10:45', 'name' => 'Probe'];

        $this->put('rooms/bookings/'.$einzel->id, $daten)->assertSessionHas('colliding_booking_id', $serie->id);
        $this->put('rooms/bookings/'.$einzel->id, $daten + ['ueberschreibe_wiederkehrend' => '1', 'colliding_booking_id' => $serie->id])
            ->assertSessionHas('type', 'success');
        $this->assertSame('10:00', substr($einzel->fresh()->start, 0, 5));
    }

    /** @test */
    public function sonntag_wird_als_null_gespeichert_sieben_abgelehnt(): void
    {
        $this->lehrkraft();
        $this->post('rooms/bookings', [
            'room_id' => $this->raum->id, 'is_recurring' => '1', 'weekdays' => ['7'], 'unbefristet_bestaetigt' => '1',
            'start' => '09:00', 'end' => '10:00', 'name' => 'Gottesdienst',
        ])->assertSessionHasErrors('weekdays.0');
    }

    // ── M1: A/B-Woche auf der Raumseite ─────────────────────────────────────

    /** @test */
    public function raumseite_zeigt_gewaehlte_ab_woche_und_bei_unbekannter_woche_beide(): void
    {
        $this->lehrkraft();
        RoomBooking::factory()->create(['room_id' => $this->raum->id, 'weekday' => 2, 'week' => 'A', 'name' => 'Nur-A']);
        RoomBooking::factory()->create(['room_id' => $this->raum->id, 'weekday' => 2, 'week' => 'B', 'name' => 'Nur-B', 'start' => '11:00', 'end' => '12:00']);

        $this->get('rooms/rooms/'.$this->raum->id)
            ->assertSee('A/B-Woche nicht hinterlegt')
            ->assertSee('Nur-A')->assertSee('Nur-B');

        $this->abWoche('2026-11-30', 'A');
        $this->get('rooms/rooms/'.$this->raum->id.'/B/2026-12-01')
            ->assertSee('Nur-B')->assertDontSee('Nur-A')
            ->assertSee('laut Plan ist A-Woche');
        $this->get('rooms/rooms/'.$this->raum->id.'/auto/2026-12-01')
            ->assertSee('Nur-A')->assertDontSee('Nur-B');
    }

    // ── B3: Startseiten-Karte „Freie Räume“ ─────────────────────────────────

    /** @test */
    public function naechste_belegung_ohne_vp_woche_stuerzt_nicht_ab_und_beachtet_ab_woche(): void
    {
        RoomBooking::factory()->create(['room_id' => $this->raum->id, 'weekday' => 2, 'week' => 'B', 'start' => '11:00', 'end' => '12:00', 'name' => 'B-Termin']);

        // Woche unbekannt: B-Termin zählt vorsichtshalber
        $this->assertSame('B-Termin', $this->raum->nextBooking()?->name);

        $this->abWoche('2026-11-30', 'A');
        $this->assertNull(Room::find($this->raum->id)->nextBooking());

        $this->abWoche('2026-12-07', 'B');
        Carbon::setTestNow(Carbon::parse('2026-12-08 11:15'));
        $raum = Room::find($this->raum->id);
        $this->assertFalse($raum->availability);
    }
}
