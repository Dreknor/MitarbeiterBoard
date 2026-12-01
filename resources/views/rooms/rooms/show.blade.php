@extends('layouts.app')

@push('css')
    @vite(['resources/css/rooms.css'])
@endpush

@section('content')
@php
    $tage        = config('config.days');
    $startZeit   = config('rooms.start_booking');
    $endZeit     = config('rooms.end_booking');
    // Formular öffnen: nach Fehlern/Kollisionen, aus der Raumsuche (?von=&bis=) oder per Klick in den Plan
    $formular    = session('formular')
        ?? (old('is_recurring') === '1' ? 'recurring' : (old('is_recurring') === '0' ? 'single' : null));
    $panelOffen  = $darfBuchen && ($formular || $errors->any() || (request()->filled('von') && request()->filled('bis')));
    $aktiverTab  = $formular === 'recurring' ? 'recurring' : 'single';
    $alteTage    = collect(old('weekdays', []))->map(fn ($t) => (int) $t)->all();
    $wochenUrl   = fn (string $woche, \Carbon\Carbon $tag) => url('rooms/rooms/'.$room->id.'/'.$woche.'/'.$tag->format('Y-m-d'));
@endphp
<div class="rooms-wrapper">
<div class="max-w-7xl mx-auto px-3 sm:px-4 md:px-6 py-4 md:py-6">

    {{-- Zurück-Button & Header --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ url('rooms/rooms') }}"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
                Alle Räume
            </a>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-gray-800 truncate">{{ $room->name }}</h1>
                <p class="text-sm text-gray-500">
                    @if($room->room_number) Nr. {{ $room->room_number }} &bull; @endif
                    @if($room->bookable)
                        <span class="text-green-700 font-medium">Buchbar</span>
                    @else
                        <span class="text-red-600 font-medium">Nicht buchbar</span>
                    @endif
                </p>
            </div>
        </div>
        @if($room->bookable && $darfBuchen)
            <button id="toggleBookingBtn" type="button" onclick="buchungsformularUmschalten()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl shadow-sm border-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Raum buchen
            </button>
        @elseif($room->bookable)
            <p class="text-sm text-gray-500">Nur Ansicht – zum Buchen fehlt dir die Berechtigung.</p>
        @endif
    </div>

    {{-- Buchungsformular (ausklappbar) --}}
    @if($room->bookable && $darfBuchen)
    <div id="bookingPanel" class="{{ $panelOffen ? '' : 'hidden' }} mb-5">
        <div class="bg-white rounded-2xl border border-blue-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 bg-blue-50">
                <h2 class="font-semibold text-blue-800 text-base">{{ $room->name }} buchen</h2>
            </div>
            <div class="px-5 py-4">

                {{-- Hinweise nach einem abgelehnten Versuch – direkt am Formular, nicht nur oben auf der Seite --}}
                @if(session('type') === 'warning' && session('Meldung') && $formular)
                    <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
                        <p class="font-semibold">{{ session('Meldung') }}</p>
                        @if(session('freie_raeume_url'))
                            <a href="{{ session('freie_raeume_url') }}"
                               class="mt-2 inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-semibold">
                                Freie Räume zu dieser Zeit anzeigen
                            </a>
                        @endif
                    </div>
                @endif
                @if($errors->any())
                    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach($errors->all() as $fehler)
                                <li>{{ $fehler }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Tabs --}}
                <div class="flex gap-1 mb-4 bg-gray-100 rounded-xl p-1 w-full sm:w-auto sm:inline-flex" role="tablist">
                    <button id="tab-single" type="button" onclick="switchTab('single')" role="tab"
                            class="tab-btn flex-1 sm:flex-none text-center px-4 py-2 rounded-lg text-sm font-medium border-0">
                        Einzeltermin
                    </button>
                    <button id="tab-recurring" type="button" onclick="switchTab('recurring')" role="tab"
                            class="tab-btn flex-1 sm:flex-none text-center px-4 py-2 rounded-lg text-sm font-medium border-0">
                        Jede Woche
                    </button>
                </div>

                {{-- Einzeltermin --}}
                <div id="pane-single" class="{{ $aktiverTab === 'single' ? '' : 'hidden' }}">
                    <form method="post" action="{{ url('rooms/bookings') }}">
                        @csrf
                        <input type="hidden" name="room_id" value="{{ $room->id }}">
                        <input type="hidden" name="is_recurring" value="0">
                        {{-- colliding_booking_id: aus Session (erster Redirect) oder old() (zweiter Redirect) --}}
                        <input type="hidden" name="colliding_booking_id"
                               value="{{ old('colliding_booking_id', session('colliding_booking_id')) }}">

                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                            <div class="col-span-2 sm:col-span-1">
                                <label for="einzel_datum" class="block text-sm font-medium text-gray-700 mb-1">Datum <span class="text-red-500">*</span></label>
                                <input id="einzel_datum" type="date" name="booking_date" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                                       value="{{ old('booking_date', $date->format('Y-m-d')) }}">
                            </div>
                            <div>
                                <label for="einzel_start" class="block text-sm font-medium text-gray-700 mb-1">Von <span class="text-red-500">*</span></label>
                                <input id="einzel_start" type="time" name="start" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                                       min="{{ $startZeit }}" max="{{ $endZeit }}" step="300" value="{{ old('start', request('von')) }}">
                            </div>
                            <div>
                                <label for="einzel_ende" class="block text-sm font-medium text-gray-700 mb-1">Bis <span class="text-red-500">*</span></label>
                                <input id="einzel_ende" type="time" name="end" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                                       min="{{ $startZeit }}" max="{{ $endZeit }}" step="300" value="{{ old('end', request('bis')) }}">
                            </div>
                            <div class="col-span-2 sm:col-span-2 lg:col-span-1">
                                <label for="einzel_name" class="block text-sm font-medium text-gray-700 mb-1">Wofür? <span class="text-red-500">*</span></label>
                                <input id="einzel_name" type="text" maxlength="60" name="name" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required value="{{ old('name') }}" placeholder="z.B. Elternabend 3b">
                            </div>
                            <div class="col-span-2 sm:col-span-1 flex items-end">
                                <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl shadow-sm border-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                    </svg>
                                    Buchen
                                </button>
                            </div>
                        </div>

                        {{-- Hinweis bei Kollision mit wiederkehrendem Termin --}}
                        @php
                            $collidingId   = old('colliding_booking_id', session('colliding_booking_id'));
                            $collidingName = session('colliding_booking_name') ?: null;
                            $showOverride  = session('collision_is_recurring') || $collidingId;
                        @endphp
                        @if($showOverride)
                            <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 flex flex-col sm:flex-row sm:items-start gap-3">
                                <svg class="w-5 h-5 text-amber-500 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                                </svg>
                                <div class="flex-1 text-sm text-amber-900">
                                    <p class="font-semibold mb-1">Hier ist sonst jede Woche ein Termin</p>
                                    @if($collidingName)
                                        <p class="mb-2">„{{ $collidingName }}“ belegt den Raum regelmäßig zu dieser Zeit. Nur wenn du sicher bist, dass er an diesem Tag ausfällt:</p>
                                    @else
                                        <p class="mb-2">Ein regelmäßiger Termin belegt den Raum zu dieser Zeit. Nur wenn du sicher bist, dass er an diesem Tag ausfällt:</p>
                                    @endif
                                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" name="ueberschreibe_wiederkehrend" value="1"
                                               class="w-5 h-5 rounded border-amber-400 text-amber-600 focus:ring-amber-500"
                                               {{ old('ueberschreibe_wiederkehrend') ? 'checked' : '' }}>
                                        <span class="font-medium">Trotzdem für dieses Datum buchen</span>
                                    </label>
                                </div>
                            </div>
                        @endif
                    </form>
                </div>

                {{-- Wiederkehrende Buchung --}}
                <div id="pane-recurring" class="{{ $aktiverTab === 'recurring' ? '' : 'hidden' }}">
                    <form method="post" action="{{ url('rooms/bookings') }}">
                        @csrf
                        <input type="hidden" name="room_id" value="{{ $room->id }}">
                        <input type="hidden" name="is_recurring" value="1">

                        <fieldset class="mb-4">
                            <legend class="block text-sm font-medium text-gray-700 mb-1">An welchen Tagen? <span class="text-red-500">*</span></legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach($tage as $key => $tag)
                                    @continue(in_array($key, [0, 6], true) && !$zeigeWochenende)
                                    <label class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-gray-300 bg-white text-sm cursor-pointer hover:bg-gray-50">
                                        <input type="checkbox" name="weekdays[]" value="{{ $key }}" class="w-4 h-4"
                                               @checked(in_array($key, $alteTage, true))>
                                        {{ $tag }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div>
                                <label for="serie_start" class="block text-sm font-medium text-gray-700 mb-1">Von <span class="text-red-500">*</span></label>
                                <input id="serie_start" type="time" name="start" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                                       min="{{ $startZeit }}" max="{{ $endZeit }}" step="300" value="{{ old('start') }}">
                            </div>
                            <div>
                                <label for="serie_ende" class="block text-sm font-medium text-gray-700 mb-1">Bis <span class="text-red-500">*</span></label>
                                <input id="serie_ende" type="time" name="end" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                                       min="{{ $startZeit }}" max="{{ $endZeit }}" step="300" value="{{ old('end') }}">
                            </div>
                            <div>
                                <label for="serie_woche" class="block text-sm font-medium text-gray-700 mb-1">Woche</label>
                                <select id="serie_woche" name="week" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    <option value="">Jede Woche</option>
                                    <option value="A" @selected(old('week') === 'A')>Nur A-Woche</option>
                                    <option value="B" @selected(old('week') === 'B')>Nur B-Woche</option>
                                </select>
                            </div>
                            <div class="col-span-2 sm:col-span-1">
                                <label for="serie_name" class="block text-sm font-medium text-gray-700 mb-1">Wofür? <span class="text-red-500">*</span></label>
                                <input id="serie_name" type="text" maxlength="60" name="name" class="w-full rounded-xl border border-gray-300 px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required value="{{ old('name') }}" placeholder="z.B. Mathe AG">
                            </div>
                        </div>

                        <div class="mt-4 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                            <label class="flex items-start gap-2 cursor-pointer select-none">
                                <input type="checkbox" name="unbefristet_bestaetigt" value="1" required class="w-5 h-5 mt-0.5 shrink-0"
                                       @checked(old('unbefristet_bestaetigt'))>
                                <span><strong>Ja, jede Woche ohne Enddatum buchen.</strong> Der Raum bleibt belegt, bis ich die Buchung lösche. Für einen einmaligen Termin bitte „Einzeltermin“ wählen.</span>
                            </label>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl shadow-sm border-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                                Jede Woche buchen
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Wochennavigation --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex items-center gap-2 flex-1">
                <a href="{{ $wochenUrl('auto', $startOfWeek->copy()->subWeek()) }}" aria-label="Vorherige Woche"
                   class="inline-flex items-center justify-center w-10 h-10 rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                </a>
                <div class="text-center flex-1">
                    <p class="font-semibold text-gray-800 text-sm">
                        KW {{ $startOfWeek->weekOfYear }}
                        &nbsp;({{ $startOfWeek->format('d.m.') }} – {{ $startOfWeek->copy()->addDays(4)->format('d.m.Y') }})
                    </p>
                    @if($hatAbWochen)
                        @if($week)
                            <span class="inline-block text-xs font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 mt-0.5">
                                {{ $week }}-Woche
                                @if($vpWoche && $vpWoche !== $week) (laut Plan ist {{ $vpWoche }}-Woche) @endif
                            </span>
                        @else
                            <span class="inline-block text-xs font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 mt-0.5">
                                A/B-Woche nicht hinterlegt – Termine beider Wochen
                            </span>
                        @endif
                    @endif
                </div>
                <a href="{{ $wochenUrl('auto', $startOfWeek->copy()->addWeek()) }}" aria-label="Nächste Woche"
                   class="inline-flex items-center justify-center w-10 h-10 rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>
            </div>

            @if($hatAbWochen)
                <div class="flex gap-2 sm:ml-2" role="group" aria-label="A/B-Woche anzeigen">
                    @foreach(['A', 'B'] as $ab)
                        <a href="{{ $wochenUrl($ab, $date) }}" @if($week === $ab) aria-current="true" @endif
                           class="flex-1 sm:flex-none text-center px-4 py-2 rounded-xl text-sm font-semibold border {{ $week === $ab ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50' }}">
                            {{ $ab }}-Woche
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        @if($darfBuchen && $room->bookable)
            <p class="px-4 pt-3 text-sm text-gray-500">Tipp: Auf ein freies Feld tippen, um dort zu buchen.</p>
        @endif

        {{-- Ladeindikator (wird nach dem Aufbau der Tabelle entfernt) --}}
        <div id="loadingInfo" class="px-5 py-8 flex flex-col items-center gap-3 text-blue-600">
            <svg class="w-8 h-8 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 12a8 8 0 018-8v4l3-3-3-3v4a8 8 0 100 16v-4l-3 3 3 3v-4a8 8 0 01-8-8z"/>
            </svg>
            <span class="text-sm text-gray-500">Lade Buchungen...</span>
        </div>

        {{-- Wochentabelle --}}
        <div id="weekTableContainer" class="hidden">
            <div class="overflow-x-auto week-table-scroll">
                <table class="w-full border-collapse" style="min-width: 480px; table-layout: fixed;" id="weekTable">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200">
                            <th class="text-xs font-medium text-gray-500 px-2 py-2 text-center border-r border-gray-200" style="width:56px;">Zeit</th>
                            @php
                                $days = [];
                                for($day = $startOfWeek->copy(); $day->lessThanOrEqualTo($endOfWeek); $day->addDay()) {
                                    if (in_array($day->dayOfWeek, [0, 6], true) && !$zeigeWochenende) {
                                        continue;
                                    }
                                    $days[] = [
                                        'date'      => $day->format('Y-m-d'),
                                        'dayOfWeek' => $day->dayOfWeek,
                                        'name'      => $tage[$day->dayOfWeek],
                                        'formatted' => $day->format('d.m.'),
                                        'heute'     => $day->isToday(),
                                    ];
                                }
                            @endphp
                            @foreach($days as $day)
                                <th class="text-sm font-medium px-1 py-2 text-center {{ $day['heute'] ? 'bg-blue-100 text-blue-900' : 'text-gray-700' }}"
                                    data-date="{{ $day['date'] }}" data-weekday="{{ $day['dayOfWeek'] }}" @if($day['heute']) aria-current="date" @endif>
                                    <span class="hidden sm:inline">{{ $day['name'] }}<br></span>
                                    <span class="sm:hidden">{{ mb_substr($day['name'], 0, 2) }}<br></span>
                                    <span class="{{ $day['heute'] ? 'font-semibold' : 'text-gray-500 font-normal' }}">{{ $day['heute'] ? 'heute' : $day['formatted'] }}</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody id="weekTableBody"></tbody>
                </table>
            </div>

            {{-- Legende --}}
            <div class="px-4 py-3 border-t border-gray-100 bg-gray-50">
                <p class="text-xs font-medium text-gray-600 mb-2">Legende</p>
                <div class="flex flex-wrap gap-3 text-xs text-gray-700">
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-teal-500 inline-block"></span> Einzeltermin</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-blue-500 inline-block"></span> Jede Woche</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-violet-500 inline-block"></span> Stundenplan</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-amber-500 inline-block"></span> Vertretungsplan</span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm bg-green-400 inline-block" style="background-image: repeating-linear-gradient(45deg, transparent, transparent 2px, rgba(255,255,255,0.4) 2px, rgba(255,255,255,0.4) 4px);"></span> Raum frei durch Vertretungsplan
                    </span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-gray-200 inline-block"></span> Vergangen (blasser)</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Kalender-Feed --}}
    @if($room->feed_url != "")
    <div class="mt-5 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-2">
            <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <h3 class="font-semibold text-gray-800 text-sm">Kalender-Feed</h3>
        </div>
        <div class="px-5 py-4">
            <p class="text-sm text-gray-600 mb-3">Die Raumbelegung kann in externen Kalenderanwendungen (z.B. Outlook, Google Calendar) abonniert werden.</p>
            <code class="block bg-gray-50 border border-gray-200 rounded-xl px-3 py-2.5 text-xs text-gray-700 break-all">{{ $room->feed_url }}</code>
        </div>
    </div>
    @endif

</div>
</div>

<script>
    const bookings     = {!! $bookingsJson !!};
    const currentWeek  = @json($week);          // null = A/B-Woche unbekannt → Termine beider Wochen
    const startTime    = @json($startZeit);
    const endTime      = @json($endZeit);
    const editUrl      = @json(url('rooms/booking'));
    const darfBuchen   = @json($darfBuchen && $room->bookable);
    const neueBuchung  = @json(session('neue_buchung_id'));

    // ─── Formular ──────────────────────────────────────────────────────────────
    function buchungsformularUmschalten(oeffnen) {
        const panel = document.getElementById('bookingPanel');
        if (!panel) return;
        const offen = oeffnen ?? panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !offen);
        document.getElementById('toggleBookingBtn')?.setAttribute('aria-expanded', offen ? 'true' : 'false');
    }

    function switchTab(tab) {
        ['recurring', 'single'].forEach(t => {
            document.getElementById('pane-' + t)?.classList.toggle('hidden', t !== tab);
            const btn = document.getElementById('tab-' + t);
            if (!btn) return;
            btn.classList.toggle('bg-white', t === tab);
            btn.classList.toggle('shadow-sm', t === tab);
            btn.classList.toggle('text-blue-700', t === tab);
            btn.classList.toggle('text-gray-600', t !== tab);
            btn.setAttribute('aria-selected', t === tab ? 'true' : 'false');
        });
    }

    // Klick auf ein freies Feld: Einzeltermin mit Datum/Uhrzeit vorbelegen
    function freiesFeldBuchen(datum, zeit) {
        const ende = Math.min(timeToMinutes(zeit) + 45, timeToMinutes(endTime));
        buchungsformularUmschalten(true);
        switchTab('single');
        document.getElementById('einzel_datum').value = datum;
        document.getElementById('einzel_start').value = zeit;
        document.getElementById('einzel_ende').value  = minutesToTime(ende);
        const name = document.getElementById('einzel_name');
        document.getElementById('bookingPanel').scrollIntoView({ behavior: 'smooth', block: 'start' });
        setTimeout(() => name.focus({ preventScroll: true }), 300);
    }

    // ─── Hilfsfunktionen ───────────────────────────────────────────────────────
    function timeToMinutes(time) {
        const [h, m] = time.split(':').map(Number);
        return h * 60 + m;
    }
    function minutesToTime(min) {
        return String(Math.floor(min / 60)).padStart(2, '0') + ':' + String(min % 60).padStart(2, '0');
    }
    // Datum/Zeit ohne String-Parsing bauen (Safari kann "YYYY-MM-DD HH:MM" nicht lesen)
    function isPastTime(date, time) {
        const [y, mo, d] = date.split('-').map(Number);
        const [h, mi]    = time.split(':').map(Number);
        return new Date(y, mo - 1, d, h, mi) < new Date();
    }
    function formatTime(t) { return t.substring(0, 5); }
    function calculateDuration(start, end) {
        return Math.max(1, Math.ceil((timeToMinutes(formatTime(end)) - timeToMinutes(formatTime(start))) / 15));
    }

    function generateTimeSlots() {
        const slots = [];
        for (let m = timeToMinutes(startTime); m < timeToMinutes(endTime); m += 15) {
            slots.push(minutesToTime(m));
        }
        return slots;
    }

    function giltAm(b, weekday, date) {
        if (b.is_recurring) {
            return b.weekday == weekday && (!b.week || !currentWeek || b.week === currentWeek);
        }
        return b.date === date;
    }

    // Alle Buchungen, die in diesem 15-Minuten-Feld beginnen oder laufen (Einzeltermine zuerst)
    function bookingsForSlot(weekday, date, time) {
        const cur = timeToMinutes(time);
        return bookings
            .filter(b => giltAm(b, weekday, date))
            .filter(b => {
                const bs = timeToMinutes(formatTime(b.start));
                const be = timeToMinutes(formatTime(b.end));
                return (bs >= cur && bs < cur + 15) || (bs < cur && be > cur);
            })
            .sort((a, b) => (a.is_recurring === b.is_recurring ? 0 : (a.is_recurring ? 1 : -1)));
    }

    // ─── Tabelle rendern ───────────────────────────────────────────────────────
    function renderWeekTable() {
        const tbody     = document.getElementById('weekTableBody');
        const timeSlots = generateTimeSlots();
        const headers   = document.querySelectorAll('th[data-date]');
        const days      = Array.from(headers).map(th => ({
            date: th.dataset.date, weekday: parseInt(th.dataset.weekday), heute: th.hasAttribute('aria-current'),
        }));
        const occupied  = {};

        tbody.innerHTML = '';

        timeSlots.forEach((time, ti) => {
            const row = document.createElement('tr');
            row.className = 'border-b border-gray-100';

            // Zeitspalte (volle Stunden fett)
            const tc = document.createElement('td');
            tc.className = 'text-center border-r border-gray-200 px-1 ' + (time.endsWith(':00') ? 'text-gray-700 font-semibold' : 'text-gray-400');
            tc.style.cssText = 'font-size:0.72rem; width:56px;';
            tc.textContent = time;
            row.appendChild(tc);

            days.forEach((day, di) => {
                if (occupied[`${di}-${ti}`]) return;

                const imFeld  = bookingsForSlot(day.weekday, day.date, time);
                const booking = imFeld[0];
                const cur     = timeToMinutes(time);

                if (booking && timeToMinutes(formatTime(booking.start)) >= cur && timeToMinutes(formatTime(booking.start)) < cur + 15) {
                    row.appendChild(buchungsZelle(booking, day, time, imFeld.length - 1));
                    const duration = calculateDuration(booking.start, booking.end);
                    for (let i = 1; i < duration; i++) occupied[`${di}-${ti + i}`] = true;
                } else if (booking) {
                    // Läuft schon, beginnt aber nicht in einem eigenen Feld (überlappende Termine)
                    row.appendChild(document.createElement('td'));
                } else {
                    row.appendChild(freieZelle(day, time));
                }
            });

            tbody.appendChild(row);
        });

        document.getElementById('loadingInfo')?.remove();
        document.getElementById('weekTableContainer').classList.remove('hidden');

        document.querySelector('[data-neu="1"]')?.scrollIntoView({ block: 'center' });
    }

    function freieZelle(day, time) {
        const cell   = document.createElement('td');
        const isPast = isPastTime(day.date, time);
        cell.style.height = '14px';
        cell.className = isPast ? 'bg-gray-50' : (day.heute ? 'bg-blue-50/40' : '');
        if (!isPast && darfBuchen) {
            cell.className += ' cursor-pointer hover:bg-blue-100';
            cell.title = `Hier buchen (${time} Uhr)`;
            cell.onclick = () => freiesFeldBuchen(day.date, time);
        }
        return cell;
    }

    function buchungsZelle(booking, day, time, weitere) {
        const duration  = calculateDuration(booking.start, booking.end);
        const isPast    = isPastTime(day.date, formatTime(booking.end));
        const cell      = document.createElement('td');
        const source    = booking.source || 'manual';
        const cancelled = booking.cancelled || false;
        const extern    = source === 'indiware_vp' || source === 'indiware_xml';
        let bg, ring, cellTitle = '';

        cell.rowSpan = duration;

        if (source === 'indiware_vp') {
            if (cancelled) {
                bg        = 'bg-green-100 text-green-900';
                ring      = 'ring-1 ring-green-400';
                cellTitle = 'Raum frei durch Vertretungsplan';
                cell.style.backgroundImage = 'repeating-linear-gradient(45deg, transparent, transparent 3px, rgba(74,222,128,0.2) 3px, rgba(74,222,128,0.2) 6px)';
            } else {
                bg        = isPast ? 'bg-amber-100 text-amber-900' : 'bg-amber-500 text-white';
                ring      = 'ring-1 ring-amber-400';
                cellTitle = 'Vertretungsplan';
            }
        } else if (source === 'indiware_xml') {
            bg        = isPast ? 'bg-violet-100 text-violet-900' : 'bg-violet-500 text-white';
            ring      = 'ring-1 ring-violet-400';
            cellTitle = 'Stundenplan';
        } else if (!booking.is_recurring) {
            bg   = isPast ? 'bg-teal-100 text-teal-900' : 'bg-teal-500 text-white';
            ring = 'ring-1 ring-teal-400';
        } else {
            bg   = isPast ? 'bg-blue-100 text-blue-900' : 'bg-blue-500 text-white';
            ring = 'ring-1 ring-blue-400';
        }

        if (String(booking.id) === String(neueBuchung)) {
            ring = 'ring-4 ring-yellow-400';
            cell.dataset.neu = '1';
        }

        cell.className = `booking-cell px-1.5 py-1 align-top ${bg} ${ring} rounded-sm`;
        if (!extern) {
            cell.style.cursor = 'pointer';
            cell.title = booking.darf_bearbeiten ? 'Öffnen zum Ändern oder Löschen' : 'Details ansehen';
            cell.onclick = () => { window.location.href = `${editUrl}/${booking.id}`; };
        } else {
            cell.style.cursor = 'default';
            cell.title = cellTitle;
        }

        const nameDiv = document.createElement('div');
        nameDiv.style.cssText = 'font-size:0.8rem; font-weight:600; line-height:1.25; overflow-wrap:anywhere;';
        nameDiv.textContent = booking.name || 'Belegt';
        cell.appendChild(nameDiv);

        const anzeigeName = booking.lehrer_name || booking.lehrer;
        if (booking.klassen || anzeigeName) {
            const metaDiv = document.createElement('div');
            metaDiv.style.cssText = 'font-size:0.7rem; opacity:0.95; line-height:1.3; overflow-wrap:anywhere; margin-top:1px;';
            metaDiv.textContent = [booking.klassen, anzeigeName].filter(Boolean).join(' · ');
            if (booking.lehrer_name && booking.lehrer && booking.lehrer_name !== booking.lehrer) {
                metaDiv.title = 'Lehrer-Kürzel: ' + booking.lehrer;
            }
            cell.appendChild(metaDiv);
        }

        const timeSpan = document.createElement('div');
        timeSpan.style.cssText = 'font-size:0.7rem; opacity:0.9;';
        timeSpan.textContent = `${formatTime(booking.start)}–${formatTime(booking.end)}`
            + (booking.is_recurring && booking.week && !currentWeek ? ` · nur ${booking.week}-Woche` : '');
        cell.appendChild(timeSpan);

        if (!extern && booking.author) {
            const badge = document.createElement('span');
            badge.style.cssText = 'display:inline-block; font-size:0.65rem; padding:1px 5px; border-radius:4px; background:rgba(255,255,255,0.3); margin-top:2px;';
            badge.textContent = booking.author;
            cell.appendChild(badge);
        }

        if (weitere > 0) {
            const mehr = document.createElement('div');
            mehr.style.cssText = 'font-size:0.65rem; font-weight:600; margin-top:2px;';
            mehr.textContent = weitere === 1 ? '+ 1 weiterer Termin' : `+ ${weitere} weitere Termine`;
            cell.appendChild(mehr);
        }

        return cell;
    }

    document.addEventListener('DOMContentLoaded', function () {
        switchTab(@json($aktiverTab));
        renderWeekTable();
    });
</script>
@endsection
