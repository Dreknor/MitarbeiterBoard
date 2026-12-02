<?php

namespace Tests\Feature\Themes;

use App\Models\Group;
use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\Task;
use App\Models\Theme;
use App\Models\Type;
use App\Models\User;
use App\Services\Meetings\MeetingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Protokollseite (neu gestaltet), Dateien im Kurzprotokoll und beim Bearbeiten
 * von Protokollen – in Gruppen-Themen und Meeting-Themen.
 */
class ProtokollDateienTest extends TestCase
{
    private Group $group;
    private Theme $theme;
    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Mail::fake();
        Notification::fake();

        $this->me    = $this->actingAsWithPermission();
        $this->group = Group::factory()->create(['name' => 'Steuergruppe']);
        $this->group->users()->attach($this->me->id);
        $this->theme = Theme::factory()->create([
            'group_id'   => $this->group->id,
            'creator_id' => $this->me->id,
            'theme'      => 'Schulfest planen',
            'type_id'    => Type::factory()->create()->id,
        ]);
    }

    /** @test */
    public function protokollseite_und_bearbeiten_werden_angezeigt(): void
    {
        $this->get(url('Steuergruppe/protocols/'.$this->theme->id))
            ->assertOk()
            ->assertSee('Protokoll schreiben')
            ->assertSee('Schulfest planen')
            ->assertSee('name="files[]"', false)
            ->assertSee('Aufgabe vergeben');

        $protocol = Protocol::create(['creator_id' => $this->me->id, 'theme_id' => $this->theme->id, 'protocol' => '<p>Erster Stand</p>']);

        $this->get(url('Steuergruppe/protocols/'.$protocol->id.'/edit'))
            ->assertOk()
            ->assertSee('Protokoll bearbeiten')
            ->assertSee('Erster Stand');
    }

    /** @test */
    public function kurzprotokoll_nimmt_dateien_mit(): void
    {
        $this->get(url('Steuergruppe/themes/'.$this->theme->id))
            ->assertOk()
            ->assertSee('kurzprotokoll_dateien', false);

        $this->post(url('Steuergruppe/protocols/'.$this->theme->id), [
            'protocol' => '<p>Kurz notiert</p>',
            'files'    => [UploadedFile::fake()->create('Plan.pdf', 20, 'application/pdf'), UploadedFile::fake()->image('Skizze.png')],
        ])->assertRedirect(url('Steuergruppe/themes/'.$this->theme->id));

        $protocol = Protocol::where('theme_id', $this->theme->id)->firstOrFail();
        $this->assertSame(['Plan', 'Skizze'], $protocol->getMedia()->pluck('name')->sort()->values()->all());
    }

    /** @test */
    public function beim_bearbeiten_koennen_dateien_ergaenzt_werden(): void
    {
        $protocol = Protocol::create(['creator_id' => $this->me->id, 'theme_id' => $this->theme->id, 'protocol' => '<p>Alt</p>']);
        $protocol->addMedia(UploadedFile::fake()->create('Erste.pdf', 10))->toMediaCollection();

        $this->put(url('Steuergruppe/protocols/'.$protocol->id), [
            'protocol' => '<p>Neu</p>',
            'files'    => [UploadedFile::fake()->create('Zweite.pdf', 10)],
        ])->assertRedirect(url('Steuergruppe/themes/'.$this->theme->id));

        $protocol->refresh();
        $this->assertSame('<p>Neu</p>', $protocol->protocol);
        $this->assertSame(['Erste', 'Zweite'], $protocol->getMedia()->pluck('name')->sort()->values()->all());
    }

    /** @test */
    public function zu_grosse_dateien_werden_abgelehnt(): void
    {
        config(['app.maxFileSize' => 100]);

        $this->from(url('Steuergruppe/protocols/'.$this->theme->id))
            ->post(url('Steuergruppe/protocols/'.$this->theme->id), [
                'protocol' => '<p>Text</p>',
                'files'    => [UploadedFile::fake()->create('Riesig.pdf', 500)],
            ])->assertSessionHasErrors('files.0');

        $this->assertSame(0, Protocol::where('theme_id', $this->theme->id)->count());
    }

    /** @test */
    public function fremde_protokolle_nach_ablauf_der_bearbeitungszeit_sind_gesperrt(): void
    {
        $anna = User::factory()->create();
        $protocol = Protocol::create(['creator_id' => $anna->id, 'theme_id' => $this->theme->id, 'protocol' => '<p>Von Anna</p>']);

        $this->get(url('Steuergruppe/protocols/'.$protocol->id.'/edit'))
            ->assertRedirect(url('Steuergruppe/themes/'.$this->theme->id));

        $this->put(url('Steuergruppe/protocols/'.$protocol->id), ['protocol' => '<p>Überschrieben</p>'])
            ->assertSessionHas('type', 'warning');
        $this->assertSame('<p>Von Anna</p>', $protocol->fresh()->protocol);

        // Mit "Protokoll änderbar" am Thema darf jede:r bearbeiten
        $this->theme->forceFill(['change_protokoll' => true])->save();
        $this->get(url('Steuergruppe/protocols/'.$protocol->id.'/edit'))->assertOk();
    }

    /** @test */
    public function aufgabe_von_der_protokollseite_wird_per_json_angelegt(): void
    {
        $this->postJson(route('themes.tasks.store', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]), [
            'task'   => 'Zelt reservieren',
            'date'   => now()->addWeek()->format('Y-m-d'),
            'assign' => 'all',
        ])->assertOk()->assertJson(['type' => 'success']);

        $this->assertTrue(Task::where('theme_id', $this->theme->id)->where('task', 'Zelt reservieren')->exists());

        $this->postJson(route('themes.tasks.store', ['groupname' => 'Steuergruppe', 'theme' => $this->theme->id]), [
            'task' => '',
        ])->assertStatus(422);
    }

    /** @test */
    public function meeting_protokoll_bearbeiten_haengt_dateien_an(): void
    {
        $meeting = Meeting::factory()->free()->create(['creator_id' => $this->me->id]);
        app(MeetingService::class)->syncParticipants($meeting, ['users' => [$this->me->id]]);
        $theme = Theme::factory()->create(['group_id' => null, 'creator_id' => $this->me->id, 'type_id' => $this->theme->type_id]);
        $meeting->themes()->attach($theme->id);

        $this->post(route('meetings.themes.protocols.store', [$meeting, $theme]), [
            'protocol' => '<p>Start</p>',
            'files'    => [UploadedFile::fake()->create('Agenda.pdf', 10)],
        ])->assertRedirect(route('meetings.themes.show', [$meeting, $theme]));

        $protocol = Protocol::where('theme_id', $theme->id)->firstOrFail();

        $this->get(route('meetings.themes.show', [$meeting, $theme]))
            ->assertOk()
            ->assertSee('protokoll_'.$protocol->id.'_dateien', false);

        $this->put(route('meetings.themes.protocols.update', [$meeting, $theme, $protocol]), [
            'protocol' => '<p>Ergänzt</p>',
            'files'    => [UploadedFile::fake()->create('Nachtrag.pdf', 10)],
        ])->assertRedirect(route('meetings.themes.show', [$meeting, $theme]))
          ->assertSessionHas('Meldung', 'Protokoll aktualisiert. 1 Datei angehängt.');

        $this->assertSame(['Agenda', 'Nachtrag'], $protocol->fresh()->getMedia()->pluck('name')->sort()->values()->all());
    }

    /** @test */
    public function beim_bearbeiten_koennen_anhaenge_entfernt_werden(): void
    {
        $protocol = Protocol::create(['creator_id' => $this->me->id, 'theme_id' => $this->theme->id, 'protocol' => '<p>Alt</p>']);
        $behalten = $protocol->addMedia(UploadedFile::fake()->create('Behalten.pdf', 10))->toMediaCollection();
        $weg      = $protocol->addMedia(UploadedFile::fake()->create('Weg.pdf', 10))->toMediaCollection();

        // fremdes Medium darf nicht über dieses Protokoll gelöscht werden
        $anderes = Protocol::create(['creator_id' => $this->me->id, 'theme_id' => $this->theme->id, 'protocol' => '<p>Anderes</p>']);
        $fremd   = $anderes->addMedia(UploadedFile::fake()->create('Fremd.pdf', 10))->toMediaCollection();

        $this->get(url('Steuergruppe/protocols/'.$protocol->id.'/edit'))
            ->assertOk()
            ->assertSee('name="dateien_entfernen[]"', false);

        $this->put(url('Steuergruppe/protocols/'.$protocol->id), [
            'protocol'          => '<p>Alt</p>',
            'dateien_entfernen' => [$weg->id, $fremd->id],
        ])->assertRedirect();

        $this->assertSame(['Behalten'], $protocol->fresh()->getMedia()->pluck('name')->all());
        $this->assertSame(['Fremd'], $anderes->fresh()->getMedia()->pluck('name')->all());
        $this->assertNotNull($behalten->fresh());
    }
}
