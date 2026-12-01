@extends('layouts.app')

@push('css')
    @vite(['resources/css/rooms.css'])
@endpush

@section('content')
@php
    $tage      = config('config.days');
    $startZeit = \Carbon\Carbon::createFromTimeString(config('rooms.start_booking'))->format('H:i');
    $endZeit   = \Carbon\Carbon::createFromTimeString(config('rooms.end_booking'))->format('H:i');
    $art       = old('is_recurring', $booking->is_recurring ? '1' : '0') === '1' ? 'recurring' : 'single';
    $zeit      = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('H:i') : '';
    $zurueck   = url('rooms/rooms/'.$room->id.'/auto/'.($booking->booking_date ?? now())->format('Y-m-d'));
    $wer       = match ($booking->source) {
        'indiware_xml' => 'Stundenplan-Import',
        'indiware_vp'  => 'Vertretungsplan-Import',
        default        => $booking->user?->name ?? 'unbekannt',
    };
@endphp
<div class="rooms-wrapper">
<div class="max-w-2xl mx-auto px-3 sm:px-4 md:px-6 py-4 md:py-6">

    {{-- Zurück --}}
    <a href="{{ $zurueck }}"
       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 shadow-sm mb-5">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
        </svg>
        Zurück zu {{ $room->name }}
    </a>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden mb-5">
        <div class="px-5 py-4 border-b border-gray-100">
            <h1 class="text-xl font-bold text-gray-800">{{ $booking->name ?: 'Belegt' }}</h1>
            <p class="text-sm text-gray-500 mt-0.5">
                {{ $room->name }}@if($room->room_number) ({{ $room->room_number }})@endif ·
                @if($booking->is_recurring)
                    jeden {{ $tage[(int) $booking->weekday] ?? '' }}@if($booking->week), nur {{ $booking->week }}-Woche @endif
                @else
                    {{ $booking->booking_date?->locale('de')->isoFormat('dd, DD.MM.YYYY') }}
                @endif
                · {{ $zeit($booking->start) }}–{{ $zeit($booking->end) }} Uhr
            </p>
            <p class="text-sm text-gray-500">Gebucht von: <span class="font-medium text-gray-700">{{ $wer }}</span></p>
        </div>

        @if($hinweis || !$darfBearbeiten)
            <div class="px-5 py-4 text-sm text-gray-700 bg-gray-50">
                {{ $hinweis ?? 'Ändern oder löschen können nur die buchende Person und die Raumverwaltung.' }}
                @if(!$hinweis && $booking->user)
                    Bei Fragen bitte an {{ $booking->user->name }} wenden.
                @endif
            </div>
        @endif

        @if($darfBearbeiten)
        <div class="px-5 py-5" x-data="{ art: @js($art) }">
            <form method="post" action="{{ url('rooms/bookings/'.$booking->id) }}">
                @csrf
                @method('put')
                <input type="hidden" name="room_id" value="{{ $room->id }}">
                <input type="hidden" name="is_recurring" :value="art === 'recurring' ? '1' : '0'" value="{{ $art === 'recurring' ? '1' : '0' }}">

                <fieldset class="mb-4">
                    <legend class="block text-sm font-medium text-gray-700 mb-1">Art</legend>
                    <div class="flex gap-1 bg-gray-100 rounded-xl p-1 w-full sm:w-auto sm:inline-flex">
                        <button type="button" @click="art = 'single'"
                                :class="art === 'single' ? 'bg-white text-blue-700 shadow-sm' : 'text-gray-600'"
                                class="flex-1 sm:flex-none px-4 py-2 rounded-lg text-sm font-medium border-0">Einzeltermin</button>
                        <button type="button" @click="art = 'recurring'"
                                :class="art === 'recurring' ? 'bg-white text-blue-700 shadow-sm' : 'text-gray-600'"
                                class="flex-1 sm:flex-none px-4 py-2 rounded-lg text-sm font-medium border-0">Jede Woche</button>
                    </div>
                </fieldset>

                @if($errors->any())
                    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach($errors->all() as $fehler)
                                <li>{{ $fehler }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Beide Feldgruppen werden serverseitig ausgegeben (funktioniert auch, bevor Alpine geladen ist);
                     die ausgeblendete Gruppe ist deaktiviert und wird nicht mitgesendet. --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4"
                     x-show.important="art === 'recurring'" @if($art !== 'recurring') style="display:none !important" @endif>
                    <div>
                        <label for="edit_weekday" class="block text-sm font-medium text-gray-700 mb-1">Wochentag <span class="text-red-500">*</span></label>
                        <select id="edit_weekday" name="weekday" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                required :disabled="art !== 'recurring'" @disabled($art !== 'recurring')>
                            @foreach($tage as $key => $tag)
                                <option value="{{ $key }}" @selected((int) old('weekday', $booking->booking_date?->dayOfWeek ?? $booking->weekday) === $key)>{{ $tag }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="edit_week" class="block text-sm font-medium text-gray-700 mb-1">Woche</label>
                        <select id="edit_week" name="week" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                :disabled="art !== 'recurring'" @disabled($art !== 'recurring')>
                            <option value="" @selected(old('week', $booking->week) === null || old('week', $booking->week) === '')>Jede Woche</option>
                            <option value="A" @selected(old('week', $booking->week) === 'A')>Nur A-Woche</option>
                            <option value="B" @selected(old('week', $booking->week) === 'B')>Nur B-Woche</option>
                        </select>
                    </div>
                </div>
                <div class="mb-4" x-show="art === 'single'" @if($art !== 'single') style="display:none" @endif>
                    <label for="edit_datum" class="block text-sm font-medium text-gray-700 mb-1">Datum <span class="text-red-500">*</span></label>
                    <input id="edit_datum" type="date" name="booking_date"
                           class="w-full sm:w-auto rounded-xl border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           required :disabled="art !== 'single'" @disabled($art !== 'single')
                           value="{{ old('booking_date', $booking->booking_date ? $booking->booking_date->format('Y-m-d') : '') }}">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label for="edit_start" class="block text-sm font-medium text-gray-700 mb-1">Von <span class="text-red-500">*</span></label>
                        <input id="edit_start" type="time" name="start"
                               class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                               value="{{ old('start', $zeit($booking->start)) }}" min="{{ $startZeit }}" max="{{ $endZeit }}" step="300">
                    </div>
                    <div>
                        <label for="edit_ende" class="block text-sm font-medium text-gray-700 mb-1">Bis <span class="text-red-500">*</span></label>
                        <input id="edit_ende" type="time" name="end"
                               class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                               value="{{ old('end', $zeit($booking->end)) }}" min="{{ $startZeit }}" max="{{ $endZeit }}" step="300">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="edit_name" class="block text-sm font-medium text-gray-700 mb-1">Wofür? <span class="text-red-500">*</span></label>
                        <input id="edit_name" type="text" maxlength="60" name="name"
                               class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" required
                               value="{{ old('name', $booking->name) }}" placeholder="z.B. Mathe AG">
                    </div>
                </div>

                @if($booking->is_recurring)
                    <p x-show="art === 'recurring'" class="mb-4 text-sm text-blue-900 bg-blue-50 border border-blue-200 rounded-xl px-4 py-3">
                        Gilt jede Woche ohne Enddatum, bis die Buchung gelöscht wird.
                    </p>
                @else
                    {{-- Aus einem Einzeltermin wird eine Serie: wie beim Anlegen ausdrücklich bestätigen --}}
                    <div x-show="art === 'recurring'" @if($art !== 'recurring') style="display:none" @endif
                         class="mb-4 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                        <label class="flex items-start gap-2 cursor-pointer select-none">
                            <input type="checkbox" name="unbefristet_bestaetigt" value="1" class="w-5 h-5 mt-0.5 shrink-0"
                                   :required="art === 'recurring'" @checked(old('unbefristet_bestaetigt'))>
                            <span><strong>Ja, künftig jede Woche ohne Enddatum.</strong> Der Raum bleibt belegt, bis ich die Buchung lösche.</span>
                        </label>
                    </div>
                @endif

                {{-- Einzeltermin auf einen regelmäßigen Termin verschoben: wie beim Anlegen überschreiben können --}}
                @if(session('collision_is_recurring') && session('colliding_booking_id'))
                    <input type="hidden" name="colliding_booking_id" value="{{ session('colliding_booking_id') }}">
                    <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <p class="font-semibold mb-1">Hier ist sonst jede Woche ein Termin</p>
                        <p class="mb-2">„{{ session('colliding_booking_name') }}“ belegt den Raum regelmäßig zu dieser Zeit. Nur wenn du sicher bist, dass er an diesem Tag ausfällt:</p>
                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                            <input type="checkbox" name="ueberschreibe_wiederkehrend" value="1" class="w-5 h-5">
                            <span class="font-medium">Trotzdem für dieses Datum buchen</span>
                        </label>
                    </div>
                @elseif(session('type') === 'warning' && session('Meldung'))
                    <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
                        {{ session('Meldung') }}
                    </div>
                @endif

                <button type="submit" class="w-full inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl shadow-sm border-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    Änderungen speichern
                </button>
            </form>
        </div>
        @endif
    </div>

    @if($darfBearbeiten)
    {{-- Buchung löschen --}}
    <div class="bg-white rounded-2xl border border-red-200 shadow-sm overflow-hidden" x-data="{ sicher: false }">
        <div class="px-5 py-4">
            <h2 class="text-base font-semibold text-red-700 mb-1">Buchung löschen</h2>
            <p class="text-sm text-gray-600 mb-4">
                @if($booking->is_recurring)
                    Die Buchung wird für alle Wochen entfernt, der Raum ist danach wieder frei.
                @else
                    Der Termin wird entfernt, der Raum ist danach wieder frei.
                @endif
            </p>
            <form method="post" action="{{ url('rooms/booking/'.$booking->id) }}">
                @csrf
                @method('delete')
                <button type="button" x-show="!sicher" @click="sicher = true"
                        class="w-full px-5 py-2.5 bg-white hover:bg-red-50 text-red-700 text-sm font-semibold rounded-xl border border-red-300">
                    Buchung löschen …
                </button>
                <div x-show.important="sicher" x-cloak class="grid grid-cols-2 gap-2">
                    <button type="button" @click="sicher = false"
                            class="px-4 py-2.5 bg-white hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl border border-gray-300">
                        Abbrechen
                    </button>
                    <button type="submit"
                            class="px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl border-0">
                        Ja, löschen
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

</div>
</div>
@endsection
