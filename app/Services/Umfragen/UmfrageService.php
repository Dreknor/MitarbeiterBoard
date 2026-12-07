<?php

namespace App\Services\Umfragen;

use App\Exceptions\VersionKonfliktException;
use App\Models\Meeting;
use App\Models\Theme;
use App\Models\Umfragen\Umfrage;
use App\Models\Umfragen\UmfrageAntwort;
use App\Models\Umfragen\UmfrageFrage;
use App\Models\Umfragen\UmfrageOption;
use App\Models\User;
use App\Notifications\UmfrageErinnerung;
use App\Notifications\UmfrageGestartet;
use App\Notifications\UmfrageZurueckgesetzt;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alle Regeln der Umfragen in Themen (Gruppen- und Meeting-Themen).
 *
 * Teilnahmeberechtigt sind die Mitglieder der Gruppe des Themas sowie alle
 * Teilnehmenden der Meetings, auf deren Tagesordnung das Thema steht.
 *
 * Anonym heißt: Antworten werden ohne Person, ohne Zeitstempel und mit zufälliger
 * UUID gespeichert; die Teilnahme steht getrennt in `umfrage_teilnahmen` (ohne Uhrzeit).
 * Ergebnisse anonymer Umfragen gibt es erst ab Umfrage::MINDEST_ANTWORTEN Teilnahmen,
 * Freitexte in zufälliger Reihenfolge. Daran ändert auch `manage surveys` nichts.
 */
class UmfrageService
{
    public const PERMISSION_MANAGE = 'manage surveys';

    /** @var array<int, Collection<int, User>> */
    private array $berechtigteCache = [];

    /* =====================================================================
     * Teilnehmerkreis
     * ===================================================================== */

    /**
     * Alle teilnahmeberechtigten Personen eines Themas.
     *
     * @return Collection<int, User>
     */
    public function berechtigte(Theme $theme): Collection
    {
        return $this->berechtigteCache[$theme->id] ??= $this->berechtigteLaden($theme);
    }

