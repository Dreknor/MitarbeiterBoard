<?php

namespace App\Http\Controllers\Arbeitsblaetter;

use App\Exceptions\VersionKonfliktException;
use App\Http\Controllers\Controller;
use App\Jobs\Arbeitsblaetter\AbFassungenErzeugen;
use App\Models\Arbeitsblaetter\AbFassung;
use App\Models\Arbeitsblaetter\AbGeraet;
use App\Models\Arbeitsblaetter\AngepasstesBlatt;
use App\Services\Arbeitsblaetter\AbAusgabeService;
use App\Services\Arbeitsblaetter\AbGeraetService;
use App\Services\Arbeitsblaetter\AbKiBudget;
use App\Services\Arbeitsblaetter\AbQuellenFehler;
use App\Services\Arbeitsblaetter\AbQuellenService;
use App\Services\Arbeitsblaetter\AngepasstesBlattService;
use App\Services\Arbeitsblaetter\Ki\AbErkenner;
use App\Support\AbStruktur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * „Blatt anpassen“ auf dem gekoppelten iPad eines Kindes (Schulbegleitung ohne Board-Zugang).
 *
 * Ablauf wie im Schnellmodus: fotografieren → KI-Erkennung → Bildprüfung → Freigabe ohne Lehrkraft →
 * Fassung nach dem Sehprofil des Kindes → PDF öffnen und per AirPrint drucken. Ersteller der Blätter
 * ist die Person, die das iPad gekoppelt hat; das Gerät sieht nur eigene Blätter und die Fassungen
 * seines Kindes. Zugang über die Middleware `ab.geraet` (Cookie-Token).
 */
class AbGeraetController extends Controller
{
    public function __construct(
        private AbGeraetService $geraete,
        private AngepasstesBlattService $service,
    ) {
    }

    /** QR-Code geöffnet: Kopplung abschließen, Geräte-Token als dauerhaftes httpOnly-Cookie setzen. */
    public function koppeln(string $token)
    {
        $ergebnis = $this->geraete->koppeln($token);
        if (! $ergebnis) {
            return response()->view('arbeitsblaetter.geraet.hinweis', ['grund' => 'kopplung_ungueltig'], 410);
        }
        [, $geraeteToken] = $ergebnis;

        return redirect()->route('ab-geraet.start')
            ->withCookie(cookie()->forever(AbGeraet::COOKIE, $geraeteToken, null, null, null, true, false, 'lax'));
    }

    public function start(Request $request)
    {
        $geraet = $this->geraet($request);

        return view('arbeitsblaetter.geraet.start', [
            'geraet' => $geraet,
            'kind' => $geraet->schueler,
            'sperrgrund' => $this->kiSperrgrund(),
            'maxSeiten' => (int) config('arbeitsblaetter.max_seiten', 10),
            'endungen' => AbQuellenService::ERLAUBTE_ENDUNGEN,
            'fassungen' => $this->geraete->letzteFassungen($geraet)->map(fn (AbFassung $f) => [
                'id' => $f->id,
                'titel' => $f->blatt?->titel ?: 'Arbeitsblatt',
                'datum' => $f->updated_at?->format('d.m.Y'),
                'url' => route('ab-geraet.fassung', $f->id),
            ])->values(),
        ]);
    }

    /** Fotos/Datei hochladen → Blatt für das Kind des Geräts anlegen und Erkennung starten. */
    public function store(Request $request): JsonResponse
    {
        $geraet = $this->geraet($request);
        $max = (int) config('arbeitsblaetter.max_seiten', 10);
        $daten = $request->validate([
            'art' => 'nullable|in:kamera,upload',
            'dateien' => 'required|array|max:'.$max,
            'dateien.*' => 'file|mimes:'.AbQuellenService::ERLAUBTE_ENDUNGEN.'|max:'.config('arbeitsblaetter.max_upload_kb', 20480),
        ], [
            'dateien.required' => 'Bitte zuerst das Blatt fotografieren.',
            'dateien.max' => 'Höchstens '.$max.' Seiten pro Blatt.',
            'dateien.*.mimes' => 'Erlaubt sind Fotos (JPG/PNG), PDF und Word.',
            'dateien.*.max' => 'Eine Datei darf höchstens 20 MB groß sein.',
        ]);

        if ($grund = $this->kiSperrgrund()) {
            throw ValidationException::withMessages(['dateien' => $grund]);
        }

        try {
            $blatt = $this->service->ausUploads(
                ['schnell_ziele' => ['kinder' => [$geraet->schueler_id], 'vorlagen' => []], 'erstellt_von_geraet_id' => $geraet->id],
                $request->file('dateien', []),
                $daten['art'] ?? 'kamera',
                $geraet->verantwortlich,
            );
        } catch (AbQuellenFehler $e) {
            throw ValidationException::withMessages(['dateien' => $e->getMessage()]);
        }

        return $this->sofort(response()->json(['url' => route('ab-geraet.blatt', $blatt->id), 'id' => $blatt->id]));
    }

