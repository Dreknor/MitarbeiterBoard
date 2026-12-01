<?php

namespace App\Http\Controllers;

use App\Http\Requests\createRoomBookingRequest;
use App\Http\Requests\CheckRoomAvailabilityRequest;
use App\Http\Requests\createRoomRequest;
use App\Http\Requests\editRoomRequest;
use App\Http\Requests\ImportRoomsRequest;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\LessonTime;
use App\Models\Zeitraster;
//use Barryvdh\DomPDF\Facade as PDF;
use App\Models\Setting;
use App\Models\VertretungsplanWeek;
use App\Policies\RoomBookingPolicy;
use App\Services\Calendar\KalenderRaumService;
use App\Services\Rooms\RaumSucheService;
use Barryvdh\Snappy\Facades\SnappyPdf as PDF;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Laravie\Parser\Xml\Reader;
use Laravie\Parser\Xml\Document;
use Illuminate\Http\Request;


class RoomController extends Controller
{


    /**
     * Display a listing of the resource.
     *
     * @return View | RedirectResponse
     */
    public function index(Request $request, RaumSucheService $raumSuche)
    {
        if (! auth()->user()->can("view roomBooking")) {
            return redirect(url('/'))->with([
                'type' => 'warning',
                'Meldung' => 'Berechtigung fehlt'
            ]);
        }

        // Suche nach freien Räumen (Datum + Zeitraum), nur wenn das Formular abgeschickt wurde
        $suche = null;
        if ($request->filled('datum')) {
            $eingabe = $request->validate([
                'datum' => ['required', 'date'],
                'von'   => ['required', 'date_format:H:i'],
                'bis'   => ['required', 'date_format:H:i', 'after:von'],
            ], [
                'bis.after' => 'Das Ende muss nach dem Beginn liegen.',
            ]);

            $suche = $raumSuche->suche(Carbon::parse($eingabe['datum']), $eingabe['von'], $eingabe['bis']) + [
                'datum' => Carbon::parse($eingabe['datum']),
                'von'   => $eingabe['von'],
                'bis'   => $eingabe['bis'],
            ];
        }

        $datum = $suche['datum'] ?? Carbon::today();

        return view('rooms.rooms.index',[
            'rooms'   => Room::query()->orderBy('room_number')->get(),
            'suche'   => $suche,
            'stunden' => $raumSuche->stunden($suche['wochen_typ'] ?? app(KalenderRaumService::class)->wochenTyp($datum) ?? 'A'),
        ]);
    }


    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(createRoomRequest $request)
    {
        if (! auth()->user()->can("manage rooms")) {
            return redirect(url('/'))->with([
                'type' => 'warning',
                'Meldung' => 'Berechtigung fehlt'
            ]);
        }

        $room = Room::updateOrCreate(
            [
                'name' =>  request('name'),
                'room_number' => request('room_number')
            ],
            ['deleted_at' => null]);

        // Speichere bookable falls gesetzt (Checkbox liefert '1'), Standard: true
        $room->bookable = $request->has('bookable') ? (bool)$request->input('bookable') : true;
        $room->save();

        return redirect()->back()->with([
            'type' => 'success',
            'Meldung' => "Raum wurde erstellt"
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Room  $room
     * @return View
     */
    public function show(Room $room, $week = null,  $date = null)
    {
        $date = $date ? Carbon::parse($date)->startOfDay() : Carbon::today();

        $startOfWeek = $date->copy()->startOfWeek();
        $endOfWeek = $date->copy()->endOfWeek();

        // A/B-Woche: ausdrücklich gewählt (URL) > laut Vertretungsplan > unbekannt (null → Termine beider Wochen)
        $vpWoche  = Room::wochenTypAm($startOfWeek);
        $gewaehlt = in_array($week, ['A', 'B'], true) ? $week : null;
        $week     = $gewaehlt ?? $vpWoche;

        // Hole alle relevanten Buchungen für diese Woche
        $bookings = RoomBooking::query()
            ->where('room_id', $room->id)
            ->where(function ($query) use ($startOfWeek, $endOfWeek, $week) {
                $query->where(function ($q) use ($week) {
                    $q->where('is_recurring', true)
                        ->when($week !== null, fn ($w) => $w->where(fn ($subQ) => $subQ->whereNull('week')->orWhere('week', $week)));
                })
                ->orWhere(function ($q) use ($startOfWeek, $endOfWeek) {
                    $q->where('is_recurring', false)
                      ->whereBetween('booking_date', [$startOfWeek, $endOfWeek]);
                });
            })
            ->with('user')
            ->get();

        // Lehrer-Kürzel → Vollname-Mapping (ein DB-Query für alle Buchungen).
        // Die Indiware-Kürzel (z.B. "Mül") werden case-insensitiv gegen User.kuerzel geprüft.
        $lehrerMap = \App\Models\User::whereNotNull('kuerzel')
            ->where('kuerzel', '!=', '')
            ->get(['name', 'kuerzel'])
            ->mapWithKeys(fn ($u) => [mb_strtolower(trim($u->kuerzel)) => $u->name])
            ->toArray();

        $user = auth()->user();

        // Formatiere Buchungen für JavaScript
        $bookingsFormatted = $bookings->map(function($booking) use ($lehrerMap, $user) {

            // Lehrer-Kürzel zu Vollnamen auflösen (kommagetrennte Liste möglich)
            $lehrerName = null;
            if ($booking->lehrer) {
                $kuerzelListe = array_map('trim', explode(',', $booking->lehrer));
                $aufgeloest   = array_map(
                    fn ($k) => $lehrerMap[mb_strtolower($k)] ?? $k,
                    $kuerzelListe
                );
                $lehrerName = implode(', ', $aufgeloest);
            }

            $result = [
                'id'           => $booking->id,
                'name'         => $booking->name,
                'klassen'      => $booking->klassen,
                'lehrer'       => $booking->lehrer,       // Kürzel (Fallback / Tooltip)
                'lehrer_name'  => $lehrerName,            // ausgeschriebener Name (aus User.kuerzel)
                'start'        => $booking->start,
                'end'          => $booking->end,
                'is_recurring' => $booking->is_recurring,
                'weekday'      => $booking->weekday,
                'week'         => $booking->week,
                'author'       => $booking->user?->name,
                'source'       => $booking->source ?? 'manual',
                'cancelled'    => (bool) ($booking->cancelled ?? false),
                'darf_bearbeiten' => $user->can('update', $booking),
            ];

            // Für individuelle Buchungen: Berechne Wochentag
            if (!$booking->is_recurring && $booking->booking_date) {
                $result['date']    = $booking->booking_date->format('Y-m-d');
                $result['weekday'] = $booking->booking_date->dayOfWeek;
            }

            return $result;
        });

        // Samstag/Sonntag nur zeigen, wenn dort etwas gebucht ist
        $zeigeWochenende = $bookingsFormatted->contains(fn ($b) => in_array((int) $b['weekday'], [0, 6, 7], true));

        return view('rooms.rooms.show', [
            'room' => $room,
            'bookings' => $bookings,
            'bookingsJson' => $bookingsFormatted->values()->toJson(),
            'week' => $week,
            'vpWoche' => $vpWoche,
            'hatAbWochen' => $room->bookings()->whereNotNull('week')->exists(),
            'date' => $date,
            'startOfWeek' => $startOfWeek,
            'endOfWeek' => $endOfWeek,
            'zeigeWochenende' => $zeigeWochenende,
            'darfBuchen' => $user->can('create', RoomBooking::class),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Room  $modelRoom
     * @return View
     */
    public function edit(Room $room)
    {
        return view('rooms.rooms.edit', [
            'room' => $room
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Room  $room
     * @return \Illuminate\Http\Response
     */
    public function update(editRoomRequest $request, Room $room)
    {
        $data = $request->validated();
        // Checkbox sendet nichts, wenn nicht gesetzt => Wert explizit setzen
        $data['bookable'] = $request->has('bookable') ? true : false;
        $room->update($data);
        return redirect()->back()->with([
            'type' => 'success',
            'Meldung' => 'Raum wurde aktualisiert'
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Room  $room
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Room $room)
    {
        $room->delete();
        return redirect()->back()->with([
            'type' => 'warning',
            'Meldung' => 'Raum gelöscht'
        ]);
    }

    public function editBooking(RoomBooking $booking)
    {
        return view('rooms.rooms.editBooking', [
            'booking' => $booking->loadMissing('user'),
            'room' => $booking->room,
            'darfBearbeiten' => auth()->user()->can('update', $booking),
            'hinweis' => RoomBookingPolicy::verknuepfungHinweis($booking),
        ]);
    }

    public function updateBooking(createRoomBookingRequest $request, RoomBooking $booking)
    {
        $room  = $booking->room;
        $start = Carbon::parse($request->start);
        $end   = Carbon::parse($request->end);

        // Art kann beim Bearbeiten gewechselt werden (Einzeltermin ↔ wiederkehrend)
        $isRecurring = $request->has('is_recurring') ? $request->boolean('is_recurring') : (bool) $booking->is_recurring;
        $week        = $this->woche($request->week);

        if ($isRecurring && !$booking->is_recurring && !$request->boolean('unbefristet_bestaetigt')) {
            return redirect()->back()->withInput()->withErrors([
                'unbefristet_bestaetigt' => 'Bitte bestätigen, dass der Termin künftig jede Woche ohne Enddatum gilt.',
            ]);
        }

        if ($isRecurring) {
            $bookingDate = null;
            $weekday     = $request->filled('weekday')
                ? (int) $request->weekday
                : ($booking->booking_date ? $booking->booking_date->dayOfWeek : (int) $booking->weekday);
        } else {
            $bookingDate = $request->booking_date ? Carbon::parse($request->booking_date)->startOfDay() : $booking->booking_date;
            if (!$bookingDate) {
                return redirect()->back()->withInput()->withErrors(['booking_date' => 'Bitte ein Datum für den Einzeltermin wählen.']);
            }
            $weekday = $bookingDate->dayOfWeek;
            $week    = null;
        }

        // Nicht mitzählen: bei einer Serie schon bestehende Überlagerungen (z. B. überschriebene Einzeltermine),
        // bei einem Einzeltermin ein ausdrücklich überschriebener Serientermin dieses Raums
        $ohne = $isRecurring
            ? $room->ueberlagerndeEinzeltermine($booking)
            : array_filter([$this->ueberschriebeneSerie($request, $room)]);

        $collision = $room->hasBookingCollision(
            $start, $end, $weekday, $bookingDate, $isRecurring ? $week : null, $booking->id, $ohne
        );

        if ($collision) {
            $daten = [
                'type'    => 'warning',
                'Meldung' => $this->kollisionsText($room, $collision, $bookingDate, $isRecurring ? $weekday : null),
            ];
            if (!$isRecurring && $collision->is_recurring) {
                $daten += [
                    'collision_is_recurring' => true,
                    'colliding_booking_id'   => $collision->id,
                    'colliding_booking_name' => $collision->name,
                ];
            }

            return redirect()->back()->withInput()->with($daten);
        }

        $booking->update([
            'is_recurring' => $isRecurring,
            'weekday'      => $weekday,
            'week'         => $isRecurring ? $week : null,
            'booking_date' => $bookingDate,
            'start'        => $start->format('H:i'),
            'end'          => $end->format('H:i'),
            'name'         => $request->name,
        ]);

        Cache::forget('bookings_'.$room->name);

        return redirect($this->raumUrl($room, $bookingDate))->with([
            'type'    => 'success',
            'Meldung' => 'Buchung „' . $booking->name . '“ gespeichert.',
            'neue_buchung_id' => $booking->id,
        ]);
    }

    public function deleteBooking(RoomBooking $booking)
    {
        $room = $booking->room;

        if (!auth()->user()->can('delete', $booking)) {
            return redirect()->back()->with([
                'type'    => 'warning',
                'Meldung' => 'Diese Buchung kannst du nicht löschen – das dürfen nur die buchende Person und die Raumverwaltung.',
            ]);
        }

        $name = $booking->name;
        $booking->delete();

        Cache::forget('bookings_'.$room->name);

        return redirect(url('rooms/rooms/'.$room->id))->with([
            'type'    => 'success',
            'Meldung' => 'Buchung „' . $name . '“ gelöscht.',
        ]);
    }

    public function storeBooking(createRoomBookingRequest $request)
    {
        $room  = Room::findOrFail($request->room_id);
        $start = Carbon::parse($request->start);
        $end   = Carbon::parse($request->end);
        $week  = $this->woche($request->week);

        // Ohne Angabe ist eine Buchung ein Einzeltermin (sicherer Standard)
        $isRecurring = $request->has('is_recurring') ? $request->boolean('is_recurring') : false;

        if (!$isRecurring) {
            return $this->einzelterminSpeichern($request, $room, $start, $end);
        }

        // ─── Wiederkehrende Buchung ──────────────────────────────────────────
        $weekdays = collect($request->input('weekdays', $request->filled('weekday') ? [$request->weekday] : []))
            ->filter(fn ($d) => $d !== null && $d !== '')
            ->map(fn ($d) => (int) $d)
            ->unique()
            ->sort()
            ->values();

        if ($weekdays->isEmpty()) {
            return redirect()->back()->withInput()->withErrors(['weekdays' => 'Bitte mindestens einen Wochentag ankreuzen.'])
                ->with('formular', 'recurring');
        }

        if (!$request->boolean('unbefristet_bestaetigt')) {
            return redirect()->back()->withInput()->withErrors([
                'unbefristet_bestaetigt' => 'Bitte bestätigen, dass der Termin jede Woche ohne Enddatum gilt. Für einen einmaligen Termin „Einzeltermin“ wählen.',
            ])->with('formular', 'recurring');
        }

        // Erst alle Tage prüfen, dann speichern – sonst bleibt bei einer Kollision eine halbe Buchung stehen
        $kollisionen = $weekdays
            ->map(fn (int $tag) => [$tag, $room->hasBookingCollision($start, $end, $tag, null, $week)])
            ->filter(fn ($k) => $k[1] !== null);

        if ($kollisionen->isNotEmpty()) {
            return redirect()->back()->withInput()->with([
                'type'     => 'warning',
                'Meldung'  => 'Nichts gebucht – ' . $kollisionen
                    ->map(fn ($k) => $this->kollisionsText($room, $k[1], null, $k[0]))
                    ->implode(' '),
                'formular' => 'recurring',
            ]);
        }

        $tage = config('config.days');
        $neu  = DB::transaction(fn () => $weekdays->map(fn (int $tag) => RoomBooking::create([
            'room_id'      => $room->id,
            'weekday'      => $tag,
            'start'        => $start->format('H:i'),
            'end'          => $end->format('H:i'),
            'week'         => $week,
            'name'         => $request->name,
            'users_id'     => auth()->id(),
            'is_recurring' => true,
        ])));

        Cache::forget('bookings_'.$room->name);

        return redirect($this->raumUrl($room, null))->with([
            'type'    => 'success',
            'Meldung' => 'Wiederkehrend gebucht: ' . $room->name . ' jeden '
                . $weekdays->map(fn ($t) => $tage[$t] ?? $t)->implode(' und ')
                . ', ' . $start->format('H:i') . '–' . $end->format('H:i') . ' Uhr'
                . ($week ? ' (nur ' . $week . '-Woche)' : '')
                . ', ohne Enddatum. Zum Löschen den Termin im Plan anklicken.',
            'neue_buchung_id' => $neu->first()?->id,
        ]);
    }

    /**
     * Einzeltermin anlegen (Raumseite oder Schnellbuchung aus der Raumsuche).
     */
    protected function einzelterminSpeichern(createRoomBookingRequest $request, Room $room, Carbon $start, Carbon $end)
    {
        if (!$request->booking_date) {
            return redirect()->back()->withInput()->withErrors(['booking_date' => 'Bitte ein Datum für den Einzeltermin wählen.'])
                ->with('formular', 'single');
        }

        $bookingDate = Carbon::parse($request->booking_date)->startOfDay();
        $weekday     = $bookingDate->dayOfWeek;

        $collision = $room->hasBookingCollision($start, $end, $weekday, $bookingDate, null, null,
            array_filter([$this->ueberschriebeneSerie($request, $room)]));

        if ($collision) {
            // Schnellbuchung aus der Raumsuche: Hinweis auf der Raumseite zeigen,
            // dort gibt es den Dialog zum Überschreiben wiederkehrender Termine.
            $ziel = $request->boolean('schnellbuchung')
                ? redirect()->to($this->raumUrl($room, $bookingDate))
                : redirect()->back();

            $freieRaeume = url('rooms/rooms') . '?' . http_build_query([
                'datum' => $bookingDate->toDateString(),
                'von'   => $start->format('H:i'),
                'bis'   => $end->format('H:i'),
            ]) . '#freie-raeume';

            $daten = [
                'type'           => 'warning',
                'Meldung'        => $this->kollisionsText($room, $collision, $bookingDate),
                'formular'       => 'single',
                'freie_raeume_url' => $freieRaeume,
            ];

            // Wiederkehrende Termine dürfen für dieses Datum überschrieben werden (mit Bestätigung)
            if ($collision->is_recurring) {
                $daten += [
                    'collision_is_recurring' => true,
                    'colliding_booking_id'   => $collision->id,
                    'colliding_booking_name' => $collision->name,
                ];
            }

            return $ziel->withInput()->with($daten);
        }

        $booking = RoomBooking::create([
            'room_id'      => $room->id,
            'weekday'      => $weekday,
            'start'        => $start->format('H:i'),
            'end'          => $end->format('H:i'),
            'name'         => $request->name,
            'users_id'     => auth()->id(),
            'is_recurring' => false,
            'booking_date' => $bookingDate,
        ]);

        Cache::forget('bookings_'.$room->name);

        $meldung = $room->name . ' ist für „' . $request->name . '“ am ' . $bookingDate->format('d.m.Y')
            . ' von ' . $start->format('H:i') . ' bis ' . $end->format('H:i') . ' Uhr gebucht.';

        // Aus der Raumsuche zurück zur Suche (zeigt den Raum dann als belegt), sonst Raumplan der Woche
        $ziel = $request->boolean('schnellbuchung')
            ? redirect()->back()
            : redirect($this->raumUrl($room, $bookingDate));

        return $ziel->with([
            'type'    => 'success',
            'Meldung' => $meldung,
            'neue_buchung_id' => $booking->id,
        ]);
    }

    /**
     * Wiederkehrender Termin, der für ein Datum ausdrücklich überschrieben werden soll.
     * Sicherheitscheck: muss zu diesem Raum gehören und wiederkehrend sein.
     */
    protected function ueberschriebeneSerie(Request $request, Room $room): ?int
    {
        if (!$request->boolean('ueberschreibe_wiederkehrend') || !$request->filled('colliding_booking_id')) {
            return null;
        }

        return RoomBooking::query()
            ->where('id', $request->input('colliding_booking_id'))
            ->where('room_id', $room->id)
            ->where('is_recurring', true)
            ->value('id');
    }

    /** „A“/„B“ oder null (= jede Woche). */
    protected function woche($wert): ?string
    {
        return in_array($wert, ['A', 'B'], true) ? $wert : null;
    }

    /** Raumplan der Woche eines Datums (A/B-Woche automatisch). */
    protected function raumUrl(Room $room, ?Carbon $datum): string
    {
        return url('rooms/rooms/' . $room->id . '/auto/' . ($datum ?? Carbon::today())->toDateString());
    }

    /**
     * Verständliche Kollisionsmeldung: was, wann, von wem.
     */
    protected function kollisionsText(Room $room, RoomBooking $collision, ?Carbon $datum = null, ?int $wochentag = null): string
    {
        $wann = match (true) {
            $datum !== null => 'am ' . $datum->format('d.m.Y'),
            !$collision->is_recurring && $collision->booking_date !== null => 'am ' . $collision->booking_date->format('d.m.Y'),
            default => 'jeden ' . (config('config.days')[$wochentag ?? (int) $collision->weekday] ?? ''),
        };

        $wer = match ($collision->source) {
            'indiware_xml' => 'Stundenplan',
            'indiware_vp'  => 'Vertretungsplan',
            default        => $collision->user?->name,
        };

        $art = $collision->is_recurring
            ? ($collision->week ? 'wiederkehrend, ' . $collision->week . '-Woche' : 'wiederkehrend')
            : 'Einzeltermin';

        return sprintf('%s ist %s von %s bis %s Uhr belegt: „%s“ (%s%s).',
            $room->name,
            $wann,
            Carbon::parse($collision->start)->format('H:i'),
            Carbon::parse($collision->end)->format('H:i'),
            $collision->name ?: 'Belegt',
            $art,
            $wer ? ', ' . $wer : ''
        );
    }

    /**
     * Liefert die Verfügbarkeit eines Raumes für Datum/Zeit als JSON.
     */
    public function availability(CheckRoomAvailabilityRequest $request, Room $room)
    {
        $validated = $request->validated();

        if (!$room->bookable) {
            return response()->json([
                'available' => false,
                'message' => 'Der ausgewählte Raum ist nicht buchbar.',
                'alternatives' => [],
            ]);
        }

        $date = Carbon::parse($validated['date']);
        $collision = $room->hasBookingCollision(
            $validated['start_time'],
            $validated['end_time'],
            $date->dayOfWeek,
            $date
        );

        if (!$collision) {
            return response()->json([
                'available' => true,
                'message' => 'Raum ist frei.',
                'alternatives' => [],
            ]);
        }

        $alternatives = Room::query()
            ->where('bookable', true)
            ->where('id', '!=', $room->id)
            ->orderBy('room_number')
            ->orderBy('name')
            ->get()
            ->filter(function (Room $candidate) use ($validated, $date) {
                return $candidate->hasBookingCollision(
                    $validated['start_time'],
                    $validated['end_time'],
                    $date->dayOfWeek,
                    $date
                ) === null;
            })
            ->take(3)
            ->map(fn (Room $candidate) => [
                'id' => $candidate->id,
                'name' => $candidate->name,
                'room_number' => $candidate->room_number,
            ])
            ->values();

        return response()->json([
            'available' => false,
            'message' => 'Raum ist im gewählten Zeitraum belegt.',
            'collision' => [
                'name' => $collision->name,
                'start' => $collision->start,
                'end' => $collision->end,
            ],
            'alternatives' => $alternatives,
        ]);
    }


    public function export(Room $room)
    {

        $pdf = PDF::loadView('rooms.rooms.room_pdf', [
            'room' => $room
        ]);
        $pdf->setPaper('A4', 'landscape');

        return $pdf->stream();
    }

    public function import (ImportRoomsRequest $request)
    {
        $file = $request->file('file');

        $xml = (new Reader(new Document()))->load($file->getPathname());


        /*
         * Vorbereitung der Räume
         *
         */
        $raeume = $xml->parse(['raeume' => ['uses' => 'raeume.ra[ra_kurzform,ra_langform]']]) ;

        if ($raeume == null or count($raeume) == 0){
            return redirect()->back()->with([
                'type' => 'warning',
                'Meldung' => 'Fehler beim Importieren - keine Räume gefunden'
            ]);
        }

        if ($request->create_rooms == true){
            foreach ($raeume['raeume'] as $raum){
                Room::firstOrCreate(
                    [
                        'room_number' => $raum['ra_kurzform'],
                    ],
                    [
                        'name' => $raum['ra_langform'],
                        'indiware_shortname' => $raum['ra_kurzform'],
                        'bookable' => true,
                    ]
                );
            }
        }

        // Räume aus DB laden – unabhängig davon, ob neue Räume erstellt wurden
        $raumKuerzel = array_column($raeume['raeume'], 'ra_kurzform');
        $rooms = Room::whereIn('room_number', $raumKuerzel)
            ->orWhereIn('indiware_shortname', $raumKuerzel)
            ->get();

        if ($request->deletePlan == true){
            foreach ($rooms as $room){
                $room->bookings()->fromIndiwareXml()->forceDelete();
            }
        }


        /*
         * Vorbereitung der Zeitraster
         *
         */

        try {


            $zeitraster = $xml->parse([
                'woche' => ['uses' => 'grunddaten.g_schulzeitraster.gszr_zeiten.gszr_zeit[::gszr_woche>woche,::gszr_stunde>stunde]'],
                'zeit' => ['uses' => 'grunddaten.g_schulzeitraster.gszr_zeiten.gszr_zeit'],
            ]);

            unset($zeitraster['zeit']['@attributes']);


            $zeiten = [];

            foreach ($zeitraster['zeit'] as $key => $zeit) {
                $zeiten[] = [
                    'zeit' => $zeit,
                    'woche' => $zeitraster['woche'][$key]['woche'],
                    'stunde' => $zeitraster['woche'][$key]['stunde']
                ];
            }
            unset($zeitraster);


        } catch (\Exception $e){
            return redirect()->back()->with([
                'type' => 'warning',
                'Meldung' => 'Fehler beim Importieren - keine Zeitraster gefunden'
            ]);
        }

        /*
         * Vorbereitung der Unterrichtseinheiten
         *
         */

        $plan = $xml->parse([
            'unterricht' => ['uses' => 'unterricht.un[un_nummer>id,un_fach>fach,un_klasse>klasse,un_lehrer>lehrer]'],
            'plan' => ['uses' => 'plan.pl[pl_nummer>id,pl_raum>raum,pl_woche>woche,pl_stunde>stunde,pl_tag>tag]'],
        ]);

        // Stundenoffset zwischen Plan und Zeitraster erkennen
        // Indiware kann unterschiedliche Stundennummern verwenden:
        // z.B. Zeitraster: 1-6, Plan: 2-7 → Offset = 1
        $zeitrasterStunden = array_unique(array_column($zeiten, 'stunde'));
        $planStunden = array_unique(array_filter(array_column($plan['plan'], 'stunde'), fn ($s) => $s !== null && $s !== ''));
        $stundenOffset = 0;
        if (count($zeitrasterStunden) > 0 && count($planStunden) > 0) {
            $minZeitraster = (int) min($zeitrasterStunden);
            $minPlan = (int) min($planStunden);
            if ($minPlan !== $minZeitraster) {
                $stundenOffset = $minPlan - $minZeitraster;
                Log::info("Indiware-Import: Stundenoffset erkannt (Plan min={$minPlan}, Zeitraster min={$minZeitraster}, Offset={$stundenOffset})");
            }
        }

        /*
         * Zeitraster in lesson_times synchronisieren
         * Damit der Vertretungsplan-Import (Ak_StundeVon) die korrekten Uhrzeiten verwendet.
         * Die period-Werte nutzen die Plan-Nummerierung (= Ak_StundeVon der VP-API).
         */
        $syncedZeitraster = null;
        if ($request->input('sync_zeitraster')) {
            // Schulname aus XML für Zeitraster-Bezeichnung
            try {
                $kopf = $xml->parse(['schulname' => ['uses' => 'kopf.schulname']]);
                $planBezeichnung = $xml->parse(['p_bezeichnung' => ['uses' => 'plan.p_bezeichnung']]);
                $zeitrasterName = ($kopf['schulname'] ?? 'Indiware') . ' – ' . ($planBezeichnung['p_bezeichnung'] ?? 'Import');
            } catch (\Exception $e) {
                $zeitrasterName = 'Indiware Import ' . now()->format('d.m.Y');
            }

            // Zeitraster-Record erstellen oder vorhandenen verwenden
            if ($request->filled('zeitraster_id')) {
                $syncedZeitraster = Zeitraster::find($request->zeitraster_id);
            }

            if (!$syncedZeitraster) {
                $syncedZeitraster = Zeitraster::firstOrCreate(
                    ['name' => $zeitrasterName],
                    [
                        'beschreibung' => 'Automatisch importiert aus Indiware XML am ' . now()->format('d.m.Y H:i'),
                        'ist_standard' => Zeitraster::count() === 0,
                    ]
                );
            }

            // Bestehende LessonTimes dieses Zeitrasters löschen
            $syncedZeitraster->lessonTimes()->delete();

            // Gruppierte Zeitraster-Einträge (pro Woche+Stunde deduplizieren)
            $dauerstunde = 45; // Standard-Stundendauer
            try {
                $grunddaten = $xml->parse(['dauer' => ['uses' => 'grunddaten.g_dauerstunde']]);
                if (!empty($grunddaten['dauer'])) {
                    $dauerstunde = (int) $grunddaten['dauer'];
                }
            } catch (\Exception $e) {}

            $importedPeriods = [];
            foreach ($zeiten as $zeit) {
                $zrStunde = (int) $zeit['stunde'];
                $zrWoche  = $zeit['woche'];

                // Plan-Stundennummer = Zeitraster-Stunde + Offset
                $planPeriod = $zrStunde + $stundenOffset;

                // A/B-Woche mappen (1→A, 2→B), null wenn nur 1 Woche
                $wocheLetter = null;
                if (count(array_unique(array_column($zeiten, 'woche'))) > 1) {
                    $wocheLetter = $zrWoche == 1 ? 'A' : 'B';
                }

                // Duplikat-Check: Wenn beide Wochen identische Zeiten haben → nur einmal ohne Woche speichern
                $dedupKey = $planPeriod . '_' . ($wocheLetter ?? '');
                if (isset($importedPeriods[$dedupKey])) {
                    continue;
                }

                $startTime = Carbon::parse($zeit['zeit']);
                $endTime   = $startTime->copy()->addMinutes($dauerstunde);

                LessonTime::create([
                    'zeitraster_id' => $syncedZeitraster->id,
                    'period'        => $planPeriod,
                    'start'         => $startTime->format('H:i'),
                    'end'           => $endTime->format('H:i'),
                    'week'          => $wocheLetter,
                ]);

                $importedPeriods[$dedupKey] = true;
            }

            // Wenn A- und B-Wochen identische Zeiten haben → zu wochenunabhängig zusammenfassen
            $lessonTimes = $syncedZeitraster->lessonTimes()->get();
            $byPeriod = $lessonTimes->groupBy('period');
            foreach ($byPeriod as $period => $entries) {
                if ($entries->count() === 2) {
                    $a = $entries->firstWhere('week', 'A');
                    $b = $entries->firstWhere('week', 'B');
                    if ($a && $b && $a->start === $b->start && $a->end === $b->end) {
                        $b->delete();
                        $a->update(['week' => null]);
                    }
                }
            }

            Log::info("Indiware-Import: Zeitraster '{$syncedZeitraster->name}' (ID: {$syncedZeitraster->id}) synchronisiert mit " . count($importedPeriods) . " Einträgen");
        }

        $booking = [];
        $updatedIds = [];

        /**
         * Zeitraster-Slots aller importierten Planeinträge (Raum + Tag + Startzeit + Woche).
         * Wird verwendet, um beim selektiven Bereinigen nur die eigenen Zeitraster zu löschen
         * und Einträge anderer Indiware-Projekte sowie manuelle Buchungen zu erhalten.
         */
        $importierteSlots = [];

        $fehler = [];

        foreach ($plan['plan'] as $key => $pl) {

            if ($pl['raum'] == null || $pl['raum'] === ''){
                continue;
            }

            $room = $rooms->first(function ($room) use ($pl){
                return $room->room_number == $pl['raum'] || $room->indiware_shortname == $pl['raum'];
            });

            if ($room == null){
                continue;
            }

            // Buchungs-Woche (A/B) aus Plan-Eintrag bestimmen
            $buchungsWoche = null;
            if ($pl['woche'] !== '' && $pl['woche'] !== null){
                $buchungsWoche = $pl['woche'] == 1 ? 'A' : 'B';
            }

            // Plan-Stunde auf Zeitraster-Stunde mappen (Offset berücksichtigen)
            $mappedStunde = (int) $pl['stunde'] - $stundenOffset;

            // Passende Startzeit aus Zeitraster ermitteln (zuerst passende Woche, dann Fallback)
            $zeitrasterWoche = ($pl['woche'] !== '' && $pl['woche'] !== null) ? $pl['woche'] : 1;
            $start = null;
            foreach ($zeiten as $zeit){
                if ($zeit['stunde'] == $mappedStunde && $zeit['woche'] == $zeitrasterWoche){
                    $start = Carbon::parse($zeit['zeit']);
                    break;
                }
            }
            // Fallback: beliebige Woche für diese Stunde
            if ($start === null){
                foreach ($zeiten as $zeit){
                    if ($zeit['stunde'] == $mappedStunde){
                        $start = Carbon::parse($zeit['zeit']);
                        break;
                    }
                }
            }
            // Letzter Fallback: ohne Offset versuchen (falls kein Offset nötig war)
            if ($start === null && $stundenOffset !== 0){
                foreach ($zeiten as $zeit){
                    if ($zeit['stunde'] == $pl['stunde'] && $zeit['woche'] == $zeitrasterWoche){
                        $start = Carbon::parse($zeit['zeit']);
                        break;
                    }
                }
            }
            if ($start === null){
                $fehler[] = 'Kein Zeitraster-Eintrag für Stunde ' . $pl['stunde'] . ' (gemappt: ' . $mappedStunde . ')';
                continue;
            }

            $end = $start->copy()->addMinutes(45);

            // Slot für selektive Bereinigung erfassen – unabhängig davon, ob die Buchung
            // später wegen Konflikten übersprungen wird. So werden veraltete Indiware-XML-
            // Einträge dieses Projekts in diesem Zeitraster korrekt gelöscht.
            $importierteSlots[] = [
                'room_id' => $room->id,
                'weekday' => (int) $pl['tag'],
                'start'   => $start->format('H:i'),
                'week'    => $buchungsWoche,
            ];

            $unterricht_key = array_search($pl['id'], array_column($plan['unterricht'], 'id'));

            if ($unterricht_key === false){
                continue;
            }

            // Eindeutige source_id aus Plan-Daten generieren
            $sourceId = "pl_{$pl['id']}_{$pl['tag']}_{$pl['stunde']}_{$pl['woche']}";

            // Klassen- und Lehrer-Kürzel extrahieren
            $klasse = $plan['unterricht'][$unterricht_key]['klasse'] ?? '';
            if (is_array($klasse)){
                $klasse = implode(', ', $klasse);
            }

            $lehrer = $plan['unterricht'][$unterricht_key]['lehrer'] ?? '';
            if (is_array($lehrer)){
                $lehrer = implode(', ', $lehrer);
            }

            // Prüfe auf Kollision ausschließlich mit aktiven manuellen Buchungen.
            // VP-Buchungen (indiware_vp) sind datumsspezifisch und blockieren keinen
            // wöchentlich wiederkehrenden Stundenplan-Import. Stornierte Einträge zählen
            // ebenfalls nicht als Konflikt.
            $vergeben = RoomBooking::query()
                ->where('room_id', $room->id)
                ->where('weekday', $pl['tag'])
                ->where(function ($query) use ($start, $end){
                    $query->whereBetween('start', [$start->format('H:i'), $end->format('H:i')]);
                    $query->orWhereBetween('end', [$start->format('H:i'), $end->format('H:i')]);
                })
                ->where('week', $buchungsWoche)
                ->where('source', 'manual')
                ->where('cancelled', false)
                ->count();

            if ($vergeben > 0){
                $fehler[] = 'Raum '.$room->name.' ist bereits belegt: '.$start->format('H:i').' - '.$end->format('H:i').' am Tag '.$pl['tag'];
            } else {
                $bookingRecord = RoomBooking::updateOrCreate(
                    [
                        'source'    => 'indiware_xml',
                        'source_id' => $sourceId,
                    ],
                    [
                        'weekday'      => $pl['tag'],
                        'start'        => $start->format('H:i'),
                        'end'          => $end->format('H:i'),
                        'users_id'     => auth()->id(),
                        'room_id'      => $room->id,
                        'name'         => trim(($plan['unterricht'][$unterricht_key]['fach'] ?? '') . ' ' . $klasse),
                        'klassen'      => $klasse ?: null,
                        'lehrer'       => $lehrer ?: null,
                        'week'         => $buchungsWoche,
                        'is_recurring' => true,
                    ]
                );

                $updatedIds[] = $bookingRecord->id;
                $booking[] = $bookingRecord;
            }
        }

        // Verwaiste Indiware-XML-Buchungen entfernen (waren im alten Plan, aber nicht mehr im neuen).
        // Die Bereinigung ist auf die tatsächlich importierten Zeitraster-Slots eingeschränkt –
        // dadurch bleiben Buchungen anderer Indiware-Projekte (andere Stunden) und manuelle
        // Eintragungen unberührt, auch wenn sie zum gleichen Raum gehören.
        $orphanCount = 0;
        if (!$request->deletePlan) {
            $eindeutigeSlots = collect($importierteSlots)
                ->unique(fn ($s) => $s['room_id'] . '_' . $s['weekday'] . '_' . $s['start'] . '_' . ($s['week'] ?? ''))
                ->values();

            foreach ($eindeutigeSlots as $slot) {
                $query = RoomBooking::fromIndiwareXml()
                    ->where('room_id', $slot['room_id'])
                    ->where('weekday', $slot['weekday'])
                    ->where('start', $slot['start'])
                    ->where('week', $slot['week']);

                if (count($updatedIds) > 0) {
                    $query->whereNotIn('id', $updatedIds);
                }

                $orphanCount += $query->forceDelete();
            }
        }

        $Meldung = "Import erfolgreich. ";

        if ($request->create_rooms == true){
            $Meldung .= ' '.count($raeume['raeume']) . ' Räume importiert ';
        }

        if ($request->deletePlan == true){
            $Meldung .= 'Alte Indiware-Buchungen gelöscht. ';
        }

        $Meldung .= count($booking) . ' Buchungen importiert/aktualisiert  ';

        if ($orphanCount > 0) {
            $Meldung .= '(' . $orphanCount . ' veraltete Einträge im Zeitrasterbereich entfernt) ';
        }

        if ($syncedZeitraster) {
            $syncedCount = $syncedZeitraster->lessonTimes()->count();
            $Meldung .= "Zeitraster \"{$syncedZeitraster->name}\" synchronisiert ({$syncedCount} Stundenzeiten). ";
        }

        return redirect()->back()->with([
            'type' => 'success',
            'Meldung' => $Meldung,
            'fehler' => $fehler
        ]);



    }

    /**
     * Generate an iCal feed token for a room (admin)
     */
    public function generateFeedToken(Request $request, Room $room)
    {
        if (! auth()->user()->can('manage rooms')) {
            return redirect(url('/'))->with([
                'type' => 'warning',
                'Meldung' => 'Berechtigung fehlt'
            ]);
        }

        $days = $request->input('expires_in_days');
        $expiresAt = null;
        if ($days && is_numeric($days)) {
            $expiresAt = Carbon::now()->addDays((int)$days);
        }

        $token = $room->generateFeedToken($expiresAt);

        return redirect()->back()->with([
            'type' => 'success',
            'Meldung' => 'Feed-Token generiert',
            'feed_url' => $room->feed_url
        ]);
    }

    /**
     * Revoke current feed token (admin)
     */
    public function revokeFeedToken(Room $room)
    {
        if (! auth()->user()->can('manage rooms')) {
            return redirect(url('/'))->with([
                'type' => 'warning',
                'Meldung' => 'Berechtigung fehlt'
            ]);
        }

        $room->revokeFeedToken();

        return redirect()->back()->with([
            'type' => 'success',
            'Meldung' => 'Feed-Token widerrufen'
        ]);
    }

}
