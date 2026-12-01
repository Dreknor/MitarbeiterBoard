<?php

namespace App\Services\Arbeitsblaetter;

use App\Models\Arbeitsblaetter\AbFassung;
use App\Models\Arbeitsblaetter\AbGeraet;
use App\Models\Arbeitsblaetter\AngepasstesBlatt;
use App\Models\Schueler;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Gekoppelte iPads der Kinder (Schulbegleitung ohne Board-Zugang).
 *
 * - Koppeln dürfen Personen mit `manage visual profiles` und Pädagog:innen der Klasse des Kindes
 *   mit `create adapted worksheets`; das Kind braucht ein aktives Sehprofil.
 * - QR-Code (kurzlebig) → beim Öffnen auf dem iPad entsteht das dauerhafte Geräte-Token (Cookie).
 *   Gespeichert wird nur der SHA-256 beider Tokens.
 * - Das Gerät sieht nur sein Kind: eigene Blätter (`erstellt_von_geraet_id`) und die Fassungen des Kindes.
 */
class AbGeraetService
{
    public const LISTE_FASSUNGEN = 10;

    public function __construct(private SehprofilService $profile)
    {
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function darfKoppeln(User $user, Schueler $kind): bool
    {
        if ($this->recht($user, 'manage visual profiles')) {
            return true;
        }

        return $this->recht($user, 'create adapted worksheets')
            && $kind->klasse_id
            && $user->paedKlassenIds()->contains((int) $kind->klasse_id);
    }

    /**
     * Neue Kopplung anfordern. Liefert [Gerät, Klartext-Kopplungstoken] oder eine Fehlermeldung.
     *
     * @return array{0: AbGeraet, 1: string}|string
     */
    public function kopplungStarten(Schueler $kind, User $user, ?string $name = null): array|string
    {
        if ($this->profile->wirksameWerte($kind) === null) {
            return 'Das Kind hat kein aktives Sehprofil – ein iPad kann erst danach gekoppelt werden.';
        }
        $this->abgelaufeneEntfernen($kind->id);

        $token = Str::random(48);
        $geraet = AbGeraet::create([
            'schueler_id' => $kind->id,
            'gekoppelt_von' => $user->id,
            'name' => mb_substr(trim((string) $name) ?: 'iPad', 0, 100),
            'kopplung_hash' => self::hash($token),
            'kopplung_bis' => now()->addMinutes(AbGeraet::KOPPLUNG_MINUTEN),
        ]);

        return [$geraet, $token];
    }

    /**
     * QR-Code auf dem iPad geöffnet: Kopplung abschließen. Liefert [Gerät, Klartext-Gerätetoken] oder null.
     *
     * @return array{0: AbGeraet, 1: string}|null
     */
    public function koppeln(string $kopplungToken): ?array
    {
        $geraet = AbGeraet::where('kopplung_hash', self::hash($kopplungToken))->first();
        if (! $geraet || $geraet->geloest_at || $geraet->token_hash || ! $geraet->kopplung_bis?->isFuture()) {
            return null;
        }

        $token = Str::random(64);
        $geraet->update([
            'kopplung_hash' => null,
            'kopplung_bis' => null,
            'token_hash' => self::hash($token),
            'gekoppelt_at' => now(),
            'zuletzt_genutzt_at' => now(),
        ]);

        return [$geraet, $token];
    }

    /** Gekoppeltes Gerät zum Cookie-Token (gelöste Geräte nie). */
    public function ausToken(?string $token): ?AbGeraet
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        return AbGeraet::with(['schueler.klasse', 'verantwortlich'])
            ->where('token_hash', self::hash($token))
            ->whereNull('geloest_at')
            ->first();
    }