    /** Statusseite: Erkennung abwarten → Bildprüfung → fertige Fassung drucken. */
    public function blatt(Request $request, int $blatt)
    {
        $geraet = $this->geraet($request);
        $blatt = $this->eigenesBlatt($geraet, $blatt);

        return view('arbeitsblaetter.geraet.blatt', [
            'kind' => $geraet->schueler,
            'blatt' => $blatt,
            'daten' => $this->blattArray($blatt),
            'fertig' => $blatt->istFreigegeben() ? $this->ergebnis($geraet, $blatt) : null,
        ]);
    }

    public function daten(Request $request, int $blatt): JsonResponse
    {
        $blatt = $this->eigenesBlatt($this->geraet($request), $blatt);

        return response()->json(['blatt' => $this->blattArray($blatt)]);
    }

    /** Struktur speichern (ausgeschnittene Abbildungen, „Weglassen“ in der Bildprüfung). */
    public function speichern(Request $request, int $blatt): JsonResponse
    {
        $blatt = $this->eigenesBlatt($this->geraet($request), $blatt);
        $daten = $request->validate(['version' => 'required|integer', 'struktur' => 'required|array']);
        abort_if($blatt->istFreigegeben(), 409, 'Das Blatt ist schon fertig.');
        if ($fehler = AbStruktur::pruefen($daten['struktur'])) {
            return response()->json(['message' => implode(' ', $fehler)], 422);
        }

        try {
            $blatt = $this->service->speichern($blatt, $daten['struktur'], $daten['version']);
        } catch (VersionKonfliktException) {
            return response()->json(['message' => 'Das Blatt wurde zwischenzeitlich geändert. Bitte neu laden.', 'blatt' => $this->blattArray($blatt->fresh())], 409);
        }

        return response()->json(['blatt' => $this->blattArray($blatt)]);
    }

    public function abbildungStore(Request $request, int $blatt): JsonResponse
    {
        $blatt = $this->eigenesBlatt($this->geraet($request), $blatt);
        abort_if($blatt->istFreigegeben(), 409, 'Das Blatt ist schon fertig.');
        $request->validate(['bild' => 'required|file|mimes:png,jpg,jpeg|max:10240']);

        $media = $this->service->abbildungSpeichern($blatt, $request->file('bild'), $request->boolean('feinschnitt'));
        abort_unless($media, 422, 'Die Abbildung konnte nicht gespeichert werden.');

        return response()->json(['id' => $media->id, 'url' => route('ab-geraet.abbildung', [$blatt->id, $media->id])]);
    }

    public function original(Request $request, int $blatt, int $media)
    {
        return $this->mediaAntwort($this->eigenesBlatt($this->geraet($request), $blatt), $media, AngepasstesBlatt::ORIGINALE);
    }

    public function abbildung(Request $request, int $blatt, int $media)
    {
        return $this->mediaAntwort($this->eigenesBlatt($this->geraet($request), $blatt), $media, AngepasstesBlatt::ABBILDUNGEN);
    }

    /** Ohne Queue-Worker startet die geöffnete Seite die Erkennung mit dieser (lange laufenden) Anfrage. */
    public function erkennenAusfuehren(Request $request, int $blatt): JsonResponse
    {
        $blatt = $this->eigenesBlatt($this->geraet($request), $blatt);
        @ignore_user_abort(true);
        @set_time_limit(0);
        $this->service->erkennungAusfuehren($blatt);

        return response()->json(['blatt' => $this->blattArray($blatt->fresh())]);
    }

    /** Abschließen: ohne Lehrkraft freigeben (ungeprüft), Fassung des Kindes setzen, in der Nextcloud ablegen. */
    public function fertig(Request $request, int $blatt): JsonResponse
    {
        $geraet = $this->geraet($request);
        $blatt = $this->eigenesBlatt($geraet, $blatt);
        $request->validate(['version' => 'required|integer']);
        if ($blatt->status === AngepasstesBlatt::ERKENNUNG) {
            return response()->json(['message' => 'Die Erkennung läuft noch.'], 409);
        }
        if (empty($blatt->strukturGueltig()['bausteine'])) {
            return response()->json(['message' => 'Auf dem Blatt wurde nichts erkannt – bitte noch einmal fotografieren oder eine Lehrkraft ansprechen.'], 422);
        }

        $neu = ! $blatt->istFreigegeben();
        try {
            $this->service->versionPruefen($blatt, $request->input('version'));
            if ($neu) {
                $this->service->freigeben($blatt, null);
            }
        } catch (VersionKonfliktException) {
            return response()->json(['message' => 'Das Blatt wurde zwischenzeitlich geändert. Bitte neu laden.'], 409);
        }

        $ergebnis = $this->ergebnis($geraet, $blatt->fresh());
        if ($neu && $ergebnis['fassungen'] && app(AbAusgabeService::class)->nextcloudAktiv()) {
            AbFassungenErzeugen::dispatch($blatt->id, [$geraet->schueler_id], [], $geraet->gekoppelt_von, true);
        }

        return response()->json($ergebnis);
    }

