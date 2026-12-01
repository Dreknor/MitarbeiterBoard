<?php

namespace App\Http\Controllers;

use App\Exceptions\VersionKonfliktException;
use App\Exports\UmfrageErgebnisseExport;
use App\Http\Requests\UmfrageRequest;
use App\Models\Meeting;
use App\Models\Theme;
use App\Models\Umfragen\Umfrage;
use App\Models\Umfragen\UmfrageFrage;
use App\Services\Umfragen\UmfrageService;
use App\Support\PdfLayout;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Umfragen in Themen. Regeln im UmfrageService, Zugriff über UmfragePolicy.
 */
class UmfrageController extends Controller
{
    public function __construct(private UmfrageService $umfragen)
    {
    }

    /**
     * GET themen/{theme}/umfragen/neu[?meeting=] – Editor für eine neue Umfrage.
     */
    public function create(Request $request, Theme $theme): View
    {
        $this->authorize('create', [Umfrage::class, $theme]);
        $meeting = $this->meetingAusAnfrage($request, $theme);

        return view('umfragen.editor', [
            'theme' => $theme,
            'meeting' => $meeting,
            'umfrage' => null,
            'gesperrt' => false,
            'daten' => $this->editorDaten(null),
            'zurueck' => $meeting
                ? route('meetings.themes.show', [$meeting, $theme])
                : ($theme->group ? url($theme->group->name.'/themes/'.$theme->id) : url('/')),
        ]);
    }

    /**
     * POST themen/{theme}/umfragen (JSON)
     */
    public function store(UmfrageRequest $request, Theme $theme): JsonResponse
    {
        $this->authorize('create', [Umfrage::class, $theme]);
        $meeting = $this->meetingAusAnfrage($request, $theme);

        $umfrage = $this->umfragen->anlegen($theme, $request->user(), $request->validated(), $meeting);

        session()->flash('Meldung', $umfrage->laeuft() ? 'Die Umfrage läuft. Alle Teilnehmenden wurden benachrichtigt.' : 'Die Umfrage ist geplant und startet am '.$umfrage->start_at->format('d.m.Y \u\m H:i').' Uhr.');
        session()->flash('type', 'success');

        return response()->json(['redirect' => route('umfragen.show', $umfrage)], 201);
    }

    public function show(Request $request, Umfrage $umfrage): View
    {
        $this->authorize('view', $umfrage);
        $user = $request->user();
        $umfrage->load(['fragen.optionen', 'theme.group', 'meeting', 'ersteller']);

        $teilgenommen = $this->umfragen->hatTeilgenommen($umfrage, $user);
        $darfAntworten = $user->can('answer', $umfrage);

        return view('umfragen.show', [
            'umfrage' => $umfrage,
            'teilgenommen' => $teilgenommen,
            'darfAntworten' => $darfAntworten,
            'formularZeigen' => $darfAntworten && (! $teilgenommen || $request->boolean('aendern')),
            'eigene' => $this->umfragen->eigeneAntworten($umfrage, $user),
            'zugang' => $this->umfragen->ergebnisZugang($user, $umfrage),
            'ergebnisse' => $this->umfragen->ergebnisse($umfrage, $user),
            'stand' => $this->umfragen->teilnahmeStand($umfrage),
            'fehlende' => $this->umfragen->fehlendeFuer($user, $umfrage),
            'istErsteller' => $this->umfragen->istErsteller($user, $umfrage),
            'hatAntworten' => $this->umfragen->hatAntworten($umfrage),
            'darfHeuteErinnern' => $this->umfragen->darfHeuteErinnern($umfrage),
            'berechtigt' => $this->umfragen->istBerechtigt($user, $umfrage->theme),
            'zurueck' => $this->umfragen->themaUrl($umfrage, $user),
        ]);
    }

    public function edit(Request $request, Umfrage $umfrage): View
    {
        $this->authorize('update', $umfrage);
        $umfrage->load(['fragen.optionen', 'theme.group', 'meeting']);

        return view('umfragen.editor', [
            'theme' => $umfrage->theme,
            'meeting' => $umfrage->meeting,
            'umfrage' => $umfrage,
            'gesperrt' => $this->umfragen->hatAntworten($umfrage),
            'daten' => $this->editorDaten($umfrage),
            'zurueck' => route('umfragen.show', $umfrage),
        ]);
    }