    /** Warum das Gerät gerade nicht genutzt werden kann (null = nutzbar). */
    public function sperrgrund(AbGeraet $geraet): ?string
    {
        if (! $geraet->istGekoppelt() || ! $geraet->schueler || ! $geraet->verantwortlich) {
            return 'nicht_eingerichtet';
        }
        if ($this->profile->wirksameWerte($geraet->schueler) === null) {
            return 'kein_profil';
        }

        return null;
    }

    /** Nutzung merken (höchstens einmal pro Stunde schreiben). */
    public function genutzt(AbGeraet $geraet): void
    {
        if (! $geraet->zuletzt_genutzt_at || $geraet->zuletzt_genutzt_at->lt(now()->subHour())) {
            AbGeraet::whereKey($geraet->id)->update(['zuletzt_genutzt_at' => now()]);
        }
    }

    public function loesen(AbGeraet $geraet): void
    {
        $geraet->update(['geloest_at' => now(), 'kopplung_hash' => null, 'token_hash' => null]);
    }

    /** Gekoppelte und auf Kopplung wartende Geräte eines Kindes. */
    public function geraeteFuer(int $schuelerId): Collection
    {
        $this->abgelaufeneEntfernen($schuelerId);

        return AbGeraet::with('verantwortlich')
            ->where('schueler_id', $schuelerId)
            ->whereNull('geloest_at')
            ->orderBy('id')
            ->get();
    }

    /** @return array<string, mixed> */
    public function alsArray(AbGeraet $geraet): array
    {
        return [
            'id' => $geraet->id,
            'name' => $geraet->name,
            'gekoppelt' => $geraet->istGekoppelt(),
            'gekoppelt_at' => $geraet->gekoppelt_at?->format('d.m.Y'),
            'zuletzt' => $geraet->zuletzt_genutzt_at?->format('d.m.Y H:i'),
            'kopplung_bis' => $geraet->kopplung_bis?->format('H:i'),
            'verantwortlich' => $geraet->verantwortlich?->name,
        ];
    }

    /** Hat das Gerät dieses Blatt erzeugt? (Nur dann darf es Status/Abbildungen sehen und speichern.) */
    public function blattGehoert(AbGeraet $geraet, AngepasstesBlatt $blatt): bool
    {
        return (int) $blatt->erstellt_von_geraet_id === (int) $geraet->id && ! $blatt->trashed();
    }

    /**
     * Die letzten Fassungen des Kindes (auch von Lehrkräften erzeugte) freigegebener Blätter.
     *
     * @return Collection<int, AbFassung>
     */
    public function letzteFassungen(AbGeraet $geraet, int $anzahl = self::LISTE_FASSUNGEN): Collection
    {
        return AbFassung::with('blatt')
            ->where('schueler_id', $geraet->schueler_id)
            ->whereHas('blatt', fn ($q) => $q->whereNull('deleted_at')->where('status', AngepasstesBlatt::FREIGEGEBEN))
            ->orderByDesc('updated_at')
            ->limit($anzahl)
            ->get();
    }

    /** Fassung des Kindes für das Gerät – veraltete werden ohne KI neu gesetzt. */
    public function fassungFuerGeraet(AbGeraet $geraet, AbFassung $fassung): ?AbFassung
    {
        $blatt = $fassung->blatt;
        if ((int) $fassung->schueler_id !== (int) $geraet->schueler_id || ! $blatt || $blatt->trashed() || ! $blatt->istFreigegeben()) {
            return null;
        }

        return app(AbAusgabeService::class)->fassung($blatt, $geraet->schueler, null, $geraet->verantwortlich);
    }

    private function abgelaufeneEntfernen(int $schuelerId): void
    {
        AbGeraet::where('schueler_id', $schuelerId)
            ->whereNull('token_hash')
            ->whereNull('geloest_at')
            ->where('kopplung_bis', '<', now())
            ->delete();
    }

    private function recht(User $user, string $recht): bool
    {
        try {
            return $user->hasPermissionTo($recht);
        } catch (\Throwable) {
            return false;
        }
    }
}