    /** PDF einer Fassung des Kindes (inline zum Drucken); veraltete Fassungen werden neu gesetzt. */
    public function fassung(Request $request, AbFassung $fassung)
    {
        $geraet = $this->geraet($request);
        $fassung = $this->geraete->fassungFuerGeraet($geraet, $fassung);
        abort_unless($fassung, 404);
        $inhalt = app(AbAusgabeService::class)->pdfInhalt($fassung);
        abort_if($inhalt === null, 404);

        $name = str_replace(['"', '/', '\\'], '', ($fassung->blatt->titel ?: 'Arbeitsblatt').' – '.$geraet->schueler->vorname).'.pdf';

        return response($inhalt, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.Str::ascii($name).'"; filename*=UTF-8\'\''.rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ─── intern ───────────────────────────────────────────────────────────────

    private function geraet(Request $request): AbGeraet
    {
        $geraet = $request->attributes->get('abGeraet');
        abort_unless($geraet instanceof AbGeraet, 403);

        return $geraet;
    }

    private function eigenesBlatt(AbGeraet $geraet, int $id): AngepasstesBlatt
    {
        $blatt = AngepasstesBlatt::find($id);
        abort_unless($blatt && $this->geraete->blattGehoert($geraet, $blatt), 404);
        if ($blatt->status === AngepasstesBlatt::ERKENNUNG && $this->service->haengendeErkennungenBeenden($blatt)) {
            $blatt->refresh();
        }

        return $blatt;
    }

    private function kiSperrgrund(): ?string
    {
        if (! app(AbErkenner::class)->konfiguriert()) {
            return 'Die automatische Erkennung ist nicht eingerichtet – bitte eine Lehrkraft ansprechen.';
        }
        if (app(AbKiBudget::class)->sperrgrund()) {
            return 'Heute nicht möglich – das Kontingent für die Erkennung ist aufgebraucht. Bitte eine Lehrkraft ansprechen.';
        }

        return null;
    }

    /** Fassung des Kindes mit Links zum Ansehen/Drucken. */
    private function ergebnis(AbGeraet $geraet, AngepasstesBlatt $blatt): array
    {
        $fassungen = app(AbAusgabeService::class)->erzeugen($blatt, [$geraet->schueler_id], [], $geraet->verantwortlich);

        return [
            'fassungen' => $fassungen->map(fn (AbFassung $f) => [
                'id' => $f->id,
                'empfaenger' => $f->empfaenger,
                'pdf' => route('ab-geraet.fassung', $f->id).'?download=1',
                'ansehen' => route('ab-geraet.fassung', $f->id),
                'docx' => null,
            ])->values()->all(),
            'hinweise' => array_values(array_merge((array) $blatt->ki_hinweise, array_column(AbStruktur::pruefhinweise($blatt->strukturGueltig()), 'text'))),
            'titel' => $blatt->titel,
        ];
    }

    private function blattArray(AngepasstesBlatt $blatt): array
    {
        return [
            'id' => $blatt->id,
            'titel' => $blatt->titel,
            'status' => $blatt->status,
            'version' => (int) $blatt->version,
            'struktur' => $blatt->strukturGueltig(),
            'fehler' => $blatt->fehler,
            'erkennung_wartet' => $this->service->erkennungWartet($blatt),
            'originale' => $blatt->getMedia(AngepasstesBlatt::ORIGINALE)->map(fn (Media $m) => [
                'id' => $m->id,
                'url' => route('ab-geraet.original', [$blatt->id, $m->id]),
                'mime' => (string) ($m->getCustomProperty('mime') ?: $m->mime_type),
            ])->values(),
            'abbildungen' => $blatt->getMedia(AngepasstesBlatt::ABBILDUNGEN)->mapWithKeys(fn (Media $m) => [
                $m->id => route('ab-geraet.abbildung', [$blatt->id, $m->id]),
            ]),
            'urls' => [
                'daten' => route('ab-geraet.daten', $blatt->id),
                'speichern' => route('ab-geraet.speichern', $blatt->id),
                'abbildung' => route('ab-geraet.abbildung.store', $blatt->id),
                'ausfuehren' => route('ab-geraet.ausfuehren', $blatt->id),
            ],
        ];
    }

    private function mediaAntwort(AngepasstesBlatt $blatt, int $mediaId, string $sammlung)
    {
        /** @var Media|null $media */
        $media = $blatt->getMedia($sammlung)->firstWhere('id', $mediaId);
        abort_unless($media && is_file($media->getPath()), 404);

        return response()->file($media->getPath(), [
            'Content-Type' => (string) ($media->getCustomProperty('mime') ?: $media->mime_type ?: 'application/octet-stream'),
            'Content-Disposition' => 'inline; filename="'.Str::ascii(str_replace('"', '', $media->file_name)).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** Wie im Schnellmodus: ohne Queue-Worker muss der Browser die Antwort sofort als vollständig erkennen. */
    private function sofort(JsonResponse $antwort): JsonResponse
    {
        if (config('queue.default') === 'sync') {
            $antwort->headers->set('Content-Length', (string) strlen((string) $antwort->getContent()));
            $antwort->headers->set('Connection', 'close');
        }

        return $antwort;
    }
}