    /**
     * PUT umfragen/{umfrage} (JSON, mit `version`)
     */
    public function update(UmfrageRequest $request, Umfrage $umfrage): JsonResponse
    {
        $this->authorize('update', $umfrage);

        try {
            $umfrage = $this->umfragen->aktualisieren($umfrage, $request->validated(), (int) $request->input('version'), $request->user());
        } catch (VersionKonfliktException) {
            return response()->json([
                'message' => 'Die Umfrage wurde inzwischen an anderer Stelle geändert. Bitte die Seite neu laden.',
                'daten' => $this->editorDaten($umfrage->fresh(['fragen.optionen'])),
            ], 409);
        }

        session()->flash('Meldung', 'Umfrage gespeichert.');
        session()->flash('type', 'success');

        return response()->json(['redirect' => route('umfragen.show', $umfrage)]);
    }

    public function antworten(Request $request, Umfrage $umfrage): RedirectResponse
    {
        $this->authorize('view', $umfrage);

        $aenderung = ! $umfrage->anonym && $this->umfragen->hatTeilgenommen($umfrage, $request->user());

        try {
            $request->validate([
                'antworten' => ['nullable', 'array'],
                'sonstiges' => ['nullable', 'array'],
                'sonstiges.*' => ['nullable', 'string', 'max:500'],
            ], ['sonstiges.*.max' => '„Sonstiges“ darf höchstens 500 Zeichen lang sein.']);

            $this->umfragen->antworten(
                $umfrage,
                $request->user(),
                (array) $request->input('antworten', []),
                (array) $request->input('sonstiges', [])
            );
        } catch (ValidationException $e) {
            if (! $umfrage->anonym) {
                throw $e;
            }
            // Anonym: Eingaben nicht in die (personenbezogene) Sitzung übernehmen
            return redirect()->route('umfragen.show', $umfrage)->withErrors($e->errors());
        }

        return redirect()->route('umfragen.show', $umfrage)->with([
            'type' => 'success',
            'Meldung' => $aenderung ? 'Ihre Antwort wurde geändert.' : 'Danke! Ihre Antwort wurde gespeichert.',
        ]);
    }

    public function beenden(Request $request, Umfrage $umfrage): RedirectResponse
    {
        $this->authorize('close', $umfrage);
        $this->umfragen->beenden($umfrage, $request->user());

        return redirect()->route('umfragen.show', $umfrage)->with(['type' => 'success', 'Meldung' => 'Die Umfrage wurde beendet.']);
    }

    public function zuruecksetzen(Request $request, Umfrage $umfrage): RedirectResponse
    {
        $this->authorize('reset', $umfrage);
        $request->validate(['bestaetigung' => ['accepted']], ['bestaetigung.accepted' => 'Bitte bestätigen, dass alle Antworten gelöscht werden.']);

        $this->umfragen->zuruecksetzen($umfrage);

        return redirect()->route('umfragen.edit', $umfrage)->with(['type' => 'success', 'Meldung' => 'Alle Antworten wurden gelöscht. Die Umfrage kann jetzt wieder vollständig bearbeitet werden.']);
    }

    public function erinnern(Umfrage $umfrage): RedirectResponse
    {
        $this->authorize('remind', $umfrage);
        $anzahl = $this->umfragen->erinnern($umfrage);

        return redirect()->route('umfragen.show', $umfrage)->with([
            'type' => 'success',
            'Meldung' => $anzahl === 0 ? 'Alle haben bereits teilgenommen.' : ($anzahl === 1 ? '1 Person wurde erinnert.' : $anzahl.' Personen wurden erinnert.'),
        ]);
    }

    public function destroy(Request $request, Umfrage $umfrage): RedirectResponse
    {
        $this->authorize('delete', $umfrage);
        $zurueck = $this->umfragen->themaUrl($umfrage, $request->user()) ?? url('/');
        $this->umfragen->loeschen($umfrage);

        return redirect($zurueck)->with(['type' => 'success', 'Meldung' => 'Die Umfrage wurde gelöscht.']);
    }

