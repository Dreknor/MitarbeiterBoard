<?php

namespace Tests\Feature\Themes;

use App\Models\Group;
use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\Theme;
use App\Models\Type;
use App\Models\User;
use App\Services\Meetings\MeetingService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Themen abschließen nur nach Bestätigung (POST statt Link) und
 * versehentlich abgeschlossene Themen wieder öffnen.
 */
class ThemaWiederOeffnenTest extends TestCase
{
    private Group $group;
    private Theme $theme;
    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();

        $this->me    = $this->actingAsWithPermission('complete theme');
        $this->group = Group::factory()->create(['name' => 'Steuergruppe']);
        $this->group->users()->attach($this->me->id);
        $this->theme = Theme::factory()->create([
            'group_id'   => $this->group->id,
            'creator_id' => $this->me->id,
            'theme'      => 'Schulfest planen',
            'type_id'    => Type::factory()->create()->id,
            'completed'  => 0,
        ]);
    }

    /** @test */
    public function abschliessen_zeigt_bestaetigungsdialog_und_geht_nur_per_post(): void
    {
        $this->get(url('Steuergruppe/themes/'.$this->theme->id))
            ->assertOk()
            ->assertSee('Thema abschließen?')
            ->assertSee('Ja, abschließen')
            ->assertSee(route('themes.close', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]), false)
            ->assertDontSee(route('themes.reopen', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]), false);

        // Ein einfacher Link-Aufruf schließt nichts mehr
        $this->get(url('Steuergruppe/themes/'.$this->theme->id.'/close'));
        $this->assertFalse((bool) $this->theme->fresh()->completed);

        $this->post(route('themes.close', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]))
            ->assertSessionHas('type', 'success');

        $this->assertTrue((bool) $this->theme->fresh()->completed);
        $this->assertSame(1, Protocol::where('theme_id', $this->theme->id)->where('protocol', 'Thema geschlossen')->count());
    }

    /** @test */
    public function ohne_recht_kein_abschliessen(): void
    {
        $this->actingAs($anna = User::factory()->create());
        $this->group->users()->attach($anna->id);

        $this->get(url('Steuergruppe/themes/'.$this->theme->id))->assertOk()->assertDontSee('Thema abschließen?');
        $this->post(route('themes.close', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]))
            ->assertSessionHas('Meldung', 'Berechtigung fehlt');
        $this->assertFalse((bool) $this->theme->fresh()->completed);
    }

    /** @test */
    public function abgeschlossenes_thema_kann_wieder_geoeffnet_werden(): void
    {
        $this->theme->update(['completed' => 1, 'date' => now()->format('Y-m-d')]);

        $this->get(url('Steuergruppe/themes/'.$this->theme->id))
            ->assertOk()
            ->assertSee('Wieder öffnen')
            ->assertDontSee('Thema abschließen?');

        $this->get(url('Steuergruppe/archive'))
            ->assertOk()
            ->assertSee(route('themes.reopen', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]), false);

        $this->post(route('themes.reopen', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]))
            ->assertRedirect(url('Steuergruppe/themes/'.$this->theme->id))
            ->assertSessionHas('Meldung', 'Thema wurde wieder geöffnet.');

        $this->assertFalse((bool) $this->theme->fresh()->completed);
        $this->assertDatabaseHas('protocols', [
            'theme_id'   => $this->theme->id,
            'creator_id' => $this->me->id,
            'protocol'   => 'Thema wieder geöffnet',
        ]);

        // Danach lässt es sich wieder protokollieren
        $this->get(url('Steuergruppe/protocols/'.$this->theme->id))->assertOk()->assertSee('Protokoll schreiben');
    }

    /** @test */
    public function wieder_oeffnen_braucht_recht(): void
    {
        $this->theme->update(['completed' => 1]);
        $this->actingAs($anna = User::factory()->create());
        $this->group->users()->attach($anna->id);

        $this->get(url('Steuergruppe/themes/'.$this->theme->id))->assertOk()
            ->assertDontSee(route('themes.reopen', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]), false);
        $this->post(route('themes.reopen', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]))
            ->assertSessionHas('Meldung', 'Berechtigung fehlt');
        $this->assertTrue((bool) $this->theme->fresh()->completed);

        // Das bisherige Sonderrecht reicht ebenfalls
        $this->actingAsWithPermission('unarchive theme');
        $this->post(route('themes.reopen', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]))
            ->assertSessionHas('type', 'success');
        $this->assertFalse((bool) $this->theme->fresh()->completed);
    }

    /** @test */
    public function protokollformulare_fragen_vor_dem_abschliessen_nach(): void
    {
        $this->get(url('Steuergruppe/protocols/'.$this->theme->id))
            ->assertOk()
            ->assertSee('Thema wirklich abschließen?');
    }

    /** @test */
    public function meeting_thema_kann_von_teilnehmenden_wieder_geoeffnet_werden(): void
    {
        $anna    = User::factory()->create();
        $meeting = Meeting::factory()->free()->create(['creator_id' => $this->me->id]);
        app(MeetingService::class)->syncParticipants($meeting, ['users' => [$anna->id]]);
        $theme = Theme::factory()->create(['group_id' => null, 'creator_id' => $this->me->id, 'theme' => 'Budget', 'completed' => 0]);
        $meeting->themes()->attach($theme->id);

        $this->actingAs($anna)->get(route('meetings.themes.show', [$meeting, $theme]))
            ->assertOk()
            ->assertSee('Thema wirklich abschließen?');

        $this->actingAs($anna)->post(route('meetings.themes.protocols.store', [$meeting, $theme]), [
            'protocol'  => '<p>Beschlossen</p>',
            'completed' => 1,
        ]);
        $this->assertTrue((bool) $theme->fresh()->completed);

        $this->actingAs($anna)->get(route('meetings.themes.show', [$meeting, $theme]))->assertSee('Wieder öffnen');

        $this->actingAs($anna)->post(route('meetings.themes.reopen', [$meeting, $theme]))
            ->assertRedirect(route('meetings.themes.show', [$meeting, $theme]));
        $this->assertFalse((bool) $theme->fresh()->completed);
        $this->assertDatabaseHas('protocols', ['theme_id' => $theme->id, 'protocol' => 'Thema wieder geöffnet']);

        // Außenstehende dürfen nicht
        $theme->update(['completed' => 1]);
        $this->actingAs(User::factory()->create())->post(route('meetings.themes.reopen', [$meeting, $theme]))->assertForbidden();
        $this->assertTrue((bool) $theme->fresh()->completed);
    }
}
