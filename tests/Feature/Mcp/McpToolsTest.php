<?php

namespace Tests\Feature\Mcp;

use App\Models\Absence;
use App\Models\Ergebnisboard;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Mcp\McpProtokoll;
use App\Models\OxCalendar;
use App\Models\OxTermin;
use App\Models\personal\Holiday;
use App\Models\Post;
use App\Models\PostLesestatus;
use App\Models\Protocol;
use App\Models\Room;
use App\Models\Task;
use App\Models\Theme;
use App\Models\Type;
use App\Models\User;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Wiki\WikiService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Die MCP-Tools liefern nur, was die anfragende Person auch in der Weboberfläche sieht:
 * je Tool ein Gegenbeispiel mit einer zweiten Person ohne Zugriff.
 */
class McpToolsTest extends TestCase
{
    use McpTestHilfen;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->mcpAn();
    }

    private function gruppeMit(User ...$mitglieder): Group
    {
        $gruppe = Group::factory()->create(['protected' => 1]);
        foreach ($mitglieder as $user) {
            $gruppe->users()->attach($user->id);
        }

        return $gruppe;
    }

    private function thema(Group $gruppe, User $ersteller, string $titel = 'Haushalt'): Theme
    {
        return Theme::factory()->create([
            'group_id' => $gruppe->id,
            'creator_id' => $ersteller->id,
            'theme' => $titel,
            'type_id' => Type::factory()->create()->id,
            'completed' => 0,
            'memory' => 0,
        ]);
    }

    /** @test */
    public function tools_erscheinen_nur_mit_modulrecht(): void
    {
        $ohne = $this->mcpNutzer();
        $mit = $this->mcpNutzer('view wiki', 'view result boards', 'view calendar', 'view roomBooking', 'has holidays');

        $namenOhne = $this->mcpToolNamen($this->mcpToken($ohne));
        $namenMit = $this->mcpToolNamen($this->mcpToken($mit));

        foreach (['wiki_suchen', 'wiki_seite_lesen', 'boards_liste', 'board_lesen', 'termine', 'freie_raeume', 'mein_urlaub'] as $tool) {
            $this->assertNotContains($tool, $namenOhne, $tool);
            $this->assertContains($tool, $namenMit, $tool);
        }

        foreach (['wer_bin_ich', 'suche', 'nachrichten_liste', 'nachricht_lesen', 'meetings_liste', 'meeting_lesen', 'themen_liste',
            'thema_lesen', 'thema_dateien', 'datei_lesen', 'meine_aufgaben', 'meine_abwesenheiten'] as $tool) {
            $this->assertContains($tool, $namenOhne, $tool);
        }

        // Ohne Modulrecht auch nicht direkt aufrufbar
        $this->mcpTool($this->mcpToken($ohne), 'wiki_suchen', ['begriff' => 'Drucker'])->assertJsonPath('error.code', -32602);

        // Alle Tools sind als lesend markiert
        $tools = $this->mcpAnfrage($this->mcpToken($mit), 'tools/list')->json('result.tools');
        foreach ($tools as $tool) {
            $this->assertTrue($tool['annotations']['readOnlyHint'] ?? false, $tool['name']);
        }
    }

    /** @test */
    public function wiki_eingeschraenkte_seiten_nur_fuer_berechtigte(): void
    {
        $rolle = Role::findOrCreate('Leitung', 'web');
        $leitung = $this->mcpNutzer('view wiki');
        $leitung->assignRole($rolle);
        $andere = $this->mcpNutzer('view wiki');

        $wiki = app(WikiService::class);
        $offen = $wiki->anlegen($leitung, ['titel' => 'Zauberdrucker einrichten', 'inhalt' => '<p>Zauberdrucker im Lehrerzimmer</p>']);
        $geheim = $wiki->anlegen($leitung, ['titel' => 'Zauberdrucker Leitung', 'inhalt' => '<p>Geheimer Zauberdrucker</p>']);
        $wiki->einschraenken($geheim, [$rolle->id], []);

        $tokenLeitung = $this->mcpToken($leitung);
        $tokenAndere = $this->mcpToken($andere);

        $treffer = $this->mcpErgebnis($this->mcpTool($tokenLeitung, 'wiki_suchen', ['begriff' => 'Zauberdrucker']))['treffer'];
        $this->assertEqualsCanonicalizing([$offen->id, $geheim->id], array_column($treffer, 'id'));

        $treffer = $this->mcpErgebnis($this->mcpTool($tokenAndere, 'wiki_suchen', ['begriff' => 'Zauberdrucker']))['treffer'];
        $this->assertSame([$offen->id], array_column($treffer, 'id'));

        $seite = $this->mcpErgebnis($this->mcpTool($tokenLeitung, 'wiki_seite_lesen', ['id' => $geheim->id]));
        $this->assertStringContainsString('Geheimer Zauberdrucker', $seite['inhalt']);

        $this->assertSame('Nicht gefunden oder kein Zugriff.', $this->mcpFehlertext($this->mcpTool($tokenAndere, 'wiki_seite_lesen', ['id' => $geheim->id])));
        $this->assertSame('Nicht gefunden oder kein Zugriff.', $this->mcpFehlertext($this->mcpTool($tokenAndere, 'wiki_seite_lesen', ['slug' => $geheim->slug])));
        $this->assertSame('Nicht gefunden oder kein Zugriff.', $this->mcpFehlertext($this->mcpTool($tokenAndere, 'wiki_seite_lesen', ['id' => 999999])));

        // id als Zeichenkette wird nicht angenommen
        $this->assertStringStartsWith('Ungültige Parameter', $this->mcpFehlertext($this->mcpTool($tokenLeitung, 'wiki_seite_lesen', ['id' => (string) $offen->id])));
    }

    /** @test */
    public function nachrichten_nur_aus_eigenen_gruppen_und_ohne_gelesen_markierung(): void
    {
        $mitglied = $this->mcpNutzer();
        $fremd = $this->mcpNutzer();
        $gruppe = $this->gruppeMit($mitglied);

        $post = Post::factory()->create(['header' => 'Elternabend', 'text' => '<p>Bitte <b>alle</b> kommen</p>', 'released' => true, 'archived' => false]);
        $post->groups()->attach($gruppe->id);
        $entwurf = Post::factory()->create(['header' => 'Entwurf', 'released' => false]);
        $entwurf->groups()->attach($gruppe->id);

        $tokenMitglied = $this->mcpToken($mitglied);
        $tokenFremd = $this->mcpToken($fremd);

        $liste = $this->mcpErgebnis($this->mcpTool($tokenMitglied, 'nachrichten_liste'))['nachrichten'];
        $this->assertSame([$post->id], array_column($liste, 'id'));
        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($tokenFremd, 'nachrichten_liste'))['nachrichten']);

        $nachricht = $this->mcpErgebnis($this->mcpTool($tokenMitglied, 'nachricht_lesen', ['id' => $post->id]));
        $this->assertSame('Bitte alle kommen', $nachricht['inhalt']);
        $this->assertFalse($nachricht['gelesen']);
        $this->assertSame(0, PostLesestatus::count());

        $this->mcpFehlertext($this->mcpTool($tokenFremd, 'nachricht_lesen', ['id' => $post->id]));
        $this->mcpFehlertext($this->mcpTool($tokenMitglied, 'nachricht_lesen', ['id' => $entwurf->id]));
    }

    /** @test */
    public function meetings_und_themen_nur_fuer_gruppe_oder_teilnehmende(): void
    {
        $mitglied = $this->mcpNutzer();
        $fremd = $this->mcpNutzer();
        $gruppe = $this->gruppeMit($mitglied);
        $thema = $this->thema($gruppe, $mitglied);
        Protocol::create(['creator_id' => $mitglied->id, 'theme_id' => $thema->id, 'protocol' => '<p>Beschluss: neue Tafeln</p>']);

        $meeting = Meeting::factory()->create(['group_id' => $gruppe->id, 'creator_id' => $mitglied->id, 'date' => now()->addDay()->toDateString(), 'title' => 'Dienstberatung']);
        $meeting->themes()->attach($thema->id);

        $tokenMitglied = $this->mcpToken($mitglied);
        $tokenFremd = $this->mcpToken($fremd);

        $this->assertSame([$meeting->id], array_column($this->mcpErgebnis($this->mcpTool($tokenMitglied, 'meetings_liste'))['meetings'], 'id'));
        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($tokenFremd, 'meetings_liste'))['meetings']);

        $detail = $this->mcpErgebnis($this->mcpTool($tokenMitglied, 'meeting_lesen', ['id' => $meeting->id]));
        $this->assertSame([$thema->id], array_column($detail['tagesordnung'], 'thema_id'));
        $this->mcpFehlertext($this->mcpTool($tokenFremd, 'meeting_lesen', ['id' => $meeting->id]));

        $this->assertSame([$thema->id], array_column($this->mcpErgebnis($this->mcpTool($tokenMitglied, 'themen_liste'))['themen'], 'id'));
        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($tokenFremd, 'themen_liste'))['themen']);
        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($tokenFremd, 'themen_liste', ['gruppe_id' => $gruppe->id]))['themen']);

        $thema1 = $this->mcpErgebnis($this->mcpTool($tokenMitglied, 'thema_lesen', ['id' => $thema->id]));
        $this->assertSame('Beschluss: neue Tafeln', $thema1['protokolle'][0]['inhalt']);
        $this->assertSame($mitglied->name, $thema1['protokolle'][0]['von']);
        $this->mcpFehlertext($this->mcpTool($tokenFremd, 'thema_lesen', ['id' => $thema->id]));

        // Eingeladene Person einer anderen Gruppe sieht das Meeting und das Thema der Tagesordnung
        $gast = $this->mcpNutzer();
        $meeting->participants()->create(['participant_type' => User::class, 'participant_id' => $gast->id]);
        $tokenGast = $this->mcpToken($gast);
        $this->mcpErgebnis($this->mcpTool($tokenGast, 'meeting_lesen', ['id' => $meeting->id]));
        $this->mcpErgebnis($this->mcpTool($tokenGast, 'thema_lesen', ['id' => $thema->id]));
    }

    /** @test */
    public function dateien_eines_themas_nur_mit_zugriff_und_nur_zum_thema(): void
    {
        $mitglied = $this->mcpNutzer();
        $fremd = $this->mcpNutzer();
        $gruppe = $this->gruppeMit($mitglied);
        $thema = $this->thema($gruppe, $mitglied);
        $anderesThema = $this->thema($gruppe, $mitglied, 'Anderes');

        $notiz = $thema->addMedia(UploadedFile::fake()->createWithContent('notiz.txt', "Raum 12 ist frei"))->toMediaCollection();
        $bild = $thema->addMedia(UploadedFile::fake()->image('foto.png', 10, 10))->toMediaCollection();
        $archiviert = $thema->addMedia(UploadedFile::fake()->createWithContent('alt.txt', 'alt'))->withCustomProperties(['archiviert' => true])->toMediaCollection();
        $programm = $thema->addMedia(UploadedFile::fake()->createWithContent('tool.exe', 'MZ'))->toMediaCollection();
        $protokoll = Protocol::create(['creator_id' => $mitglied->id, 'theme_id' => $thema->id, 'protocol' => '<p>x</p>']);
        $anlage = $protokoll->addMedia(UploadedFile::fake()->createWithContent('anlage.csv', "a;b\n1;2"))->toMediaCollection();
        $fremdeDatei = $anderesThema->addMedia(UploadedFile::fake()->createWithContent('fremd.txt', 'fremd'))->toMediaCollection();

        $token = $this->mcpToken($mitglied);
        $tokenFremd = $this->mcpToken($fremd);

        $liste = $this->mcpErgebnis($this->mcpTool($token, 'thema_dateien', ['thema_id' => $thema->id]))['dateien'];
        $this->assertEqualsCanonicalizing([$notiz->id, $bild->id, $programm->id, $anlage->id], array_column($liste, 'datei_id'));
        $this->assertNotContains($archiviert->id, array_column($liste, 'datei_id'));
        $this->assertArrayNotHasKey('url', $liste[0]);

        $text = $this->mcpErgebnis($this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $notiz->id]));
        $this->assertSame('Raum 12 ist frei', $text['inhalt']);
        $this->assertSame("a;b\n1;2", $this->mcpErgebnis($this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $anlage->id]))['inhalt']);

        // Bild als Inhalt
        $antwort = $this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $bild->id])->assertOk();
        $this->assertContains('image', array_column($antwort->json('result.content'), 'type'));

        // Nicht erlaubter Typ: kein Inhalt
        $exe = $this->mcpErgebnis($this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $programm->id]));
        $this->assertArrayNotHasKey('inhalt', $exe);
        $this->assertFalse($exe['lesbar']);

        // Archivierte Datei, Datei eines anderen Themas, fremde Person: nicht gefunden
        $this->mcpFehlertext($this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $archiviert->id]));
        $this->mcpFehlertext($this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $fremdeDatei->id]));
        $this->mcpFehlertext($this->mcpTool($tokenFremd, 'thema_dateien', ['thema_id' => $thema->id]));
        $this->mcpFehlertext($this->mcpTool($tokenFremd, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $notiz->id]));

        // Protokoll mit Dateimetadaten, ohne Inhalt
        $eintrag = McpProtokoll::where('tool', 'datei_lesen')->where('status', 'ok')->latest('id')->first();
        $this->assertSame($programm->id, $eintrag->datei['media_id']);
        $this->assertStringNotContainsString('Raum 12', json_encode(McpProtokoll::all()->toArray()));
    }

    /** @test */
    public function pdf_als_text_und_als_datei(): void
    {
        $mitglied = $this->mcpNutzer();
        $thema = $this->thema($this->gruppeMit($mitglied), $mitglied);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Haushaltsplan 2027</p>')->output();
        $datei = $thema->addMedia(UploadedFile::fake()->createWithContent('plan.pdf', $pdf))->toMediaCollection();
        $token = $this->mcpToken($mitglied);

        $text = $this->mcpErgebnis($this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $datei->id]));
        $this->assertStringContainsString('Haushaltsplan 2027', $text['inhalt']);

        $antwort = $this->mcpTool($token, 'datei_lesen', ['thema_id' => $thema->id, 'datei_id' => $datei->id, 'format' => 'datei'])->assertOk();
        $ressource = collect($antwort->json('result.content'))->firstWhere('type', 'resource');
        $this->assertSame('application/pdf', $ressource['resource']['mimeType']);
        $this->assertSame($pdf, base64_decode($ressource['resource']['blob']));
        $this->assertStringStartsWith('mitarbeiterboard://', $ressource['resource']['uri']);
    }

    /** @test */
    public function aufgaben_urlaub_und_abwesenheiten_nur_eigene(): void
    {
        $ich = $this->mcpNutzer('has holidays');
        $andere = $this->mcpNutzer('has holidays');

        $meine = Task::factory()->create(['task' => 'Elternbrief', 'taskable_type' => User::class, 'taskable_id' => $ich->id]);
        Task::factory()->create(['task' => 'Fremd', 'taskable_type' => User::class, 'taskable_id' => $andere->id]);

        $jahr = now()->year;
        $meinUrlaub = Holiday::factory()->create(['employe_id' => $ich->id, 'start_date' => "$jahr-07-01", 'end_date' => "$jahr-07-03"]);
        Holiday::factory()->create(['employe_id' => $andere->id, 'start_date' => "$jahr-07-01", 'end_date' => "$jahr-07-03"]);
        $meineAbwesenheit = Absence::factory()->create(['users_id' => $ich->id, 'reason' => 'Fortbildung', 'start' => "$jahr-03-02", 'end' => "$jahr-03-02"]);
        Absence::factory()->create(['users_id' => $andere->id, 'reason' => 'krank', 'start' => "$jahr-03-02", 'end' => "$jahr-03-02"]);

        $token = $this->mcpToken($ich);

        $this->assertSame([$meine->id], array_column($this->mcpErgebnis($this->mcpTool($token, 'meine_aufgaben'))['aufgaben'], 'id'));

        $urlaub = $this->mcpErgebnis($this->mcpTool($token, 'mein_urlaub', ['jahr' => $jahr]));
        $this->assertSame([$meinUrlaub->id], array_column($urlaub['antraege'], 'id'));
        $this->assertArrayHasKey('rest', $urlaub['konto']);

        $abw = $this->mcpErgebnis($this->mcpTool($token, 'meine_abwesenheiten', ['jahr' => $jahr]));
        $this->assertSame([$meineAbwesenheit->id], array_column($abw['abwesenheiten'], 'id'));

        // Kein Parameter für eine andere Person
        $this->assertStringStartsWith('Ungültige Parameter', $this->mcpFehlertext($this->mcpTool($token, 'mein_urlaub', ['user_id' => $andere->id])));
    }

    /** @test */
    public function termine_nur_aus_sichtbaren_kalendern(): void
    {
        $mitglied = $this->mcpNutzer('view calendar');
        $fremd = $this->mcpNutzer('view calendar');
        $gruppe = $this->gruppeMit($mitglied);

        $kalender = OxCalendar::factory()->create(['name' => 'Steuergruppe']);
        $kalender->groups()->attach($gruppe->id, ['schreibbar' => false]);
        $beginn = now()->addDays(2)->setTime(10, 0);
        $termin = OxTermin::factory()->create(['ox_calendar_id' => $kalender->id, 'titel' => 'Klausur', 'beginn' => $beginn, 'ende' => $beginn->copy()->addHour()]);

        $parameter = ['von' => now()->toDateString(), 'bis' => now()->addDays(10)->toDateString()];

        $termine = $this->mcpErgebnis($this->mcpTool($this->mcpToken($mitglied), 'termine', $parameter))['termine'];
        $this->assertSame([$termin->id], array_column($termine, 'termin_id'));
        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($this->mcpToken($fremd), 'termine', $parameter))['termine']);

        $zuLang = ['von' => now()->toDateString(), 'bis' => now()->addDays(100)->toDateString()];
        $this->assertStringStartsWith('Ungültige Parameter', $this->mcpFehlertext($this->mcpTool($this->mcpToken($mitglied), 'termine', $zuLang)));
    }

    /** @test */
    public function freie_raeume_und_boards(): void
    {
        $ich = $this->mcpNutzer('view roomBooking', 'view result boards');
        $andere = $this->mcpNutzer('view result boards');
        $raum = Room::factory()->create(['name' => 'Aula', 'bookable' => true]);

        $token = $this->mcpToken($ich);
        $frei = $this->mcpErgebnis($this->mcpTool($token, 'freie_raeume', ['datum' => now()->addDay()->toDateString(), 'von' => '08:00', 'bis' => '09:30']));
        $this->assertSame([$raum->id], array_column($frei['frei'], 'raum_id'));
        $this->assertStringStartsWith('Ungültige Parameter', $this->mcpFehlertext($this->mcpTool($token, 'freie_raeume', ['datum' => now()->toDateString(), 'von' => '10:00', 'bis' => '09:00'])));

        $board = Ergebnisboard::factory()->create(['created_by' => $ich->id, 'titel' => 'Schulentwicklung']);

        $this->assertSame([$board->id], array_column($this->mcpErgebnis($this->mcpTool($token, 'boards_liste'))['boards'], 'id'));
        $this->assertSame('Schulentwicklung', $this->mcpErgebnis($this->mcpTool($token, 'board_lesen', ['id' => $board->id]))['titel']);

        $tokenAndere = $this->mcpToken($andere);
        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($tokenAndere, 'boards_liste'))['boards']);
        $this->mcpFehlertext($this->mcpTool($tokenAndere, 'board_lesen', ['id' => $board->id]));
    }

    /** @test */
    public function suche_liefert_nur_sichtbares_und_respektiert_abgeschaltete_tools(): void
    {
        $mitglied = $this->mcpNutzer();
        $fremd = $this->mcpNutzer();
        $gruppe = $this->gruppeMit($mitglied);
        $post = Post::factory()->create(['header' => 'Zirkusprojekt Woche', 'released' => true]);
        $post->groups()->attach($gruppe->id);

        $abschnitte = $this->mcpErgebnis($this->mcpTool($this->mcpToken($mitglied), 'suche', ['begriff' => 'Zirkusprojekt']))['abschnitte'];
        $this->assertSame('nachricht_lesen', $abschnitte[0]['lesen_mit']);
        $this->assertSame([$post->id], array_column($abschnitte[0]['treffer'], 'id'));

        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($this->mcpToken($fremd), 'suche', ['begriff' => 'Zirkusprojekt']))['abschnitte']);

        app(McpEinstellungen::class)->speichern('mcp_tools_deaktiviert', json_encode(['nachricht_lesen']));
        $this->assertSame([], $this->mcpErgebnis($this->mcpTool($this->mcpToken($mitglied), 'suche', ['begriff' => 'Zirkusprojekt']))['abschnitte']);

        $eintrag = McpProtokoll::where('tool', 'suche')->where('user_id', $mitglied->id)->first();
        $this->assertSame([$post->id], $eintrag->ergebnis['nachricht']);
    }
}