    public function export(Request $request, Umfrage $umfrage, string $format, PdfLayout $layout): Response
    {
        $this->authorize('viewResults', $umfrage);
        $umfrage->load(['fragen.optionen', 'theme.group', 'ersteller']);
        $ergebnisse = $this->umfragen->ergebnisse($umfrage, $request->user());
        abort_if($ergebnisse === null, 403);

        $dateiname = 'Umfrage '.Str::of($umfrage->titel)->replaceMatches('/[^\pL\pN \-_]+/u', '')->limit(60, '')->trim().' '.now()->format('Y-m-d');

        if ($format === 'xlsx') {
            return Excel::download(new UmfrageErgebnisseExport($umfrage->loadMissing('texteGeaendertVon'), $ergebnisse, $this->umfragen->teilnahmeStand($umfrage)), $dateiname.'.xlsx');
        }

        $umfrage->loadMissing('texteGeaendertVon');
        $pdf = Pdf::loadView('pdf.umfrage', [
            'umfrage' => $umfrage,
            'ergebnisse' => $ergebnisse,
            'stand' => $this->umfragen->teilnahmeStand($umfrage),
            'kopf' => $layout->schulkopf(),
            'erstellt' => now(),
        ])->setPaper('a4');
        // Logo im Briefkopf kommt als Data-URI – config/dompdf.php erlaubt data:// nicht
        $pdf->getDomPDF()->getOptions()->setAllowedProtocols([
            'data://' => ['rules' => []],
            'file://' => ['rules' => []],
        ]);

        return response($layout->rendern($pdf), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$dateiname.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** Alte Adresse {groupname}/themes/{theme}/survey/{id} → neue Umfrage */
    public function altlink(string $groupname, $theme, int $survey): RedirectResponse
    {
        $umfrage = Umfrage::where('alt_survey_id', $survey)->firstOrFail();

        return redirect()->route('umfragen.show', $umfrage, 301);
    }

    /* ------------------------------------------------------------------ */

    private function meetingAusAnfrage(Request $request, Theme $theme): ?Meeting
    {
        $id = $request->input('meeting');
        if (! $id) {
            return null;
        }

        $meeting = Meeting::find($id);

        return $meeting && $request->user()->can('viewTheme', [$meeting, $theme]) ? $meeting : null;
    }

    /**
     * Startwerte für den Alpine-Editor.
     */
    private function editorDaten(?Umfrage $umfrage): array
    {
        if ($umfrage === null) {
            return [
                'version' => null,
                'titel' => '',
                'beschreibung' => '',
                'anonym' => false,
                'namen_sichtbar' => Umfrage::NAMEN_ALLE,
                'ergebnisse_sichtbar' => Umfrage::ERGEBNISSE_NACH_ANTWORT,
                'start_sofort' => true,
                'start_at' => now()->addDay()->setTime(7, 0)->format('Y-m-d\TH:i'),
                'mit_ende' => true,
                'ende_at' => now()->addWeek()->setTime(18, 0)->format('Y-m-d\TH:i'),
                'fragen' => [],
            ];
        }

        return [
            'version' => $umfrage->version,
            'titel' => $umfrage->titel,
            'beschreibung' => (string) $umfrage->beschreibung,
            'anonym' => $umfrage->anonym,
            'namen_sichtbar' => $umfrage->namen_sichtbar,
            'ergebnisse_sichtbar' => $umfrage->ergebnisse_sichtbar,
            'start_sofort' => $umfrage->hatBegonnen(),
            'start_at' => $umfrage->start_at->format('Y-m-d\TH:i'),
            'mit_ende' => $umfrage->ende_at !== null,
            'ende_at' => ($umfrage->ende_at ?? now()->addWeek()->setTime(18, 0))->format('Y-m-d\TH:i'),
            'fragen' => $umfrage->fragen->map(fn (UmfrageFrage $f) => [
                'id' => $f->id,
                'typ' => $f->typ,
                'text' => $f->text,
                'hinweis' => (string) $f->hinweis,
                'pflicht' => $f->pflicht,
                'sonstiges' => $f->sonstiges,
                'skala_min' => (string) $f->skala_min,
                'skala_max' => (string) $f->skala_max,
                'optionen' => $f->typ === UmfrageFrage::JANEIN ? [] : $f->optionen->map(fn ($o) => ['id' => $o->id, 'text' => $o->text])->values()->all(),
            ])->values()->all(),
        ];
    }
}