    private function berechtigteLaden(Theme $theme): Collection
    {
        $users = collect();

        if ($theme->group_id && $theme->group) {
            $users = $users->concat($theme->group->users()->get());
        }

        foreach ($theme->meetings()->with(['group.users', 'participantUsers', 'participantGroups.users', 'participantRoles', 'creator'])->get() as $meeting) {
            $users = $users->concat($meeting->resolvedParticipants());
        }

        return $users->filter(fn ($u) => $u instanceof User && ! $u->trashed())
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    public function vergessen(): void
    {
        $this->berechtigteCache = [];
    }

    public function istBerechtigt(User $user, Theme $theme): bool
    {
        return $this->berechtigte($theme)->contains('id', $user->id);
    }

    public function darfAnlegen(User $user, Theme $theme): bool
    {
        return ! $theme->completed && $this->istBerechtigt($user, $theme);
    }

    public function istErsteller(User $user, Umfrage $umfrage): bool
    {
        return $umfrage->created_by !== null && (int) $umfrage->created_by === (int) $user->id;
    }

    public function darfVerwalten(User $user, Umfrage $umfrage): bool
    {
        return $this->istErsteller($user, $umfrage) || $user->can(self::PERMISSION_MANAGE);
    }

    public function darfSehen(User $user, Umfrage $umfrage): bool
    {
        return $this->darfVerwalten($user, $umfrage) || $this->istBerechtigt($user, $umfrage->theme);
    }

    /* =====================================================================
     * Anlegen / Bearbeiten
     * ===================================================================== */

    /**
     * @param  array  $daten  validiert über UmfrageRequest
     */
    public function anlegen(Theme $theme, User $user, array $daten, ?Meeting $meeting = null): Umfrage
    {
        $umfrage = DB::transaction(function () use ($theme, $user, $daten, $meeting) {
            $umfrage = new Umfrage();
            $umfrage->theme_id = $theme->id;
            $umfrage->meeting_id = $meeting?->id;
            $umfrage->created_by = $user->id;
            $this->eckdatenSetzen($umfrage, $daten, true);
            $umfrage->save();

            $this->fragenSpeichern($umfrage, $daten['fragen'] ?? []);

            return $umfrage;
        });

        $this->startMelden($umfrage);

        return $umfrage->fresh(['fragen.optionen']);
    }

    /**
     * Bearbeiten. Nach der ersten Antwort sind Modus, Sichtbarkeit, Start und die
     * Struktur der Fragen fest – erlaubt bleiben Texte (Tippfehler) und das Ende.
     */
    public function aktualisieren(Umfrage $umfrage, array $daten, int $version, ?User $user = null): Umfrage
    {
        $umfrage = DB::transaction(function () use ($umfrage, $daten, $version, $user) {
            /** @var Umfrage $umfrage */
            $umfrage = Umfrage::query()->lockForUpdate()->findOrFail($umfrage->id);

            if ($umfrage->version !== $version) {
                throw new VersionKonfliktException('Die Umfrage wurde inzwischen geändert.');
            }
            if ($umfrage->istBeendet()) {
                throw ValidationException::withMessages(['umfrage' => 'Eine beendete Umfrage kann nicht mehr bearbeitet werden.']);
            }

            if ($this->hatAntworten($umfrage)) {
                $this->gesperrtAktualisieren($umfrage, $daten, $user);
            } else {
                $altesEnde = $umfrage->ende_at;
                $this->eckdatenSetzen($umfrage, $daten, false);
                $umfrage->fragen()->each(fn (UmfrageFrage $f) => $f->delete());
                $this->fragenSpeichern($umfrage, $daten['fragen'] ?? []);
                $this->endeGeaendert($umfrage, $altesEnde);
            }

            $umfrage->version++;
            $umfrage->save();

            return $umfrage;
        });

        $this->startMelden($umfrage);

        return $umfrage->fresh(['fragen.optionen']);
    }

    private function eckdatenSetzen(Umfrage $umfrage, array $daten, bool $neu): void
    {
        $umfrage->titel = trim($daten['titel']);
        $umfrage->beschreibung = filled($daten['beschreibung'] ?? null) ? trim($daten['beschreibung']) : null;
        $umfrage->anonym = (bool) ($daten['anonym'] ?? false);
        $umfrage->namen_sichtbar = $umfrage->anonym ? Umfrage::NAMEN_ERSTELLER : ($daten['namen_sichtbar'] ?? Umfrage::NAMEN_ALLE);
        // Anonyme Ergebnisse gibt es nur nach dem Ende – sonst ließen sich neue Antworten durch Vergleichen ablesen.
        $umfrage->ergebnisse_sichtbar = $umfrage->anonym
            ? Umfrage::ERGEBNISSE_NACH_ENDE
            : ($daten['ergebnisse_sichtbar'] ?? Umfrage::ERGEBNISSE_NACH_ANTWORT);

        $start = ! empty($daten['start_at']) ? Carbon::parse($daten['start_at']) : null;
        if ($start === null || $start->lessThan(now())) {
            // „sofort“ – beim Bearbeiten einer schon laufenden Umfrage bleibt der alte Start
            $start = (! $neu && $umfrage->start_at && $umfrage->start_at->lessThanOrEqualTo(now())) ? $umfrage->start_at : now();
        }
        $umfrage->start_at = $start;

        $ende = ! empty($daten['ende_at']) ? Carbon::parse($daten['ende_at']) : null;
        $this->endePruefen($start, $ende);
        $umfrage->ende_at = $ende;
    }

    private function endePruefen(Carbon $start, ?Carbon $ende): void
    {
        if ($ende !== null && $ende->lessThanOrEqualTo(max($start, now()))) {
            throw ValidationException::withMessages(['ende_at' => 'Das Ende muss nach dem Start und in der Zukunft liegen.']);
        }
    }

    private function endeGeaendert(Umfrage $umfrage, ?\Carbon\CarbonInterface $altesEnde): void
    {
        if ($altesEnde?->toDateTimeString() !== $umfrage->ende_at?->toDateTimeString()) {
            // Neues Ende → automatische Erinnerung darf erneut kommen
            $umfrage->vorab_erinnert_at = null;
        }
    }

    /**
     * Fragen neu anlegen (nur solange es keine Antworten gibt).
     */
    private function fragenSpeichern(Umfrage $umfrage, array $fragen): void
    {
        foreach (array_values($fragen) as $i => $f) {
            $typ = $f['typ'];
            $frage = $umfrage->fragen()->create([
                'typ' => $typ,
                'text' => trim($f['text']),
                'hinweis' => filled($f['hinweis'] ?? null) ? trim($f['hinweis']) : null,
                'pflicht' => (bool) ($f['pflicht'] ?? false),
                'sonstiges' => in_array($typ, [UmfrageFrage::EINFACH, UmfrageFrage::MEHRFACH], true) && ($f['sonstiges'] ?? false),
                'skala_min' => $typ === UmfrageFrage::SKALA && filled($f['skala_min'] ?? null) ? trim($f['skala_min']) : null,
                'skala_max' => $typ === UmfrageFrage::SKALA && filled($f['skala_max'] ?? null) ? trim($f['skala_max']) : null,
                'sortierung' => $i,
            ]);

            $optionen = match ($typ) {
                UmfrageFrage::JANEIN => UmfrageFrage::JANEIN_OPTIONEN,
                UmfrageFrage::EINFACH, UmfrageFrage::MEHRFACH => collect($f['optionen'] ?? [])
                    ->map(fn ($o) => trim((string) (is_array($o) ? ($o['text'] ?? '') : $o)))
                    ->filter(fn ($t) => $t !== '')
                    ->values()->all(),
                default => [],
            };

            if (in_array($typ, [UmfrageFrage::EINFACH, UmfrageFrage::MEHRFACH], true) && count($optionen) < 2) {
                throw ValidationException::withMessages(["fragen.$i.optionen" => 'Frage '.($i + 1).': Bitte mindestens zwei Antwortmöglichkeiten angeben.']);
            }
            if (count($optionen) !== count(array_unique(array_map('mb_strtolower', $optionen)))) {
                throw ValidationException::withMessages(["fragen.$i.optionen" => 'Frage '.($i + 1).': Antwortmöglichkeiten dürfen nicht doppelt vorkommen.']);
            }

            foreach ($optionen as $j => $text) {
                $frage->optionen()->create(['text' => $text, 'sortierung' => $j]);
            }
        }
    }

    /**
     * Bearbeiten nach der ersten Antwort: nur Titel, Beschreibung, Ende und Texte
     * (Fragen, Hinweise, Antwortmöglichkeiten, Skalen-Beschriftung) – Struktur bleibt.
     */
    private function gesperrtAktualisieren(Umfrage $umfrage, array $daten, ?User $user): void
    {
        $fehler = 'Seit der ersten Antwort lassen sich nur noch Titel, Beschreibung, Fragetexte, Hinweise und das Ende ändern. Antwortmöglichkeiten und Skalen-Beschriftungen sind fest – für größere Änderungen die Umfrage zurücksetzen.';
        $vorher = $this->textStand($umfrage);

        if ((bool) ($daten['anonym'] ?? false) !== $umfrage->anonym
            || (! $umfrage->anonym && ($daten['ergebnisse_sichtbar'] ?? $umfrage->ergebnisse_sichtbar) !== $umfrage->ergebnisse_sichtbar)
            || (! $umfrage->anonym && ($daten['namen_sichtbar'] ?? $umfrage->namen_sichtbar) !== $umfrage->namen_sichtbar)) {
            throw ValidationException::withMessages(['umfrage' => $fehler]);
        }

        $umfrage->titel = trim($daten['titel']);
        $umfrage->beschreibung = filled($daten['beschreibung'] ?? null) ? trim($daten['beschreibung']) : null;

        $altesEnde = $umfrage->ende_at;
        $ende = ! empty($daten['ende_at']) ? Carbon::parse($daten['ende_at']) : null;
        $this->endePruefen(Carbon::parse($umfrage->start_at), $ende);
        $umfrage->ende_at = $ende;
        $this->endeGeaendert($umfrage, $altesEnde);

        $vorhanden = $umfrage->fragen()->with('optionen')->get()->keyBy('id');
        $neu = collect($daten['fragen'] ?? [])->values();

        if ($neu->count() !== $vorhanden->count()
            || $neu->pluck('id')->map(fn ($id) => (int) $id)->all() !== $vorhanden->keys()->map(fn ($id) => (int) $id)->all()) {
            throw ValidationException::withMessages(['fragen' => $fehler]);
        }

        foreach ($neu as $f) {
            /** @var UmfrageFrage $frage */
            $frage = $vorhanden[(int) $f['id']];
            if ($f['typ'] !== $frage->typ
                || (bool) ($f['pflicht'] ?? false) !== $frage->pflicht
                || ($frage->hatOptionen() && $frage->typ !== UmfrageFrage::JANEIN && (bool) ($f['sonstiges'] ?? false) !== $frage->sonstiges)) {
                throw ValidationException::withMessages(['fragen' => $fehler]);
            }

            $frage->text = trim($f['text']);
            $frage->hinweis = filled($f['hinweis'] ?? null) ? trim($f['hinweis']) : null;
            if ($frage->typ === UmfrageFrage::SKALA
                && ((string) ($f['skala_min'] ?? '') !== (string) $frage->skala_min || (string) ($f['skala_max'] ?? '') !== (string) $frage->skala_max)) {
                throw ValidationException::withMessages(['fragen' => $fehler]);
            }
            $frage->save();

            if (in_array($frage->typ, [UmfrageFrage::EINFACH, UmfrageFrage::MEHRFACH], true)) {
                $optionen = collect($f['optionen'] ?? [])->values();
                if ($optionen->count() !== $frage->optionen->count()
                    || $optionen->pluck('id')->map(fn ($id) => (int) $id)->all() !== $frage->optionen->pluck('id')->map(fn ($id) => (int) $id)->all()) {
                    throw ValidationException::withMessages(['fragen' => $fehler]);
                }
                // Antworttexte sind fest – sonst ließe sich eine abgegebene Stimme nachträglich umdeuten
                foreach ($frage->optionen as $j => $option) {
                    if (trim((string) ($optionen[$j]['text'] ?? '')) !== $option->text) {
                        throw ValidationException::withMessages(['fragen' => $fehler]);
                    }
                }
            }
        }

        if ($this->textStand($umfrage->fresh('fragen')) !== $vorher || $umfrage->isDirty(['titel', 'beschreibung'])) {
            $umfrage->texte_geaendert_at = now();
            $umfrage->texte_geaendert_von = $user?->id;
        }
    }

    /** Fragetexte und Hinweise als Vergleichsstand für den Änderungsvermerk */
    private function textStand(Umfrage $umfrage): array
    {
        return $umfrage->fragen->map(fn (UmfrageFrage $f) => [$f->text, $f->hinweis])->all();
    }

    public function hatAntworten(Umfrage $umfrage): bool
    {
        return DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->exists();
    }

    /* =====================================================================
     * Antworten
     * ===================================================================== */

    public function hatTeilgenommen(Umfrage $umfrage, User $user): bool
    {
        return DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->where('user_id', $user->id)->exists();
    }

    public function darfAntworten(User $user, Umfrage $umfrage): bool
    {
        return $umfrage->laeuft()
            && $this->istBerechtigt($user, $umfrage->theme)
            && (! $this->hatTeilgenommen($umfrage, $user) || ! $umfrage->anonym);
    }

    /**
     * Eigene Antworten (nur namentliche Umfragen – anonyme lassen sich nicht zuordnen).
     *
     * @return array<int, array{optionen: int[], wert: ?string, sonstiges: ?string}>
     */
    public function eigeneAntworten(Umfrage $umfrage, User $user): array
    {
        if ($umfrage->anonym) {
            return [];
        }

        $ergebnis = [];
        foreach (UmfrageAntwort::where('umfrage_id', $umfrage->id)->where('user_id', $user->id)->get() as $a) {
            $e = $ergebnis[$a->frage_id] ?? ['optionen' => [], 'wert' => null, 'sonstiges' => null];
            if ($a->sonstiges) {
                $e['sonstiges'] = $a->wert;
            } elseif ($a->option_id) {
                $e['optionen'][] = (int) $a->option_id;
            } else {
                $e['wert'] = $a->wert;
            }
            $ergebnis[$a->frage_id] = $e;
        }

        return $ergebnis;
    }

    /**
     * Antworten speichern.
     *
     * @param  array<int|string, mixed>  $antworten  frage_id => option_id | option_id[] | Text | Skalenwert
     * @param  array<int|string, ?string>  $sonstiges  frage_id => Text der Option „Sonstiges“
     */
    public function antworten(Umfrage $umfrage, User $user, array $antworten, array $sonstiges = []): void
    {
        if (! $umfrage->laeuft()) {
            throw ValidationException::withMessages(['umfrage' => 'Die Umfrage läuft nicht (mehr).']);
        }
        if (! $this->istBerechtigt($user, $umfrage->theme)) {
            throw ValidationException::withMessages(['umfrage' => 'Sie gehören nicht zum Kreis der Teilnehmenden.']);
        }

        $zeilen = $this->antwortZeilen($umfrage->load('fragen.optionen'), $antworten, $sonstiges);

        DB::transaction(function () use ($umfrage, $user, $zeilen) {
            // Erneut unter Sperre prüfen – eine Abgabe genau zum Ende darf nicht nach der Auswertung landen
            if (! Umfrage::query()->lockForUpdate()->findOrFail($umfrage->id)->laeuft()) {
                throw ValidationException::withMessages(['umfrage' => 'Die Umfrage läuft nicht (mehr).']);
            }
            $schonDabei = $this->hatTeilgenommen($umfrage, $user);

            if ($schonDabei && $umfrage->anonym) {
                throw ValidationException::withMessages(['umfrage' => 'Sie haben bereits teilgenommen. Anonyme Antworten lassen sich nicht ändern.']);
            }

            if ($schonDabei) {
                UmfrageAntwort::where('umfrage_id', $umfrage->id)->where('user_id', $user->id)->delete();
                DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->where('user_id', $user->id)
                    ->update(['beantwortet_at' => now()]);
            } else {
                try {
                    DB::table('umfrage_teilnahmen')->insert([
                        'id' => (string) Str::uuid(),
                        'umfrage_id' => $umfrage->id,
                        'user_id' => $user->id,
                        'beantwortet_at' => $umfrage->anonym ? null : now(),
                    ]);
                } catch (QueryException) {
                    // gleichzeitiges Doppel-Absenden
                    throw ValidationException::withMessages(['umfrage' => 'Sie haben bereits teilgenommen.']);
                }
            }

            if ($umfrage->anonym) {
                // Anonym: nur in den verschlüsselten, gemischten Puffer – ausgewertet wird erst nach dem Ende.
                $this->inPufferLegen($umfrage, $zeilen);

                return;
            }

            foreach ($zeilen as $zeile) {
                UmfrageAntwort::create(array_merge($zeile, [
                    'umfrage_id' => $umfrage->id,
                    'user_id' => $user->id,
                ]));
            }
        });

        $this->benachrichtigungenErledigt($umfrage, $user);
    }

    /**
     * Nach der Antwort sind „Neue Umfrage“ und „Erinnerung“ erledigt: als gelesen markieren,
     * damit sie nicht mehr in der Glocke als offen stehen und nicht nachträglich mit der
     * Mail-Zusammenfassung („Sie haben noch nicht teilgenommen“) verschickt werden.
     * Bei anonymen Umfragen wird als Lesezeit die Zeit der Benachrichtigung gesetzt – so
     * entsteht kein Zeitstempel, der die Abgabe datiert. Bewusst ohne Eloquent (kein updated_at).
     */
    private function benachrichtigungenErledigt(Umfrage $umfrage, User $user): void
    {
        DB::table('notifications')
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->whereIn('type', [UmfrageErinnerung::class, UmfrageGestartet::class])
            ->whereNull('read_at')
            ->where('data->umfrage_id', $umfrage->id)
            ->update(['read_at' => $umfrage->anonym ? DB::raw('created_at') : now()]);
    }

    /**
     * Anonyme Abgabe in den Puffer der Umfrage legen. Der Puffer ist eine einzige,
     * verschlüsselte Zeile je Umfrage, die bei jeder Abgabe gemischt neu geschrieben wird –
     * so gibt es bis zum Ende keine Einfügereihenfolge, die eine Abgabe einer Teilnahme zuordnet.
     *
     * @param  array<int, array>  $zeilen
     */
    private function inPufferLegen(Umfrage $umfrage, array $zeilen): void
    {
        $zeile = DB::table('umfrage_puffer')->where('umfrage_id', $umfrage->id)->lockForUpdate()->first();
        $abgaben = $zeile ? json_decode(Crypt::decryptString($zeile->daten), true) : [];
        $abgaben[] = array_map(fn ($z) => [
            'frage_id' => (int) $z['frage_id'],
            'option_id' => $z['option_id'] !== null ? (int) $z['option_id'] : null,
            'wert' => $z['wert'],
            'sonstiges' => (bool) $z['sonstiges'],
        ], $zeilen);
        shuffle($abgaben);

        $daten = Crypt::encryptString(json_encode($abgaben));
        if ($zeile) {
            DB::table('umfrage_puffer')->where('umfrage_id', $umfrage->id)->update(['daten' => $daten]);
        } else {
            DB::table('umfrage_puffer')->insert(['umfrage_id' => $umfrage->id, 'daten' => $daten]);
        }
    }

    /**
     * Nach dem Ende: alle gepufferten anonymen Abgaben gemeinsam und in zufälliger
     * Reihenfolge in `umfrage_antworten` übernehmen. Vorher passiert nichts.
     */
    public function pufferAuswerten(Umfrage $umfrage): void
    {
        if (! $umfrage->anonym || ! $umfrage->istBeendet()) {
            return;
        }

        DB::transaction(function () use ($umfrage) {
            Umfrage::query()->lockForUpdate()->findOrFail($umfrage->id); // gleiche Sperrreihenfolge wie antworten()
            $zeile = DB::table('umfrage_puffer')->where('umfrage_id', $umfrage->id)->lockForUpdate()->first();
            if (! $zeile) {
                return;
            }

            $abgaben = json_decode(Crypt::decryptString($zeile->daten), true) ?: [];
            $alle = collect($abgaben)->flatten(1)->shuffle();

            foreach ($alle->chunk(200) as $teil) {
                DB::table('umfrage_antworten')->insert($teil->map(fn ($z) => [
                    'id' => (string) Str::uuid(),
                    'umfrage_id' => $umfrage->id,
                    'frage_id' => $z['frage_id'],
                    'option_id' => $z['option_id'],
                    'wert' => $z['wert'],
                    'sonstiges' => $z['sonstiges'],
                    'user_id' => null,
                ])->values()->all());
            }

            // Je Frage zählen, wie viele Abgaben sie beantwortet haben (Basis für Prozente/„keine Angabe“)
            $jeFrage = [];
            foreach ($abgaben as $abgabe) {
                foreach (array_unique(array_column($abgabe, 'frage_id')) as $frageId) {
                    $jeFrage[$frageId] = ($jeFrage[$frageId] ?? 0) + 1;
                }
            }
            foreach ($jeFrage as $frageId => $anzahl) {
                DB::table('umfrage_fragen')->where('id', $frageId)->update(['beantwortet' => DB::raw('COALESCE(beantwortet, 0) + '.(int) $anzahl)]);
            }

            DB::table('umfrage_puffer')->where('umfrage_id', $umfrage->id)->delete();
            Umfrage::whereKey($umfrage->id)->increment('ausgewertet', count($abgaben));
        });

        $umfrage->refresh();
    }

    /**
     * Prüft die Eingaben gegen die Fragen und bildet die Antwortzeilen.
     *
     * @return array<int, array{frage_id: int, option_id: ?int, wert: ?string, sonstiges: bool}>
     */
    private function antwortZeilen(Umfrage $umfrage, array $antworten, array $sonstiges): array
    {
        $zeilen = [];
        $fehler = [];

        foreach ($umfrage->fragen as $nr => $frage) {
            $key = 'antworten.'.$frage->id;
            $eingabe = $antworten[$frage->id] ?? null;
            $sonst = trim((string) ($sonstiges[$frage->id] ?? ''));
            $sonst = $frage->erlaubtSonstiges() ? mb_substr($sonst, 0, 500) : '';
            $optionIds = $frage->optionen->pluck('id')->map(fn ($id) => (int) $id)->all();
            $beantwortet = false;

            switch ($frage->typ) {
                case UmfrageFrage::TEXT:
                    $text = trim((string) (is_array($eingabe) ? '' : $eingabe));
                    if (mb_strlen($text) > 2000) {
                        $fehler[$key] = 'Antwort zu Frage '.($nr + 1).' ist zu lang (max. 2000 Zeichen).';
                        break;
                    }
                    if ($text !== '') {
                        $zeilen[] = ['frage_id' => $frage->id, 'option_id' => null, 'wert' => $text, 'sonstiges' => false];
                        $beantwortet = true;
                    }
                    break;

                case UmfrageFrage::SKALA:
                    if ($eingabe !== null && $eingabe !== '') {
                        $wert = filter_var($eingabe, FILTER_VALIDATE_INT);
                        if (! in_array($wert, UmfrageFrage::SKALA_WERTE, true)) {
                            $fehler[$key] = 'Ungültiger Wert bei Frage '.($nr + 1).'.';
                            break;
                        }
                        $zeilen[] = ['frage_id' => $frage->id, 'option_id' => null, 'wert' => (string) $wert, 'sonstiges' => false];
                        $beantwortet = true;
                    }
                    break;

                case UmfrageFrage::EINFACH:
                case UmfrageFrage::JANEIN:
                    if (is_array($eingabe)) {
                        $fehler[$key] = 'Bei Frage '.($nr + 1).' ist nur eine Antwort möglich.';
                        break;
                    }
                    if ($eingabe === '__sonstiges') {
                        if ($sonst === '') {
                            $fehler[$key] = 'Bitte bei Frage '.($nr + 1).' „Sonstiges“ ausfüllen.';
                            break;
                        }
                        $zeilen[] = ['frage_id' => $frage->id, 'option_id' => null, 'wert' => $sonst, 'sonstiges' => true];
                        $beantwortet = true;
                    } elseif ($eingabe !== null && $eingabe !== '') {
                        if (! in_array((int) $eingabe, $optionIds, true)) {
                            $fehler[$key] = 'Ungültige Antwort bei Frage '.($nr + 1).'.';
                            break;
                        }
                        $zeilen[] = ['frage_id' => $frage->id, 'option_id' => (int) $eingabe, 'wert' => null, 'sonstiges' => false];
                        $beantwortet = true;
                    }
                    break;

                case UmfrageFrage::MEHRFACH:
                    $auswahl = collect(is_array($eingabe) ? $eingabe : ($eingabe !== null && $eingabe !== '' ? [$eingabe] : []));
                    $mitSonstiges = $auswahl->contains('__sonstiges');
                    $ids = $auswahl->reject(fn ($v) => $v === '__sonstiges')->map(fn ($v) => (int) $v)->unique();
                    if ($ids->diff($optionIds)->isNotEmpty()) {
                        $fehler[$key] = 'Ungültige Antwort bei Frage '.($nr + 1).'.';
                        break;
                    }
                    foreach ($ids as $id) {
                        $zeilen[] = ['frage_id' => $frage->id, 'option_id' => $id, 'wert' => null, 'sonstiges' => false];
                        $beantwortet = true;
                    }
                    if ($mitSonstiges || ($sonst !== '' && ! $auswahl->count())) {
                        if ($sonst === '') {
                            $fehler[$key] = 'Bitte bei Frage '.($nr + 1).' „Sonstiges“ ausfüllen.';
                            break;
                        }
                        $zeilen[] = ['frage_id' => $frage->id, 'option_id' => null, 'wert' => $sonst, 'sonstiges' => true];
                        $beantwortet = true;
                    }
                    break;
            }

            if (! isset($fehler[$key]) && $frage->pflicht && ! $beantwortet) {
                $fehler[$key] = 'Frage '.($nr + 1).' ist eine Pflichtfrage.';
            }
        }

        if ($fehler) {
            throw ValidationException::withMessages($fehler);
        }

        if ($zeilen === []) {
            throw ValidationException::withMessages(['umfrage' => 'Bitte mindestens eine Frage beantworten.']);
        }

        return $zeilen;
    }

    /* =====================================================================
     * Ergebnisse
     * ===================================================================== */

    public function anzahlTeilnahmen(Umfrage $umfrage): int
    {
        return DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->count();
    }

    public function teilnahmenOhneErsteller(Umfrage $umfrage): int
    {
        return DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)
            // geleerte Personen (gelöschte Konten) zählen weiter mit
            ->when($umfrage->created_by, fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $umfrage->created_by)))
            ->count();
    }

    /**
     * Stand der Teilnahme: wie viele der Berechtigten haben geantwortet.
     *
     * @return array{teilgenommen: int, berechtigt: int}
     */
    public function teilnahmeStand(Umfrage $umfrage): array
    {
        $berechtigte = $this->berechtigte($umfrage->theme)->pluck('id');
        $teilgenommen = DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->pluck('user_id');

        return [
            'teilgenommen' => $teilgenommen->count(),
            'berechtigt' => $berechtigte->merge($teilgenommen)->unique()->count(),
        ];
    }

    /**
     * Ob die Person die Ergebnisse sehen darf – und falls nicht, warum.
     *
     * @return array{darf: bool, grund: ?string}
     */
    public function ergebnisZugang(User $user, Umfrage $umfrage): array
    {
        if ($umfrage->anonym) {
            if (! $this->istErsteller($user, $umfrage) && ! $this->istBerechtigt($user, $umfrage->theme)) {
                return ['darf' => false, 'grund' => 'Kein Zugriff.'];
            }
            // Für alle gleich, auch für die erstellende Person: sonst ließe sich eine neue
            // Antwort durch Vergleichen zweier Zwischenstände ablesen.
            if (! $umfrage->istBeendet()) {
                return ['darf' => false, 'grund' => 'Ergebnisse anonymer Umfragen erscheinen für alle – auch für die erstellende Person – erst nach dem Ende.'];
            }
            // Die eigene Antwort der erstellenden Person zählt nicht mit – die kennt sie ja.
            if ($this->teilnahmenOhneErsteller($umfrage) < Umfrage::MINDEST_ANTWORTEN) {
                return ['darf' => false, 'grund' => 'Ergebnisse anonymer Umfragen gibt es erst ab '.Umfrage::MINDEST_ANTWORTEN.' Antworten (ohne die der erstellenden Person) – damit niemand erraten werden kann.'];
            }

            return ['darf' => true, 'grund' => null];
        }

        // Die erstellende Person sieht immer – `manage surveys` gibt dagegen keinen Einblick
        // in Ergebnisse oder Namen, nur Beenden und Löschen.
        if ($this->istErsteller($user, $umfrage)) {
            return ['darf' => true, 'grund' => null];
        }

        if (! $this->istBerechtigt($user, $umfrage->theme)) {
            return ['darf' => false, 'grund' => 'Kein Zugriff.'];
        }

        return match ($umfrage->ergebnisse_sichtbar) {
            Umfrage::ERGEBNISSE_SOFORT => ['darf' => true, 'grund' => null],
            Umfrage::ERGEBNISSE_NACH_ANTWORT => ($this->hatTeilgenommen($umfrage, $user) || $umfrage->istBeendet())
                ? ['darf' => true, 'grund' => null]
                : ['darf' => false, 'grund' => 'Die Ergebnisse sehen Sie nach Ihrer Antwort.'],
            default => $umfrage->istBeendet()
                ? ['darf' => true, 'grund' => null]
                : ['darf' => false, 'grund' => 'Die Ergebnisse werden nach dem Ende der Umfrage sichtbar.'],
        };
    }

    public function darfErgebnisseSehen(User $user, Umfrage $umfrage): bool
    {
        return $this->ergebnisZugang($user, $umfrage)['darf'];
    }

    /** Namen zu Antworten – nie bei anonymen Umfragen. */
    public function darfNamenSehen(User $user, Umfrage $umfrage): bool
    {
        if ($umfrage->anonym || ! $this->darfErgebnisseSehen($user, $umfrage)) {
            return false;
        }

        if ($this->istErsteller($user, $umfrage)) {
            return true;
        }

        return $this->istBerechtigt($user, $umfrage->theme) && $umfrage->namen_sichtbar === Umfrage::NAMEN_ALLE;
    }

    /**
     * Wer noch nicht teilgenommen hat – nur bei namentlichen Umfragen und nur für
     * Personen, die auch die Namen sehen dürfen. Bei anonymen Umfragen gibt es nur die Zahl.
     *
     * @return Collection<int, User>|null
     */
    public function fehlendeFuer(User $user, Umfrage $umfrage): ?Collection
    {
        if ($umfrage->anonym || ! $this->darfNamenSehen($user, $umfrage)) {
            return null;
        }

        return $this->fehlende($umfrage);
    }

    /** @return Collection<int, User> intern (Erinnerungen) */
    public function fehlende(Umfrage $umfrage): Collection
    {
        $teilgenommen = DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        return $this->berechtigte($umfrage->theme)->reject(fn (User $u) => in_array((int) $u->id, $teilgenommen, true))->values();
    }

    /**
     * Ergebnisse für die Anzeige und den Export. Gibt null zurück, wenn die Person sie nicht sehen darf.
     *
     * @return array|null [teilnahmen, namen, fragen => [...]]
     */
    public function ergebnisse(Umfrage $umfrage, User $user): ?array
    {
        if (! $this->darfErgebnisseSehen($user, $umfrage)) {
            return null;
        }

        $this->pufferAuswerten($umfrage);
        $namen = $this->darfNamenSehen($user, $umfrage);
        $umfrage->loadMissing('fragen.optionen');

        $antworten = UmfrageAntwort::query()
            ->where('umfrage_id', $umfrage->id)
            ->when($namen, fn ($q) => $q->with('user:id,name,deleted_at'))
            ->get(['id', 'frage_id', 'option_id', 'wert', 'sonstiges', 'user_id'])
            ->groupBy('frage_id');

        $teilnahmen = $umfrage->anonym ? (int) $umfrage->ausgewertet : $this->anzahlTeilnahmen($umfrage);
        $personName = fn (UmfrageAntwort $a) => $a->user?->name ?? 'Gelöschte:r Nutzer:in';

        $fragen = [];
        $maxBeantwortet = 0;
        foreach ($umfrage->fragen as $frage) {
            /** @var Collection<int, UmfrageAntwort> $liste */
            $liste = $antworten->get($frage->id, collect());
            // Wie viele haben diese Frage beantwortet? Basis aller Prozentangaben der Frage.
            if ($frage->typ !== UmfrageFrage::MEHRFACH) {
                $beantwortet = $liste->count(); // je Person genau eine Zeile
            } elseif ($umfrage->anonym) {
                $beantwortet = $frage->beantwortet ?? $teilnahmen; // beim Auswerten gezählt
            } else {
                $ohnePerson = $liste->whereNull('user_id');
                $beantwortet = $liste->whereNotNull('user_id')->pluck('user_id')->unique()->count()
                    + ($ohnePerson->isEmpty() ? 0 : $ohnePerson->groupBy(fn ($a) => $a->option_id ?? 'sonstiges')->map->count()->max());
            }
            $basis = max($beantwortet, 1);
            $maxBeantwortet = max($maxBeantwortet, $beantwortet);

            $eintrag = [
                'id' => $frage->id,
                'typ' => $frage->typ,
                'text' => $frage->text,
                'hinweis' => $frage->hinweis,
                'optionen' => [],
                'sonstiges' => [],
                'texte' => [],
                'skala' => null,
            ];

            if ($frage->hatOptionen()) {
                foreach ($frage->optionen as $option) {
                    $treffer = $liste->where('option_id', $option->id);
                    $eintrag['optionen'][] = [
                        'text' => $option->text,
                        'anzahl' => $treffer->count(),
                        'prozent' => (int) round($treffer->count() / $basis * 100),
                        'namen' => $namen ? $treffer->map($personName)->sort()->values()->all() : null,
                    ];
                }
                $sonst = $liste->where('sonstiges', true);
                if ($frage->erlaubtSonstiges() || $sonst->isNotEmpty()) {
                    $eintrag['optionen'][] = [
                        'text' => 'Sonstiges',
                        'anzahl' => $sonst->count(),
                        'prozent' => (int) round($sonst->count() / $basis * 100),
                        'namen' => $namen ? $sonst->map($personName)->sort()->values()->all() : null,
                        'ist_sonstiges' => true,
                    ];
                    $eintrag['sonstiges'] = $this->texte($sonst, $namen, $umfrage->anonym, $personName);
                }
            } elseif ($frage->typ === UmfrageFrage::SKALA) {
                $werte = $liste->pluck('wert')->map(fn ($w) => (int) $w);
                $verteilung = [];
                foreach (UmfrageFrage::SKALA_WERTE as $w) {
                    $treffer = $liste->filter(fn ($a) => (int) $a->wert === $w);
                    $verteilung[] = [
                        'wert' => $w,
                        'anzahl' => $treffer->count(),
                        'prozent' => $werte->count() ? (int) round($treffer->count() / $werte->count() * 100) : 0,
                        'namen' => $namen ? $treffer->map($personName)->sort()->values()->all() : null,
                    ];
                }
                $eintrag['skala'] = [
                    'min' => $frage->skala_min,
                    'max' => $frage->skala_max,
                    'anzahl' => $werte->count(),
                    'mittel' => $werte->count() ? round($werte->avg(), 1) : null,
                    'verteilung' => $verteilung,
                ];
            } else {
                $eintrag['texte'] = $this->texte($liste, $namen, $umfrage->anonym, $personName);
            }

            $eintrag['antworten'] = $beantwortet;
            $fragen[] = $eintrag;
        }

        // Altdaten/gelöschte Konten: nie weniger Teilnahmen als Antworten auf eine Frage
        $teilnahmen = max($teilnahmen, $maxBeantwortet);
        foreach ($fragen as &$eintrag) {
            $eintrag['ohne_angabe'] = max($teilnahmen - $eintrag['antworten'], 0);
        }
        unset($eintrag);

        return [
            'teilnahmen' => $teilnahmen,
            'namen' => $namen,
            'fragen' => $fragen,
        ];
    }

    /**
     * Freitexte: bei anonymen Umfragen gemischt, sonst nach Name sortiert.
     *
     * @return array<int, array{text: string, name: ?string}>
     */
    private function texte(Collection $liste, bool $namen, bool $anonym, \Closure $personName): array
    {
        $eintraege = $liste->map(fn (UmfrageAntwort $a) => [
            'text' => (string) $a->wert,
            'name' => $namen ? $personName($a) : null,
        ]);

        return ($anonym || ! $namen ? $eintraege->shuffle() : $eintraege->sortBy('name'))->values()->all();
    }

    /* =====================================================================
     * Verwalten
     * ===================================================================== */

    public function beenden(Umfrage $umfrage, User $user): void
    {
        if ($umfrage->istBeendet()) {
            return;
        }

        $umfrage->beendet_at = now();
        $umfrage->beendet_von = $user->id;
        $umfrage->version++;
        $umfrage->save();
    }

    /** Alle Antworten und Teilnahmen löschen – danach ist alles wieder bearbeitbar. */
    public function zuruecksetzen(Umfrage $umfrage): void
    {
        $bisher = User::whereIn('id', DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->whereNotNull('user_id')->pluck('user_id'))
            ->where('id', '!=', (int) $umfrage->created_by)
            ->get();

        DB::transaction(function () use ($umfrage) {
            UmfrageAntwort::where('umfrage_id', $umfrage->id)->delete();
            DB::table('umfrage_teilnahmen')->where('umfrage_id', $umfrage->id)->delete();
            DB::table('umfrage_puffer')->where('umfrage_id', $umfrage->id)->delete();
            DB::table('umfrage_fragen')->where('umfrage_id', $umfrage->id)->update(['beantwortet' => null]);
            $umfrage->ausgewertet = 0;
            $umfrage->texte_geaendert_at = null;
            $umfrage->texte_geaendert_von = null;
            $umfrage->version++;
            $umfrage->vorab_erinnert_at = null;
            $umfrage->save();
        });

        // Wer schon geantwortet hatte, muss erneut teilnehmen
        if ($bisher->isNotEmpty() && $umfrage->laeuft()) {
            Notification::send($bisher, new UmfrageZurueckgesetzt($umfrage));
        }
    }

    public function loeschen(Umfrage $umfrage): void
    {
        $umfrage->delete();
    }

    /* =====================================================================
     * Benachrichtigungen
     * ===================================================================== */

    /** Start ankündigen (einmal), sobald die Umfrage läuft. */
    public function startMelden(Umfrage $umfrage): void
    {
        if ($umfrage->start_gemeldet_at !== null || ! $umfrage->laeuft()) {
            return;
        }

        $empfaenger = $this->berechtigte($umfrage->theme)
            ->reject(fn (User $u) => (int) $u->id === (int) $umfrage->created_by);

        $umfrage->forceFill(['start_gemeldet_at' => now()])->saveQuietly();

        if ($empfaenger->isNotEmpty()) {
            Notification::send($empfaenger, new UmfrageGestartet($umfrage));
        }
    }

    public function darfHeuteErinnern(Umfrage $umfrage): bool
    {
        return $umfrage->laeuft() && ($umfrage->erinnert_at === null || ! $umfrage->erinnert_at->isToday());
    }

    /**
     * Manuelle Erinnerung an alle, die noch nicht geantwortet haben (höchstens einmal am Tag).
     * Gibt die Zahl der Empfänger zurück – bei anonymen Umfragen ohne Namen.
     */
    public function erinnern(Umfrage $umfrage): int
    {
        if (! $this->darfHeuteErinnern($umfrage)) {
            throw ValidationException::withMessages(['umfrage' => 'Heute wurde bereits erinnert.']);
        }

        $fehlende = $this->fehlende($umfrage)->reject(fn (User $u) => (int) $u->id === (int) $umfrage->created_by);
        $umfrage->forceFill(['erinnert_at' => now()])->saveQuietly();

        if ($fehlende->isNotEmpty()) {
            Notification::send($fehlende, new UmfrageErinnerung($umfrage));
        }

        return $fehlende->count();
    }

    /**
     * Zeitgesteuert (alle 5 Minuten): Start geplanter Umfragen melden und
     * einen Tag vor dem Ende an Fehlende erinnern.
     */
    public function faelligeBenachrichtigungen(): void
    {
        // Anonyme Abgaben beendeter Umfragen auswerten (Puffer → Antworten)
        Umfrage::query()->where('anonym', true)
            ->whereIn('id', DB::table('umfrage_puffer')->select('umfrage_id'))
            ->get()
            ->each(fn (Umfrage $u) => $this->pufferAuswerten($u));

        Umfrage::query()->laufend()->whereNull('start_gemeldet_at')->with('theme')->get()
            ->each(fn (Umfrage $u) => $this->startMelden($u));

        // Automatische Erinnerung nur tagsüber (07–20 Uhr), nie nachts
        if (now()->hour < 7 || now()->hour >= 20) {
            return;
        }

        Umfrage::query()->laufend()
            ->whereNull('vorab_erinnert_at')
            ->whereNotNull('ende_at')
            ->where('ende_at', '<=', now()->addDay())
            ->with('theme')
            ->get()
            ->each(function (Umfrage $umfrage) {
                $umfrage->forceFill(['vorab_erinnert_at' => now()])->saveQuietly();
                // Wer gerade erst gestartet hat (kürzer als ein Tag), bekommt keine zweite Meldung
                if ($umfrage->start_at->greaterThan(now()->subDay())) {
                    return;
                }
                $fehlende = $this->fehlende($umfrage)->reject(fn (User $u) => (int) $u->id === (int) $umfrage->created_by);
                if ($fehlende->isNotEmpty()) {
                    Notification::send($fehlende, new UmfrageErinnerung($umfrage, true));
                }
            });
    }

    /**
     * Hinweis beim Abschließen eines Themas: laufende Umfragen bleiben bis zu ihrem Ende offen.
     */
    public function abschlussHinweis(Theme $theme): string
    {
        $anzahl = $theme->umfragen()->laufend()->count();

        return match (true) {
            $anzahl === 1 => ' Die laufende Umfrage bleibt bis zu ihrem Ende geöffnet.',
            $anzahl > 1 => ' Die '.$anzahl.' laufenden Umfragen bleiben bis zu ihrem Ende geöffnet.',
            default => '',
        };
    }

    /* =====================================================================
     * Navigation
     * ===================================================================== */

    /**
     * Link zurück zum Thema – Meeting-Kontext, wenn die Umfrage dort angelegt wurde
     * und die Person das Meeting sehen darf, sonst die Gruppen-Themenseite.
     */
    public function themaUrl(Umfrage $umfrage, User $user): ?string
    {
        $theme = $umfrage->theme;

        if ($umfrage->meeting && $user->can('viewTheme', [$umfrage->meeting, $theme])) {
            return route('meetings.themes.show', [$umfrage->meeting, $theme]);
        }

        if ($theme->group && $user->groups_rel()->whereKey($theme->group_id)->exists()) {
            return url($theme->group->name.'/themes/'.$theme->id);
        }

        $meeting = $theme->meetings()->visibleTo($user)->orderByDesc('date')->first();

        return $meeting ? route('meetings.themes.show', [$meeting, $theme]) : null;
    }

    /**
     * Umfragen eines Themas, die die Person sehen darf.
     *
     * @return Collection<int, Umfrage>
     */
    public function fuerThema(Theme $theme, User $user): Collection
    {
        return $theme->umfragen()->with('ersteller')->latest('start_at')->get()
            ->filter(fn (Umfrage $u) => $this->darfSehen($user, $u->setRelation('theme', $theme)))
            ->map(function (Umfrage $u) use ($user) {
                $u->setAttribute('teilgenommen', $this->hatTeilgenommen($u, $user));
                $u->setAttribute('kann_antworten', ! $u->teilgenommen && $this->darfAntworten($user, $u));
                $u->setAttribute('stand', $this->teilnahmeStand($u));

                return $u;
            })
            ->values();
    }

    /**
     * Laufende Umfragen, an denen die Person noch nicht teilgenommen hat (Dashboard).
     *
     * @return Collection<int, Umfrage>
     */
    public function offeneFuer(User $user, int $limit = 8): Collection
    {
        return Umfrage::query()->laufend()->fuerPerson($user)
            ->whereDoesntHave('teilnehmende', fn ($q) => $q->where('users.id', $user->id))
            ->with('theme.group')
            ->orderByRaw('ende_at is null')
            ->orderBy('ende_at')
            ->limit(50)
            ->get()
            ->filter(fn (Umfrage $u) => $this->istBerechtigt($user, $u->theme))
            ->take($limit)
            ->values();
    }
}
