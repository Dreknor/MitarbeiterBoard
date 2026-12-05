<?php

namespace Tests\Feature\Themes;

use App\Models\Group;
use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\Share;
use App\Models\Theme;
use App\Models\Type;
use App\Models\User;
use App\Services\Meetings\MeetingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

/**
 * ThemePolicy (Gruppe oder Meeting-Teilnahme) und /image/{id} für Themen- und Protokolldateien:
 * fremde Gruppen bekommen 404 statt der Datei.
 */
class ThemenDateienZugriffTest extends TestCase
{
    private Group $gruppe;
    private Theme $thema;
    private User $mitglied;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Mail::fake();
        Notification::fake();

        $this->mitglied = User::factory()->create();
        $this->gruppe = Group::factory()->create(['name' => 'Steuergruppe', 'protected' => 1]);
        $this->gruppe->users()->attach($this->mitglied->id);
        $this->thema = Theme::factory()->create([
            'group_id'   => $this->gruppe->id,
            'creator_id' => $this->mitglied->id,
            'theme'      => 'Haushalt',
            'type_id'    => Type::factory()->create()->id,
        ]);
    }

    private function themenDatei(): Media
    {
        return $this->thema->addMedia(UploadedFile::fake()->create('Haushalt.pdf', 10, 'application/pdf'))->toMediaCollection();
    }

    private function protokollDatei(): Media
    {
        $protokoll = Protocol::create(['creator_id' => $this->mitglied->id, 'theme_id' => $this->thema->id, 'protocol' => '<p>x</p>']);

        return $protokoll->addMedia(UploadedFile::fake()->create('Anlage.pdf', 10, 'application/pdf'))->toMediaCollection();
    }

    /** @test */
    public function policy_erlaubt_gruppenmitglieder_und_meeting_teilnehmende(): void
    {
        $fremd = User::factory()->create();
        $gast  = User::factory()->create();

        $meeting = Meeting::factory()->free()->create(['creator_id' => $this->mitglied->id]);
        app(MeetingService::class)->syncParticipants($meeting, ['users' => [$gast->id]]);
        $meeting->themes()->attach($this->thema->id);

        $this->assertTrue($this->mitglied->can('view', $this->thema));
        $this->assertTrue($gast->fresh()->can('view', $this->thema));
        $this->assertFalse($fremd->can('view', $this->thema));

        $this->assertSame([$this->thema->id], Theme::sichtbarFuer($gast->fresh())->pluck('id')->all());
        $this->assertSame([], Theme::sichtbarFuer($fremd)->pluck('id')->all());
    }

    /** @test */
    public function freies_thema_nur_ueber_meeting_sichtbar(): void
    {
        $frei = Theme::factory()->create([
            'group_id' => null, 'creator_id' => $this->mitglied->id, 'theme' => 'Frei', 'type_id' => $this->thema->type_id,
        ]);

        $this->assertFalse($this->mitglied->can('view', $frei));

        $meeting = Meeting::factory()->free()->create(['creator_id' => $this->mitglied->id]);
        $meeting->themes()->attach($frei->id);

        $this->assertTrue($this->mitglied->can('view', $frei));
    }

    /** @test */
    public function gruppenmitglied_laedt_themen_und_protokolldateien(): void
    {
        $this->actingAs($this->mitglied);

        $this->get(url('image/'.$this->themenDatei()->id))->assertOk();
        $this->get(url('image/'.$this->protokollDatei()->id))->assertOk();
    }

    /** @test */
    public function fremde_person_bekommt_404(): void
    {
        $themenDatei = $this->themenDatei();
        $protokollDatei = $this->protokollDatei();

        $this->actingAs(User::factory()->create());

        $this->get(url('image/'.$themenDatei->id))->assertNotFound();
        $this->get(url('image/'.$protokollDatei->id))->assertNotFound();
    }

    /** @test */
    public function gaeste_nur_mit_aktiver_freigabe_und_nur_themendateien(): void
    {
        $themenDatei = $this->themenDatei();
        $protokollDatei = $this->protokollDatei();

        $this->get(url('image/'.$themenDatei->id))->assertNotFound();

        $share = Share::create(['uuid' => (string) Str::uuid(), 'theme_id' => $this->thema->id, 'creators_id' => $this->mitglied->id, 'readonly' => true]);

        $this->get(url('image/'.$themenDatei->id))->assertOk();
        $this->get(url('image/'.$protokollDatei->id))->assertNotFound();

        $share->forceFill(['activ_until' => now()->subDay()->format('Y-m-d')])->save();
        $this->get(url('image/'.$themenDatei->id))->assertNotFound();
    }

    /** @test */
    public function archivierte_dateien_auch_mit_unarchive_theme(): void
    {
        $datei = $this->themenDatei();
        $datei->setCustomProperty('archiviert', true)->save();

        $this->actingAsWithPermission('unarchive theme');
        $this->get(url('image/'.$datei->id))->assertOk();

        $nichtArchiviert = $this->themenDatei();
        $this->get(url('image/'.$nichtArchiviert->id))->assertNotFound();
    }
}
