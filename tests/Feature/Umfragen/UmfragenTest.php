<?php

namespace Tests\Feature\Umfragen;

use App\Models\Group;
use App\Models\Meeting;
use App\Models\Theme;
use App\Models\Umfragen\Umfrage;
use App\Models\Umfragen\UmfrageAntwort;
use App\Models\Umfragen\UmfrageFrage;
use App\Models\User;
use App\Notifications\UmfrageErinnerung;
use App\Notifications\UmfrageGestartet;
use App\Services\Meetings\MeetingService;
use App\Services\Umfragen\UmfrageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UmfragenTest extends TestCase
{
    private Group $group;
    private Theme $theme;
    private User $ich;
    private User $anna;
    private User $ben;
    private User $cara;
    private User $fremd;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->ich = $this->actingAsWithPermission();
        $this->ich->update(['name' => 'Ida Ersteller']);
        $this->anna = User::factory()->create(['name' => 'Anna Schmidt']);
        $this->ben = User::factory()->create(['name' => 'Ben Müller']);
        $this->cara = User::factory()->create(['name' => 'Cara Weiß']);
        $this->fremd = User::factory()->create(['name' => 'Fritz Fremd']);

        $this->group = Group::factory()->create(['name' => 'Steuergruppe', 'protected' => true]);
        $this->group->users()->attach([$this->ich->id, $this->anna->id, $this->ben->id, $this->cara->id]);

        $this->theme = Theme::factory()->create(['group_id' => $this->group->id, 'creator_id' => $this->ich->id, 'theme' => 'Schulfest']);
    }

    private function daten(array $extra = []): array
    {
        return array_merge([
            'titel' => 'Termin Schulfest',
            'beschreibung' => 'Bitte abstimmen',
            'anonym' => false,
            'namen_sichtbar' => Umfrage::NAMEN_ALLE,
            'ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_NACH_ANTWORT,
            'start_at' => null,
            'ende_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'fragen' => [
                ['typ' => 'einfach', 'text' => 'Welcher Tag?', 'pflicht' => true, 'sonstiges' => true, 'optionen' => [['text' => 'Freitag'], ['text' => 'Samstag']]],
                ['typ' => 'mehrfach', 'text' => 'Was bringst du mit?', 'optionen' => [['text' => 'Kuchen'], ['text' => 'Salat'], ['text' => 'Getränke']]],
                ['typ' => 'text', 'text' => 'Anmerkungen'],
                ['typ' => 'skala', 'text' => 'Wie wichtig?', 'skala_min' => 'unwichtig', 'skala_max' => 'sehr wichtig'],
                ['typ' => 'janein', 'text' => 'Mit Eltern?'],
            ],
        ], $extra);
    }

    private function anlegen(array $extra = [], ?User $als = null): Umfrage
    {
        $this->actingAs($als ?? $this->ich)
            ->postJson(route('umfragen.store', $this->theme), $this->daten($extra))
            ->assertCreated();

        return Umfrage::latest('id')->firstOrFail();
    }

    /** @return array<int, mixed> antworten-Array für die erste Beispiel-Umfrage */
    private function antwort(Umfrage $u, int $tag = 0, array $mitbringen = [0], ?string $text = null, int $skala = 4, int $janein = 0): array
    {
        $f = $u->fragen()->with('optionen')->get()->values();

        return [
            $f[0]->id => $f[0]->optionen[$tag]->id,
            $f[1]->id => array_map(fn ($i) => $f[1]->optionen[$i]->id, $mitbringen),
            $f[2]->id => $text,
            $f[3]->id => $skala,
            $f[4]->id => $f[4]->optionen[$janein]->id,
        ];
    }

    private function teilnehmen(Umfrage $u, User $user, array $antworten, array $sonstiges = [])
    {
        return $this->actingAs($user)->post(route('umfragen.antworten', $u), ['antworten' => $antworten, 'sonstiges' => $sonstiges]);
    }

    /** @test */
    public function gruppenmitglied_legt_umfrage_an_und_alle_anderen_werden_benachrichtigt(): void
    {
        $u = $this->anlegen();

        $this->assertSame(5, $u->fragen()->count());
        $this->assertSame(['Ja', 'Nein', 'Enthaltung'], $u->fragen()->where('typ', 'janein')->first()->optionen->pluck('text')->all());
        $this->assertTrue($u->laeuft());
        $this->assertNotNull($u->start_gemeldet_at);

        Notification::assertSentTo([$this->anna, $this->ben, $this->cara], UmfrageGestartet::class);
        Notification::assertNotSentTo($this->ich, UmfrageGestartet::class);
        Notification::assertNotSentTo($this->fremd, UmfrageGestartet::class);

        $this->get(url($this->group->name.'/themes/'.$this->theme->id))
            ->assertOk()
            ->assertSee('Termin Schulfest')
            ->assertSee('0 von 4 teilgenommen');
    }

    /** @test */
    public function nicht_mitglieder_duerfen_weder_anlegen_noch_sehen_noch_antworten(): void
    {
        $this->actingAs($this->fremd)->get(route('umfragen.create', $this->theme))->assertForbidden();
        $this->actingAs($this->fremd)->postJson(route('umfragen.store', $this->theme), $this->daten())->assertForbidden();

        $u = $this->anlegen();
        $this->actingAs($this->fremd)->get(route('umfragen.show', $u))->assertForbidden();
        $this->teilnehmen($u, $this->fremd, $this->antwort($u))->assertForbidden();
        $this->assertSame(0, DB::table('umfrage_teilnahmen')->count());
    }

    /** @test */
    public function abgeschlossenes_thema_erlaubt_keine_neue_umfrage(): void
    {
        $this->theme->update(['completed' => 1]);
        $this->postJson(route('umfragen.store', $this->theme), $this->daten())->assertForbidden();
    }

    /** @test */
    public function anonyme_antworten_sind_keiner_person_zuzuordnen(): void
    {
        $u = $this->anlegen(['anonym' => true, 'ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_SOFORT]);
        $this->assertSame(Umfrage::NAMEN_ERSTELLER, $u->namen_sichtbar);
        $this->assertSame(Umfrage::ERGEBNISSE_NACH_ENDE, $u->ergebnisse_sichtbar, 'Anonym immer erst nach dem Ende');

        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0, [0, 2], 'Geheimer Gedanke'))->assertSessionHas('type', 'success');
        $this->teilnehmen($u, $this->ben, $this->antwort($u, 1, [1], 'Noch ein Gedanke'))->assertSessionHas('type', 'success');

        // Während der Laufzeit: keine Antwortzeilen, nur ein verschlüsselter Puffer (eine Zeile)
        $this->assertSame(0, UmfrageAntwort::count());
        $puffer = DB::table('umfrage_puffer')->get();
        $this->assertCount(1, $puffer);
        $this->assertStringNotContainsString('Geheimer Gedanke', $puffer[0]->daten);

        $teilnahme = DB::table('umfrage_teilnahmen')->where('umfrage_id', $u->id)->where('user_id', $this->anna->id)->first();
        $this->assertNull($teilnahme->beantwortet_at, 'Keine Uhrzeit bei anonymer Teilnahme');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4/', $teilnahme->id, 'Teilnahmen mit zufälliger ID statt laufender Nummer');

        // Nicht änderbar, kein zweites Mal – und die Eingaben landen nicht in der Sitzung
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 1, [0], 'Zweitversuch'))->assertSessionHasErrors('umfrage')->assertSessionMissing('_old_input');
        $this->assertSame(2, DB::table('umfrage_teilnahmen')->count());
        $f = $u->fragen()->first();
        $this->teilnehmen($u, $this->cara, [$f->id => '__sonstiges'], [$f->id => str_repeat('GEHEIM', 100)])
            ->assertSessionHasErrors()->assertSessionMissing('_old_input');
        $this->actingAs($this->anna)->get(route('umfragen.show', ['umfrage' => $u, 'aendern' => 1]))
            ->assertOk()->assertDontSee('Änderung speichern');

        // Nach dem Ende: gemeinsam ausgewertet, ohne Person, UUID v4, ohne Zeitstempel
        $this->actingAs($this->ich)->post(route('umfragen.beenden', $u));
        app(UmfrageService::class)->pufferAuswerten($u->fresh());
        $this->assertSame(0, DB::table('umfrage_puffer')->count());
        $this->assertSame(2, $u->fresh()->ausgewertet);
        $this->assertSame(0, UmfrageAntwort::whereNotNull('user_id')->count());
        $this->assertGreaterThan(0, UmfrageAntwort::count());
        foreach (UmfrageAntwort::all() as $a) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $a->id);
        }
        $this->assertFalse(\Schema::hasColumn('umfrage_antworten', 'created_at'));
    }

    /** @test */
    public function anonyme_ergebnisse_erst_nach_dem_ende_ab_drei_fremden_antworten_und_nie_mit_namen(): void
    {
        $u = $this->anlegen(['anonym' => true]);
        $service = app(UmfrageService::class);

        // Ersteller:in antwortet selbst – zählt für die Mindestzahl nicht
        $this->teilnehmen($u, $this->ich, $this->antwort($u, 1, [1], 'Text von Ida'));
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0, [0], 'Text von Anna'));
        $this->teilnehmen($u, $this->ben, $this->antwort($u, 1, [1], 'Text von Ben'));

        // Läuft noch: niemand sieht Ergebnisse, auch nicht die erstellende Person
        $this->assertNull($service->ergebnisse($u->fresh(), $this->ich));
        $this->actingAs($this->ich)->get(route('umfragen.show', $u))
            ->assertOk()->assertSee('erst nach dem Ende')->assertDontSee('Text von Anna');
        $this->actingAs($this->ich)->get(route('umfragen.export', [$u, 'xlsx']))->assertForbidden();

        // Beendet, aber nur 2 fremde Antworten → weiterhin gesperrt
        $this->post(route('umfragen.beenden', $u));
        $this->assertNull($service->ergebnisse($u->fresh(), $this->ich));
        $this->get(route('umfragen.show', $u))->assertSee('ohne die der erstellenden Person');

        // Neue Umfrage mit 3 fremden Antworten
        $v = $this->anlegen(['anonym' => true, 'titel' => 'Zweite']);
        $this->teilnehmen($v, $this->anna, $this->antwort($v, 0, [0], 'Text von Anna'));
        $this->teilnehmen($v, $this->ben, $this->antwort($v, 1, [1], 'Text von Ben'));
        $this->teilnehmen($v, $this->cara, $this->antwort($v, 0, [2], 'Text von Cara'));
        $this->assertNull($service->ergebnisse($v->fresh(), $this->ich));
        $this->actingAs($this->ich)->post(route('umfragen.beenden', $v));

        $ergebnis = $service->ergebnisse($v->fresh(), $this->ich);
        $this->assertSame(3, $ergebnis['teilnahmen']);
        $this->assertFalse($ergebnis['namen']);
        $this->assertSame([2, 1, 0], array_column($ergebnis['fragen'][0]['optionen'], 'anzahl'));
        $this->assertNull($ergebnis['fragen'][0]['optionen'][0]['namen']);
        $this->assertEqualsCanonicalizing(['Text von Anna', 'Text von Ben', 'Text von Cara'], array_column($ergebnis['fragen'][2]['texte'], 'text'));
        $this->assertSame([null, null, null], array_column($ergebnis['fragen'][2]['texte'], 'name'));
        $this->assertNotNull($service->ergebnisse($v->fresh(), $this->anna), 'Teilnehmende sehen nach dem Ende');

        // Fehlende werden bei anonymen Umfragen nie namentlich angezeigt
        $this->assertNull($service->fehlendeFuer($this->ich, $v->fresh()));

        $this->actingAs($this->ich)->get(route('umfragen.show', $v))
            ->assertOk()->assertSee('Text von Cara')->assertDontSee('Anna Schmidt');
    }

    /** @test */
    public function zeitsteuerung_wertet_beendete_anonyme_umfragen_aus(): void
    {
        $u = $this->anlegen(['anonym' => true, 'ende_at' => now()->addHours(2)->format('Y-m-d\TH:i')]);
        foreach ([$this->anna, $this->ben, $this->cara] as $p) {
            $this->teilnehmen($u, $p, $this->antwort($u));
        }
        app(UmfrageService::class)->faelligeBenachrichtigungen();
        $this->assertSame(0, UmfrageAntwort::count(), 'Vor dem Ende nichts ausgewertet');

        $this->travel(3)->hours();
        app(UmfrageService::class)->faelligeBenachrichtigungen();
        $this->assertSame(12, UmfrageAntwort::count()); // 3 × 4 (Freitext leer)
        $this->assertSame(0, DB::table('umfrage_puffer')->count());
    }

    /** @test */
    public function namentlich_mit_namen_fuer_alle_und_antwort_aenderbar(): void
    {
        $u = $this->anlegen();

        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0))->assertSessionHas('type', 'success');
        $this->assertNotNull(DB::table('umfrage_teilnahmen')->where('user_id', $this->anna->id)->value('beantwortet_at'));

        // Ben sieht vor seiner Antwort nichts, danach mit Namen
        $this->actingAs($this->ben)->get(route('umfragen.show', $u))->assertSee('nach Ihrer Antwort')->assertDontSee('Anna Schmidt');
        $this->teilnehmen($u, $this->ben, $this->antwort($u, 1));
        $this->actingAs($this->ben)->get(route('umfragen.show', $u))->assertSee('Anna Schmidt');

        // Anna ändert ihre Antwort
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 1))->assertSessionHas('Meldung', 'Ihre Antwort wurde geändert.');
        $erg = app(UmfrageService::class)->ergebnisse($u->fresh(), $this->ich);
        $this->assertSame([0, 2], array_column(array_slice($erg['fragen'][0]['optionen'], 0, 2), 'anzahl'));
        $this->assertSame(['Anna Schmidt', 'Ben Müller'], $erg['fragen'][0]['optionen'][1]['namen']);
        $this->assertSame(2, DB::table('umfrage_teilnahmen')->count());

        // Fehlende sichtbar (namentlich, Namen für alle)
        $this->assertSame(['Cara Weiß', 'Ida Ersteller'], app(UmfrageService::class)->fehlendeFuer($this->ben, $u->fresh())->pluck('name')->sort()->values()->all());
    }

    /** @test */
    public function namen_nur_fuer_ersteller_wenn_so_eingestellt(): void
    {
        $u = $this->anlegen(['namen_sichtbar' => Umfrage::NAMEN_ERSTELLER, 'ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_SOFORT]);
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0, [0], 'Annas Text'));

        $service = app(UmfrageService::class);
        $this->assertTrue($service->darfNamenSehen($this->ich, $u->fresh()));
        $this->assertFalse($service->darfNamenSehen($this->ben, $u->fresh()));
        $this->assertNull($service->fehlendeFuer($this->ben, $u->fresh()));

        $this->actingAs($this->ben)->get(route('umfragen.show', $u))->assertSee('Annas Text')->assertDontSee('Anna Schmidt');
        $this->actingAs($this->ich)->get(route('umfragen.show', $u))->assertSee('Anna Schmidt');
    }

    /** @test */
    public function ergebnisse_erst_nach_dem_ende(): void
    {
        $u = $this->anlegen(['ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_NACH_ENDE]);
        $this->teilnehmen($u, $this->anna, $this->antwort($u));

        $service = app(UmfrageService::class);
        $this->assertFalse($service->darfErgebnisseSehen($this->anna, $u->fresh()));
        $this->assertTrue($service->darfErgebnisseSehen($this->ich, $u->fresh()));

        $this->actingAs($this->ich)->post(route('umfragen.beenden', $u))->assertSessionHas('type', 'success');
        $this->assertTrue($service->darfErgebnisseSehen($this->anna, $u->fresh()));
        $this->teilnehmen($u, $this->ben, $this->antwort($u))->assertSessionHasErrors('umfrage');
        $this->assertFalse($service->hatTeilgenommen($u, $this->ben));
    }

    /** @test */
    public function eingaben_werden_gegen_die_fragen_geprueft(): void
    {
        $u = $this->anlegen();
        $f = $u->fragen()->with('optionen')->get();
        $fremdeOption = $this->anlegen(['titel' => 'Andere'])->fragen()->first()->optionen()->first();

        // Pflichtfrage fehlt
        $this->teilnehmen($u, $this->anna, [$f[2]->id => 'nur Text'])->assertSessionHasErrors('antworten.'.$f[0]->id);
        // Option einer anderen Umfrage
        $this->teilnehmen($u, $this->anna, [$f[0]->id => $fremdeOption->id])->assertSessionHasErrors('antworten.'.$f[0]->id);
        // Mehrere Werte bei Einfachauswahl
        $this->teilnehmen($u, $this->anna, [$f[0]->id => [$f[0]->optionen[0]->id, $f[0]->optionen[1]->id]])->assertSessionHasErrors('antworten.'.$f[0]->id);
        // Skala außerhalb
        $this->teilnehmen($u, $this->anna, [$f[0]->id => $f[0]->optionen[0]->id, $f[3]->id => 9])->assertSessionHasErrors('antworten.'.$f[3]->id);
        // Sonstiges ohne Text
        $this->teilnehmen($u, $this->anna, [$f[0]->id => '__sonstiges'])->assertSessionHasErrors('antworten.'.$f[0]->id);
        $this->assertSame(0, DB::table('umfrage_teilnahmen')->count());

        // Sonstiges mit Text
        $this->teilnehmen($u, $this->anna, [$f[0]->id => '__sonstiges'], [$f[0]->id => 'Sonntag'])->assertSessionHas('type', 'success');
        $this->assertDatabaseHas('umfrage_antworten', ['frage_id' => $f[0]->id, 'sonstiges' => true, 'wert' => 'Sonntag']);
    }

    /** @test */
    public function nach_der_ersten_antwort_nur_noch_texte_und_ende_aenderbar(): void
    {
        $u = $this->anlegen();
        $this->teilnehmen($u, $this->anna, $this->antwort($u));

        $daten = $this->editorDaten($u->fresh());

        // Struktur ändern → 422
        $strukturell = $daten;
        $strukturell['fragen'][] = ['typ' => 'text', 'text' => 'Neue Frage'];
        $this->actingAs($this->ich)->putJson(route('umfragen.update', $u), $strukturell)->assertStatus(422);
        $modus = $daten;
        $modus['anonym'] = true;
        $this->putJson(route('umfragen.update', $u), $modus)->assertStatus(422);
        $option = $daten;
        $option['fragen'][0]['optionen'][] = ['id' => null, 'text' => 'Sonntag'];
        $this->putJson(route('umfragen.update', $u), $option)->assertStatus(422);

        // Antworttexte und Skalen-Beschriftung sind fest (sonst ließen sich Stimmen umdeuten)
        $getauscht = $daten;
        [$getauscht['fragen'][0]['optionen'][0]['text'], $getauscht['fragen'][0]['optionen'][1]['text']] = ['Samstag', 'Freitag'];
        $this->putJson(route('umfragen.update', $u), $getauscht)->assertStatus(422);
        $skala = $daten;
        $skala['fragen'][3]['skala_max'] = 'völlig egal';
        $this->putJson(route('umfragen.update', $u), $skala)->assertStatus(422);
        $this->assertNull($u->fresh()->texte_geaendert_at);

        // Nur das Ende → kein Vermerk
        $daten['ende_at'] = now()->addWeeks(2)->format('Y-m-d\TH:i');
        $this->putJson(route('umfragen.update', $u), $daten)->assertOk();
        $this->assertNull($u->fresh()->texte_geaendert_at);

        // Fragetext ändern → erlaubt, aber mit Vermerk
        $daten = $this->editorDaten($u->fresh());
        $daten['fragen'][0]['text'] = 'Welcher Tag passt?';
        $this->putJson(route('umfragen.update', $u), $daten)->assertOk();
        $u->refresh();
        $this->assertSame('Welcher Tag passt?', $u->fragen()->first()->text);
        $this->assertNotNull($u->texte_geaendert_at);
        $this->assertSame($this->ich->id, $u->texte_geaendert_von);
        $this->actingAs($this->anna)->get(route('umfragen.show', $u))->assertSee('Texte wurden nach den ersten Antworten geändert');
        $this->actingAs($this->ich);
        $this->assertSame(1, DB::table('umfrage_teilnahmen')->count(), 'Antworten bleiben erhalten');

        // Veraltete Version → 409
        $this->putJson(route('umfragen.update', $u), $daten)->assertStatus(409);

        // Nur die erstellende Person bearbeitet
        $this->actingAs($this->anna)->putJson(route('umfragen.update', $u), $this->editorDaten($u))->assertForbidden();
    }

    /** @test */
    public function zuruecksetzen_loescht_antworten_und_gibt_struktur_frei(): void
    {
        $u = $this->anlegen();
        $this->teilnehmen($u, $this->anna, $this->antwort($u));

        Notification::fake();
        $this->actingAs($this->ich)->post(route('umfragen.zuruecksetzen', $u))->assertSessionHasErrors('bestaetigung');
        $this->post(route('umfragen.zuruecksetzen', $u), ['bestaetigung' => 1])->assertRedirect(route('umfragen.edit', $u));
        Notification::assertSentTo($this->anna, \App\Notifications\UmfrageZurueckgesetzt::class);
        Notification::assertNotSentTo([$this->ben, $this->ich], \App\Notifications\UmfrageZurueckgesetzt::class);
        $this->assertSame(0, DB::table('umfrage_teilnahmen')->count());
        $this->assertSame(0, UmfrageAntwort::count());

        $daten = $this->editorDaten($u->fresh());
        $daten['anonym'] = true;
        $daten['fragen'][] = ['typ' => 'text', 'text' => 'Neue Frage'];
        $this->putJson(route('umfragen.update', $u), $daten)->assertOk();
        $this->assertTrue($u->fresh()->anonym);
        $this->assertSame(6, $u->fragen()->count());
    }

    /** @test */
    public function meeting_teilnehmende_duerfen_an_freien_themen_teilnehmen(): void
    {
        $orga = User::factory()->create(['name' => 'Olga Orga']);
        $gast = User::factory()->create(['name' => 'Gustav Gast']);
        $meeting = Meeting::factory()->free()->create(['creator_id' => $orga->id, 'title' => 'Projektrunde']);
        app(MeetingService::class)->syncParticipants($meeting, ['users' => [$gast->id], 'organizers' => [$orga->id]]);
        $frei = Theme::factory()->create(['group_id' => null, 'creator_id' => $orga->id, 'theme' => 'Freies Thema']);
        $meeting->themes()->attach($frei->id);

        $this->actingAs($orga)->get(route('umfragen.create', ['theme' => $frei, 'meeting' => $meeting->id]))->assertOk();
        $this->postJson(route('umfragen.store', ['theme' => $frei, 'meeting' => $meeting->id]), $this->daten())->assertCreated();
        $u = Umfrage::latest('id')->first();
        $this->assertSame($meeting->id, $u->meeting_id);
        Notification::assertSentTo($gast, UmfrageGestartet::class);

        $this->actingAs($gast)->get(route('meetings.themes.show', [$meeting, $frei]))->assertOk()->assertSee('Termin Schulfest')->assertSee('Teilnehmen');
        $this->teilnehmen($u, $gast, $this->antwort($u))->assertSessionHas('type', 'success');
        $this->actingAs($gast)->get(route('umfragen.show', $u))->assertSee(route('meetings.themes.show', [$meeting, $frei]), false);

        $this->actingAs($this->anna)->get(route('umfragen.show', $u))->assertForbidden();
    }

    /** @test */
    public function manage_surveys_darf_beenden_und_loeschen_aber_keine_ergebnisse_sehen(): void
    {
        $u = $this->anlegen(['ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_SOFORT, 'namen_sichtbar' => Umfrage::NAMEN_ERSTELLER]);
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0, [0], 'geheimer Text'));

        $admin = $this->createUserWithPermission('manage surveys');
        $this->actingAs($admin)->get(route('umfragen.show', $u))->assertOk()->assertDontSee('geheimer Text')->assertDontSee('Anna Schmidt');
        $this->actingAs($admin)->get(route('umfragen.export', [$u, 'xlsx']))->assertForbidden();
        $this->actingAs($admin)->putJson(route('umfragen.update', $u), $this->editorDaten($u))->assertForbidden();

        // Normales Mitglied darf fremde Umfragen nicht beenden/löschen
        $this->actingAs($this->anna)->post(route('umfragen.beenden', $u))->assertForbidden();
        $this->actingAs($this->anna)->delete(route('umfragen.destroy', $u))->assertForbidden();

        $this->actingAs($admin)->post(route('umfragen.beenden', $u))->assertSessionHas('type', 'success');
        $this->assertNotNull($u->fresh()->beendet_at);
        $this->actingAs($admin)->delete(route('umfragen.destroy', $u))->assertRedirect();
        $this->assertModelMissing($u);
        $this->assertSame(0, UmfrageAntwort::count());
    }

    /** @test */
    public function erinnerung_nur_an_fehlende_und_hoechstens_einmal_am_tag(): void
    {
        $u = $this->anlegen(['anonym' => true]);
        $this->teilnehmen($u, $this->anna, $this->antwort($u));
        Notification::fake();

        $this->actingAs($this->ben)->post(route('umfragen.erinnern', $u))->assertForbidden();
        $this->actingAs($this->ich)->post(route('umfragen.erinnern', $u))->assertSessionHas('Meldung', '2 Personen wurden erinnert.');
        Notification::assertSentTo([$this->ben, $this->cara], UmfrageErinnerung::class);
        Notification::assertNotSentTo([$this->anna, $this->ich], UmfrageErinnerung::class);

        $this->post(route('umfragen.erinnern', $u))->assertSessionHasErrors('umfrage');
    }

    /** @test */
    public function verzoegert_zugestellte_erinnerung_entfaellt_nach_der_antwort(): void
    {
        foreach ([false, true] as $anonym) {
            $u = $this->anlegen(['anonym' => $anonym]);
            // Erinnerung ausgelöst, aber (Queue) noch nicht zugestellt …
            $erinnerung = new UmfrageErinnerung($u);
            $start = new UmfrageGestartet($u);
            $this->assertTrue($erinnerung->shouldSend($this->anna, 'mail'));

            // … inzwischen antwortet Anna
            $this->teilnehmen($u, $this->anna, $this->antwort($u))->assertSessionHas('type', 'success');

            $this->assertFalse($erinnerung->shouldSend($this->anna, 'mail'));
            $this->assertFalse($erinnerung->shouldSend($this->anna, 'database'));
            $this->assertFalse($start->shouldSend($this->anna, 'mail'));
            $this->assertTrue($erinnerung->shouldSend($this->ben, 'mail'));

            // Beendete Umfragen erinnern niemanden mehr
            app(UmfrageService::class)->beenden($u, $this->ich);
            $this->assertFalse($erinnerung->shouldSend($this->ben, 'mail'));
        }
    }

    /** @test */
    public function nach_der_antwort_kommt_die_erinnerung_nicht_mehr_mit_der_zusammenfassung(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        foreach ([$this->anna, $this->ben] as $person) {
            app(\App\Services\Benachrichtigungen\BenachrichtigungsService::class)
                ->speichern($person, ['umfragen' => ['push' => false, 'mail' => 'zusammenfassung']]);
        }

        foreach ([false, true] as $anonym) {
            $u = $this->anlegen(['anonym' => $anonym]);
            $vorher = now()->subHours(3)->startOfSecond();
            foreach ([$this->anna, $this->ben] as $person) {
                DB::table('notifications')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'type' => UmfrageErinnerung::class,
                    'notifiable_type' => $person->getMorphClass(),
                    'notifiable_id' => $person->id,
                    'kategorie' => 'umfragen',
                    'data' => json_encode(['umfrage_id' => $u->id, 'subject' => 'Erinnerung', 'message' => 'Sie haben noch nicht teilgenommen.']),
                    'created_at' => $vorher,
                    'updated_at' => $vorher,
                ]);
            }

            $this->teilnehmen($u, $this->anna, $this->antwort($u))->assertSessionHas('type', 'success');

            $anna = DB::table('notifications')->where('notifiable_id', $this->anna->id)->where('data', 'like', '%"umfrage_id":'.$u->id.'%')->first();
            $this->assertNotNull($anna->read_at);
            if ($anonym) {
                // keine Uhrzeit, die die anonyme Abgabe datiert
                $this->assertSame($vorher->format('Y-m-d H:i:s'), \Carbon\Carbon::parse($anna->read_at)->format('Y-m-d H:i:s'));
            }
            $this->assertNull(DB::table('notifications')->where('notifiable_id', $this->ben->id)->where('data', 'like', '%"umfrage_id":'.$u->id.'%')->value('read_at'));
        }

        $this->artisan('benachrichtigungen:zusammenfassung')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\BenachrichtigungsZusammenfassung::class, 1);
        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\BenachrichtigungsZusammenfassung::class, fn ($m) => $m->hasTo($this->ben->email));
    }

    /** @test */
    public function zeitsteuerung_meldet_geplante_starts_und_erinnert_vor_dem_ende(): void
    {
        $this->travelTo(now()->setTime(10, 0));
        $u = $this->anlegen([
            'start_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'ende_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        ]);
        $this->assertSame('geplant', $u->status());
        Notification::assertNothingSent();
        $this->teilnehmen($u, $this->anna, $this->antwort($u))->assertSessionHasErrors('umfrage');

        $service = app(UmfrageService::class);
        $this->travel(2)->hours();
        $service->faelligeBenachrichtigungen();
        Notification::assertSentToTimes($this->anna, UmfrageGestartet::class, 1);

        $this->teilnehmen($u, $this->anna, $this->antwort($u))->assertSessionHas('type', 'success');

        $this->travel(2)->days();
        $service->faelligeBenachrichtigungen();
        $service->faelligeBenachrichtigungen();
        Notification::assertSentToTimes($this->ben, UmfrageErinnerung::class, 1);
        Notification::assertNotSentTo($this->anna, UmfrageErinnerung::class);

        $this->travel(2)->days();
        $this->assertSame('beendet', $u->fresh()->status());
        $this->teilnehmen($u, $this->cara, $this->antwort($u))->assertSessionHasErrors('umfrage');
    }

    /** @test */
    public function export_als_excel_und_pdf(): void
    {
        $u = $this->anlegen();
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0, [0], 'Prima'));

        $this->actingAs($this->ich)->get(route('umfragen.export', [$u, 'xlsx']))->assertOk()->assertDownload();
        $pdf = $this->get(route('umfragen.export', [$u, 'pdf']))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));

        $this->actingAs($this->ben)->get(route('umfragen.export', [$u, 'xlsx']))->assertForbidden();
    }

    /** @test */
    public function dashboard_karte_zeigt_offene_umfragen(): void
    {
        $u = $this->anlegen();
        $service = app(UmfrageService::class);

        $this->assertSame([$u->id], $service->offeneFuer($this->anna)->pluck('id')->all());
        $this->assertSame([], $service->offeneFuer($this->fremd)->pluck('id')->all());

        $this->teilnehmen($u, $this->anna, $this->antwort($u));
        $this->assertSame([], $service->offeneFuer($this->anna)->pluck('id')->all());

        $html = view('dashboard.cards.umfragen')->render();
        $this->assertStringContainsString('Keine offenen Umfragen', $html);
    }

    /** @test */
    public function globale_suche_findet_nur_sichtbare_umfragen_ohne_antworten(): void
    {
        $u = $this->anlegen(['titel' => 'Sommerfest Planung']);
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0, [0], 'Geheimwort Zebra'));

        $treffer = app(\App\Services\Search\GlobalSearchService::class)->search($this->ben, 'Sommerfest');
        $this->assertContains('umfragen', array_column($treffer, 'key'));
        $this->assertSame([], app(\App\Services\Search\GlobalSearchService::class)->search($this->fremd, 'Sommerfest'));
        $this->assertNotContains('umfragen', array_column(app(\App\Services\Search\GlobalSearchService::class)->search($this->ben, 'Zebra'), 'key'));
    }

    /** @test */
    public function abschliessen_des_themas_weist_auf_laufende_umfrage_hin(): void
    {
        $this->anlegen();
        $this->actingAsWithPermission('complete theme');
        $admin = auth()->user();
        $this->group->users()->attach($admin->id);

        $this->post(url($this->group->name.'/themes/'.$this->theme->id.'/close'))
            ->assertSessionHas('Meldung', 'Thema geschlossen. Versehentlich? Im Archiv lässt es sich über „Wieder öffnen“ zurückholen. Die laufende Umfrage bleibt bis zu ihrem Ende geöffnet.');
        $this->assertTrue(Umfrage::first()->laeuft());
    }

    /** @test */
    public function alte_umfragen_werden_namentlich_uebernommen(): void
    {
        DB::table('surveys')->insert(['id' => 77, 'name' => 'Alte Umfrage', 'created_by' => $this->ich->id, 'theme_id' => $this->theme->id, 'start_date' => '2025-01-01', 'end_date' => '2025-01-10', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('survey_questions')->insert(['id' => 5, 'survey_id' => 77, 'question' => 'Ja oder nein?', 'type' => 'radio', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('survey_questions')->insert(['id' => 6, 'survey_id' => 77, 'question' => 'Warum?', 'type' => 'text', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('survey_answers')->insert(['id' => 9, 'survey_id' => 77, 'question_id' => 5, 'answer' => 'Ja', 'user_id' => $this->ich->id]);
        DB::table('survey_answers')->insert(['id' => 10, 'survey_id' => 77, 'question_id' => 5, 'answer' => 'Nein', 'user_id' => $this->ich->id]);
        DB::table('survey_user_answers')->insert(['survey_id' => 77, 'question_id' => 5, 'answer' => '10', 'user_id' => $this->anna->id]);
        DB::table('survey_user_answers')->insert(['survey_id' => 77, 'question_id' => 6, 'answer' => 'Darum', 'user_id' => $this->anna->id]);

        $migration = require database_path('migrations/2026_12_01_200000_create_umfragen_tables.php');
        (new \ReflectionMethod($migration, 'altdatenUebernehmen'))->invoke($migration);

        $u = Umfrage::where('alt_survey_id', 77)->firstOrFail();
        $this->assertFalse($u->anonym);
        $this->assertSame(Umfrage::NAMEN_ERSTELLER, $u->namen_sichtbar);
        $this->assertSame('beendet', $u->status());
        $this->assertSame(['einfach', 'text'], $u->fragen->pluck('typ')->all());

        $erg = app(UmfrageService::class)->ergebnisse($u, $this->ich);
        $this->assertSame([0, 1], array_column($erg['fragen'][0]['optionen'], 'anzahl'));
        $this->assertSame(['Anna Schmidt'], $erg['fragen'][0]['optionen'][1]['namen']);
        $this->assertSame('Darum', $erg['fragen'][1]['texte'][0]['text']);
        $this->assertSame(1, DB::table('umfrage_teilnahmen')->where('umfrage_id', $u->id)->count());

        $this->get('/'.$this->group->name.'/themes/'.$this->theme->id.'/survey/77')->assertRedirect(route('umfragen.show', $u));
    }

    /** @test */
    public function editor_seiten_werden_angezeigt(): void
    {
        $this->get(route('umfragen.create', $this->theme))->assertOk()->assertSee('Neue Umfrage')->assertSee('umfrageEditor', false);
        $u = $this->anlegen();
        $this->get(route('umfragen.edit', $u))->assertOk()->assertSee('Umfrage bearbeiten');
        $this->teilnehmen($u, $this->anna, $this->antwort($u));
        $this->actingAs($this->ich)->get(route('umfragen.edit', $u))->assertOk()->assertSee('Es gibt bereits Antworten');
        $this->actingAs($this->anna)->get(route('umfragen.edit', $u))->assertForbidden();
    }

    /** @test */
    public function prozente_beziehen_sich_auf_die_beantwortenden_mit_keine_angabe(): void
    {
        $u = $this->anlegen(['ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_SOFORT]);
        $f = $u->fragen()->with('optionen')->get();
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0, [0, 1], 'x', 4, 0));
        $this->teilnehmen($u, $this->ben, $this->antwort($u, 0, [1], null, 2, 1));
        // Cara beantwortet nur die Pflichtfrage
        $this->teilnehmen($u, $this->cara, [$f[0]->id => $f[0]->optionen[1]->id]);

        $erg = app(UmfrageService::class)->ergebnisse($u->fresh(), $this->ich);
        $this->assertSame(3, $erg['teilnahmen']);
        // Mehrfachauswahl: 2 Beantwortende, Inklusion 1 (50 %), Salat 2 (100 %)
        $this->assertSame(2, $erg['fragen'][1]['antworten']);
        $this->assertSame(1, $erg['fragen'][1]['ohne_angabe']);
        $this->assertSame([50, 100, 0], array_column($erg['fragen'][1]['optionen'], 'prozent'));
        // Ja/Nein: 2 Beantwortende, je 50 %
        $this->assertSame([50, 50, 0], array_column($erg['fragen'][4]['optionen'], 'prozent'));
        // Skala: Mittel 3,0
        $this->assertSame(3.0, (float) $erg['fragen'][3]['skala']['mittel']);

        $this->actingAs($this->ich)->get(route('umfragen.show', $u))->assertSee('1 ohne Angabe');
    }

    /** @test */
    public function geloeschte_konten_zaehlen_weiter_als_teilnahme(): void
    {
        $u = $this->anlegen(['ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_SOFORT]);
        $this->teilnehmen($u, $this->anna, $this->antwort($u, 0));
        $this->teilnehmen($u, $this->ben, $this->antwort($u, 1));

        // Regel aus RuleRegistry: user_id leeren
        DB::table('umfrage_teilnahmen')->where('user_id', $this->anna->id)->update(['user_id' => null]);
        DB::table('umfrage_antworten')->where('user_id', $this->anna->id)->update(['user_id' => null]);

        $erg = app(UmfrageService::class)->ergebnisse($u->fresh(), $this->ich);
        $this->assertSame(2, $erg['teilnahmen']);
        $this->assertSame([50, 50], array_column(array_slice($erg['fragen'][0]['optionen'], 0, 2), 'prozent'));
        $this->assertContains('Gelöschte:r Nutzer:in', $erg['fragen'][0]['optionen'][0]['namen']);
    }

    /** @test */
    public function abgelaufene_umfrage_ist_nicht_mehr_bearbeitbar(): void
    {
        $u = $this->anlegen(['ende_at' => now()->addHour()->format('Y-m-d\TH:i')]);
        $this->travel(2)->hours();
        $daten = $this->editorDaten($u->fresh());
        $daten['ende_at'] = now()->addWeek()->format('Y-m-d\TH:i');
        $this->putJson(route('umfragen.update', $u), $daten)->assertForbidden();
        $this->get(route('umfragen.edit', $u))->assertForbidden();
    }

    /** @test */
    public function pdf_bettet_das_logo_ein(): void
    {
        $u = $this->anlegen();
        $this->teilnehmen($u, $this->anna, $this->antwort($u));
        $this->mock(\App\Support\PdfLayout::class, function ($mock) {
            $mock->shouldReceive('schulkopf')->andReturn(['name' => 'Schule', 'adresse' => [], 'kontakt' => null,
                'logo' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==']);
            $mock->shouldReceive('rendern')->andReturnUsing(fn ($pdf) => $pdf->output());
        });
        $pdf = $this->actingAs($this->ich)->get(route('umfragen.export', [$u, 'pdf']))->assertOk()->getContent();
        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }

    /** @test */
    public function editor_markup_haelt_alle_abschnitte_im_formular(): void
    {
        foreach ([route('umfragen.create', $this->theme), route('umfragen.edit', $this->anlegen())] as $url) {
            $html = $this->actingAs($this->ich)->get($url)->assertOk()->getContent();
            $dom = new \DOMDocument();
            libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="utf-8">'.$html);
            libxml_clear_errors();
            $xpath = new \DOMXPath($dom);
            foreach (['umfe-eckdaten', 'umfe-modus', 'umfe-zeitraum', 'umfe-fragen'] as $abschnitt) {
                $this->assertSame(1, $xpath->query("//*[@x-data][contains(@x-data,'umfrageEditor')]//form//*[@data-tour='$abschnitt']")->length, "$abschnitt liegt nicht im Editor-Formular ($url)");
            }
            $this->assertSame(1, $xpath->query("//*[contains(@x-data,'umfrageEditor')]//form//*[contains(@class,'umf-leiste')]")->length, 'Speichern-Leiste außerhalb des Formulars');
        }
    }

    /** @test */
    public function geloeschte_konten_zaehlen_fuer_die_anonyme_mindestzahl(): void
    {
        $u = $this->anlegen(['anonym' => true]);
        foreach ([$this->anna, $this->ben, $this->cara] as $p) {
            $this->teilnehmen($u, $p, $this->antwort($u));
        }
        $this->actingAs($this->ich)->post(route('umfragen.beenden', $u));
        DB::table('umfrage_teilnahmen')->where('user_id', $this->cara->id)->update(['user_id' => null]);
        $this->assertNotNull(app(UmfrageService::class)->ergebnisse($u->fresh(), $this->ich));
    }

    private function editorDaten(Umfrage $u): array
    {
        $u->load('fragen.optionen');

        return [
            'version' => $u->version,
            'titel' => $u->titel,
            'beschreibung' => $u->beschreibung,
            'anonym' => $u->anonym,
            'namen_sichtbar' => $u->namen_sichtbar,
            'ergebnisse_sichtbar' => $u->ergebnisse_sichtbar,
            'start_at' => null,
            'ende_at' => $u->ende_at?->format('Y-m-d\TH:i'),
            'fragen' => $u->fragen->map(fn (UmfrageFrage $f) => [
                'id' => $f->id,
                'typ' => $f->typ,
                'text' => $f->text,
                'hinweis' => $f->hinweis,
                'pflicht' => $f->pflicht,
                'sonstiges' => $f->sonstiges,
                'skala_min' => $f->skala_min,
                'skala_max' => $f->skala_max,
                'optionen' => $f->typ === UmfrageFrage::JANEIN ? [] : $f->optionen->map(fn ($o) => ['id' => $o->id, 'text' => $o->text])->all(),
            ])->all(),
        ];
    }
}
