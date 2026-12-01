<?php

namespace App\Http\Controllers\Arbeitsblaetter;

use App\Http\Controllers\Controller;
use App\Models\Arbeitsblaetter\AbGeraet;
use App\Models\Arbeitsblaetter\AbProfilVorlage;
use App\Models\Arbeitsblaetter\AngepasstesBlatt;
use App\Models\Arbeitsblaetter\Sehprofil;
use App\Models\Schueler;
use App\Services\Arbeitsblaetter\AbGeraetService;
use App\Services\Arbeitsblaetter\AbSatzService;
use App\Services\Arbeitsblaetter\SehprofilService;
use App\Support\AbProfil;
use App\Support\QrCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sehprofile je Klasse/Kind und Profil-Vorlagen. Anzeigen: alle mit `create adapted worksheets`,
 * pflegen: `manage visual profiles` (SehprofilPolicy). Live-Beispielblatt mit dem Profil.
 */
class AbProfilController extends Controller
{
    public function __construct(private SehprofilService $profile)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Sehprofil::class);
        $user = $request->user();
        $klassen = $this->profile->klassenFuer($user);
        $klasseId = (int) $request->query('klasse', 0);
        if ($klasseId && ! $klassen->contains('id', $klasseId)) {
            abort(403);
        }

        $schueler = $klasseId
            ? Schueler::where('klasse_id', $klasseId)->orderBy('nachname')->orderBy('vorname')->get()
            : $this->profile->kinderMitProfil($klassen->pluck('id')->all());
        $profile = Sehprofil::with('vorlage')->whereIn('schueler_id', $schueler->pluck('id'))->get()->keyBy('schueler_id');

        return view('arbeitsblaetter.profile', [
            'klassen' => $klassen,
            'klasseId' => $klasseId,
            'schueler' => $schueler,
            'profile' => $profile->map(fn (Sehprofil $p) => [
                'vorlage_id' => $p->vorlage_id,
                'aktiv' => (bool) $p->aktiv,
                'werte' => $p->wirksameWerte(),
                'kurz' => AbProfil::kurz($p->wirksameWerte()),
                'geaendert' => $p->updated_at?->format('d.m.Y'),
            ]),
            'vorlagen' => $this->profile->vorlagen(),
            'darfPflegen' => $user->can('manage', Sehprofil::class),
            'koppelbar' => $schueler->filter(fn ($s) => app(AbGeraetService::class)->darfKoppeln($user, $s))->pluck('id')->values(),
            'geraeteAnzahl' => AbGeraet::whereIn('schueler_id', $schueler->pluck('id'))->whereNotNull('token_hash')->whereNull('geloest_at')
                ->selectRaw('schueler_id, count(*) as anzahl')->groupBy('schueler_id')->pluck('anzahl', 'schueler_id'),
            'felder' => AbProfil::FELDER,
            'standard' => AbProfil::standard(),
            'schriften' => collect(AbProfil::SCHRIFTEN)->mapWithKeys(fn ($name, $schluessel) => [$schluessel => \App\Services\Arbeitsblaetter\AbSatzService::schriftLabel($schluessel)])->all(),
            'farbschemata' => collect(AbProfil::FARBSCHEMATA)->map(fn ($f) => $f['label'])->all(),
            'lineaturen' => AbProfil::LINEATUREN,
        ]);
    }

    public function speichern(Request $request, Schueler $schueler): JsonResponse
    {
        $this->authorize('manage', Sehprofil::class);
        $this->klasseErlaubt($request, $schueler);
        $daten = $request->validate([
            'vorlage_id' => 'nullable|integer|exists:ab_profil_vorlagen,id',
            'aktiv' => 'required|boolean',
            'werte' => 'required|array',
        ]);

        $profil = $this->profile->speichern($schueler, $daten['vorlage_id'] ?? null, $this->nurFelder($daten['werte']), (bool) $daten['aktiv'], $request->user());

        return response()->json([
            'profil' => [
                'vorlage_id' => $profil->vorlage_id,
                'aktiv' => (bool) $profil->aktiv,
                'werte' => $profil->wirksameWerte(),
                'kurz' => AbProfil::kurz($profil->wirksameWerte()),
                'geaendert' => $profil->updated_at?->format('d.m.Y'),
            ],
            'meldung' => 'Profil von '.$schueler->vorname.' gespeichert.',
        ]);
    }

    public function entfernen(Request $request, Schueler $schueler): JsonResponse
    {
        $this->authorize('manage', Sehprofil::class);
        $this->klasseErlaubt($request, $schueler);
        $this->profile->entfernen($schueler);

        return response()->json(['meldung' => 'Profil entfernt.']);
    }

    /** Live-Beispielblatt mit den (noch nicht gespeicherten) Werten. */
    public function vorschau(Request $request)
    {
        $this->authorize('viewAny', Sehprofil::class);
        $daten = $request->validate(['werte' => 'required|array']);

        $beispiel = new AngepasstesBlatt(['titel' => 'Beispiel: Brüche']);
        $struktur = [
            'seiten' => 1,
            'bausteine' => [
                ['typ' => 'anweisung', 'text' => 'Ergänze die fehlenden Zahlen.'],
                ['typ' => 'aufgabe', 'nummer' => '1', 'inhalt' => [['typ' => 'text', 'text' => '3/4 = '], ['typ' => 'luecke', 'laenge' => 3], ['typ' => 'text', 'text' => ' /8']]],
                ['typ' => 'ankreuzen', 'frage' => 'Ist 1/2 größer als 1/3?', 'optionen' => ['ja', 'nein']],
                ['typ' => 'tabelle', 'kopfzeile' => true, 'zeilen' => [['Bruch', 'Dezimalzahl'], ['1/2', ''], ['1/4', '']]],
                ['typ' => 'schreiblinien', 'anzahl' => 2],
            ],
        ];

        $html = app(AbSatzService::class)->html($beispiel, AbProfil::normalisieren($this->nurFelder($daten['werte'])), 'html', $struktur);

        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'X-Frame-Options' => 'SAMEORIGIN']);
    }

    // ─── Vorlagen ─────────────────────────────────────────────────────────────

    public function vorlageSpeichern(Request $request, ?AbProfilVorlage $vorlage = null): JsonResponse
    {
        $this->authorize('manage', Sehprofil::class);
        $daten = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('ab_profil_vorlagen', 'name')->ignore($vorlage?->id)],
            'werte' => 'required|array',
        ]);
        $vorlage = $this->profile->vorlageSpeichern($vorlage, $daten['name'], $this->nurFelder($daten['werte']));

        return response()->json([
            'vorlage' => ['id' => $vorlage->id, 'name' => $vorlage->name, 'werte' => $vorlage->wirksameWerte(), 'kurz' => AbProfil::kurz($vorlage->wirksameWerte())],
            'meldung' => 'Vorlage „'.$vorlage->name.'“ gespeichert.',
        ]);
    }

    public function vorlageLoeschen(AbProfilVorlage $vorlage): JsonResponse
    {
        $this->authorize('manage', Sehprofil::class);
        $fehler = $this->profile->vorlageLoeschen($vorlage);
        if ($fehler) {
            return response()->json(['message' => $fehler], 422);
        }

        return response()->json(['meldung' => 'Vorlage gelöscht.']);
    }

    // ─── iPad der Schulbegleitung koppeln ─────────────────────────────────────

    /** Gekoppelte und wartende iPads eines Kindes. */
    public function geraete(Request $request, Schueler $schueler, AbGeraetService $geraete): JsonResponse
    {
        abort_unless($geraete->darfKoppeln($request->user(), $schueler), 403);

        return response()->json(['geraete' => $geraete->geraeteFuer($schueler->id)->map(fn ($g) => $geraete->alsArray($g))->values()]);
    }

    /** Neue Kopplung: QR-Code (gilt {@see AbGeraet::KOPPLUNG_MINUTEN} Minuten) zum Öffnen auf dem iPad. */
    public function geraetKoppeln(Request $request, Schueler $schueler, AbGeraetService $geraete): JsonResponse
    {
        abort_unless($geraete->darfKoppeln($request->user(), $schueler), 403);
        $daten = $request->validate(['name' => 'nullable|string|max:100']);

        $ergebnis = $geraete->kopplungStarten($schueler, $request->user(), $daten['name'] ?? null);
        if (is_string($ergebnis)) {
            return response()->json(['message' => $ergebnis], 422);
        }
        [$geraet, $token] = $ergebnis;
        $url = route('ab-geraet.koppeln', $token);

        return response()->json([
            'url' => $url,
            'qr' => QrCode::dataUri($url, 260),
            'bis' => $geraet->kopplung_bis->format('H:i'),
            'geraete' => $geraete->geraeteFuer($schueler->id)->map(fn ($g) => $geraete->alsArray($g))->values(),
        ]);
    }

    public function geraetLoesen(Request $request, AbGeraet $geraet, AbGeraetService $geraete): JsonResponse
    {
        abort_unless($geraet->schueler && $geraete->darfKoppeln($request->user(), $geraet->schueler), 403);
        $geraete->loesen($geraet);

        return response()->json([
            'meldung' => 'Die Kopplung wurde gelöst – das iPad kann keine Blätter mehr anpassen.',
            'geraete' => $geraete->geraeteFuer($geraet->schueler_id)->map(fn ($g) => $geraete->alsArray($g))->values(),
        ]);
    }

    private function nurFelder(array $werte): array
    {
        return array_intersect_key($werte, AbProfil::FELDER);
    }

    /** Ohne Sonderrecht „alle Klassen“ nur Kinder der eigenen Klassen. */
    private function klasseErlaubt(Request $request, Schueler $schueler): void
    {
        $klassen = $this->profile->klassenFuer($request->user())->pluck('id')->all();
        abort_unless($schueler->klasse_id && in_array((int) $schueler->klasse_id, array_map('intval', $klassen), true), 403);
    }
}
