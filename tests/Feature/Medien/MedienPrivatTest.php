<?php

namespace Tests\Feature\Medien;

use App\Models\ErgebnisKarte;
use App\Models\Inventory\Items;
use App\Models\personal\Employment;
use App\Models\RecurringTheme;
use App\Models\Theme;
use App\Models\Type;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * /image/{id} liefert nur mit Regel je Modell aus (sonst 404), und hochgeladene Dateien liegen
 * auf der privaten Disk „medien“ – der Altbestand zieht per medien:privat-umziehen dorthin um.
 */
class MedienPrivatTest extends TestCase
{
    /** Media-Datensatz mit Datei, ohne das Modell anzulegen (Prüfung nutzt nur Typ, ID und Sammlung). */
    private function media(string $typ, int $modelId, string $sammlung = 'default', string $disk = 'medien', string $inhalt = 'Inhalt'): Media
    {
        $media = Media::create([
            'model_type' => $typ,
            'model_id' => $modelId,
            'uuid' => (string) Str::uuid(),
            'collection_name' => $sammlung,
            'name' => 'datei',
            'file_name' => 'datei.pdf',
            'mime_type' => 'application/pdf',
            'disk' => $disk,
            'conversions_disk' => $disk,
            'size' => strlen($inhalt),
            'manipulations' => [],
            'custom_properties' => [],
            'generated_conversions' => [],
            'responsive_images' => [],
        ]);
        Storage::disk($disk)->put($media->id.'/datei.pdf', $inhalt);

        return $media;
    }

    private function mitRecht(string ...$rechte): User
    {
        $user = User::factory()->create();
        foreach ($rechte as $recht) {
            Permission::findOrCreate($recht, 'web');
        }
        $user->givePermissionTo($rechte);

        return $user;
    }

    /** @test */
    public function image_route_prueft_je_modell_und_verweigert_unbekannte_typen(): void
    {
        $person = User::factory()->create();
        $fremd = User::factory()->create();
        $vertrag = Employment::factory()->create(['employe_id' => $person->id]);
        $vertragsDatei = $this->media(Employment::class, $vertrag->id, 'contract');

        $this->get('/image/'.$vertragsDatei->id)->assertNotFound();
        $this->actingAs($fremd)->get('/image/'.$vertragsDatei->id)->assertNotFound();
        $this->actingAs($person)->get('/image/'.$vertragsDatei->id)->assertOk();
        $this->actingAs($this->mitRecht('edit contracts'))->get('/image/'.$vertragsDatei->id)->assertOk();

        // Profilbild für alle Angemeldeten, andere Sammlungen fremder Personen nicht
        $profil = $this->media(User::class, $person->id, 'profile');
        $privat = $this->media(User::class, $person->id, 'dokumente');
        $this->actingAs($fremd)->get('/image/'.$profil->id)->assertOk();
        $this->actingAs($fremd)->get('/image/'.$privat->id)->assertNotFound();
        $this->actingAs($person)->get('/image/'.$privat->id)->assertOk();

        // Inventar: Foto ja, Rechnung nur mit Inventarrecht
        $foto = $this->media(Items::class, 1);
        $rechnung = $this->media(Items::class, 1, 'invoice');
        $this->actingAs($fremd)->get('/image/'.$foto->id)->assertOk();
        $this->actingAs($fremd)->get('/image/'.$rechnung->id)->assertNotFound();
        $this->actingAs($this->mitRecht('edit inventar'))->get('/image/'.$rechnung->id)->assertOk();

        // Wiederkehrende Themen nur für die Verwaltung
        $vorlage = $this->media(RecurringTheme::class, 1);
        $this->actingAs($fremd)->get('/image/'.$vorlage->id)->assertNotFound();
        $this->actingAs($this->mitRecht('manage recurring themes'))->get('/image/'.$vorlage->id)->assertOk();

        // Board-Karten und unbekannte Typen nie über /image
        $this->actingAs($fremd)->get('/image/'.$this->media(ErgebnisKarte::class, 1)->id)->assertNotFound();
        $this->actingAs($fremd)->get('/image/'.$this->media('App\\Models\\Unbekannt', 1)->id)->assertNotFound();
    }

    /** @test */
    public function neue_uploads_landen_auf_der_privaten_disk(): void
    {
        $user = User::factory()->create();
        $gruppe = Group::factory()->create();
        $thema = Theme::factory()->create(['group_id' => $gruppe->id, 'creator_id' => $user->id, 'type_id' => Type::factory()->create()->id]);

        $media = $thema->addMedia(UploadedFile::fake()->create('plan.pdf', 5, 'application/pdf'))->toMediaCollection();

        $this->assertSame('medien', $media->disk);
        $this->assertStringStartsWith(Storage::disk('medien')->path(''), $media->getPath());
    }

    /** @test */
    public function umzug_verschiebt_altbestand_wiederholbar(): void
    {
        Storage::fake('public');
        $person = User::factory()->create();
        $alt = $this->media(User::class, $person->id, 'profile', 'public', 'Bilddaten');
        Storage::disk('public')->put($alt->id.'/conversions/klein.jpg', 'klein');
        $ohneDatei = $this->media(User::class, $person->id, 'profile', 'public');
        Storage::disk('public')->deleteDirectory((string) $ohneDatei->id);
        $schonDa = $this->media(User::class, $person->id, 'profile', 'medien');
        // Halb verschobener Rest aus einem abgebrochenen Lauf: Ordner liegt schon privat, DB zeigt noch auf public
        $halb = $this->media(User::class, $person->id, 'profile', 'medien', 'halb');
        $halb->update(['disk' => 'public', 'conversions_disk' => 'public']);

        $this->artisan('medien:privat-umziehen', ['--dry-run' => true])->assertExitCode(0);
        $this->assertSame('public', $alt->fresh()->disk);
        Storage::disk('public')->assertExists($alt->id.'/datei.pdf');

        $this->artisan('medien:privat-umziehen', ['--automatisch' => true])->assertExitCode(0);

        foreach ([$alt, $ohneDatei, $schonDa, $halb] as $media) {
            $this->assertSame('medien', $media->fresh()->disk);
            $this->assertSame('medien', $media->fresh()->conversions_disk);
        }
        Storage::disk('public')->assertMissing($alt->id.'/datei.pdf');
        $this->assertSame('Bilddaten', Storage::disk('medien')->get($alt->id.'/datei.pdf'));
        $this->assertSame('klein', Storage::disk('medien')->get($alt->id.'/conversions/klein.jpg'));
        $this->assertSame('halb', Storage::disk('medien')->get($halb->id.'/datei.pdf'));

        // Auslieferung funktioniert danach über die private Disk
        $this->actingAs($person)->get('/image/'.$alt->id)->assertOk();

        // Zweiter Lauf: nichts mehr zu tun
        $this->artisan('medien:privat-umziehen', ['--automatisch' => true])
            ->expectsOutputToContain('nichts zu tun')
            ->assertExitCode(0);
    }

    /** @test */
    public function updater_fuehrt_den_umzug_aus(): void
    {
        $this->assertContains(['medien:privat-umziehen', '--automatisch'], config('updater.artisan_commands'));
        $this->assertSame('medien', config('media-library.disk_name'));
        $this->assertSame('private', config('filesystems.disks.medien.visibility'));
    }
}
