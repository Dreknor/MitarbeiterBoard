@extends('layouts.app')

@push('css')
    @vite('resources/css/themes.css')
@endpush

@section('content')
<div class="theme-wrapper" x-data>
    <div class="mb-4">
        @if($group->use_meetings)
            <a href="{{ url($group->name.'/meetings') }}" class="thm-btn thm-btn-secondary"><i class="fas fa-arrow-left"></i> Zurück</a>
        @else
            <a href="{{ url($group->name.'/themes#'.$date->format('Ymd')) }}" class="thm-btn thm-btn-secondary"><i class="fas fa-arrow-left"></i> Zurück zu den Themen</a>
        @endif
    </div>

    <div class="thm-card">
        <div class="thm-band thm-band-blue">
            <h1 class="text-xl font-bold"><i class="fas fa-user-check mr-1"></i> Anwesenheit zur Besprechung am {{ $date->format('d.m.Y') }}</h1>
        </div>

        @if($date->isToday())
            <form method="post" action="{{ url($group->name.'/presences/add') }}">
                @csrf
                <div class="p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <p class="text-sm text-gray-500">Pro Person eine Auswahl antippen, dann speichern.</p>
                        <button type="button" class="thm-btn thm-btn-secondary thm-btn-sm"
                                @click="$el.closest('form').querySelectorAll('[role=radiogroup]').forEach(g => { if (!g.querySelector('input:checked')) g.querySelector('input[value=presence]').checked = true })">
                            <i class="fas fa-check-double"></i> Übrige als anwesend
                        </button>
                    </div>
                    <ul class="space-y-2">
                        @foreach($users as $user)
                            <li class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-3 p-2 sm:p-3 rounded-xl border border-gray-100 bg-gray-50/40">
                                <div class="flex items-center gap-2 font-medium text-gray-800 px-1 sm:px-0">
                                    @if($user->getMedia('profile')->count() != 0)
                                        <span class="thm-avatar"><img src="{{ $user->photo() }}" alt="" title="{{ $user->name }}"></span>
                                    @endif
                                    {{ $user->name }}
                                </div>
                                @php $eintrag = $presences->where('user_id', $user->id)->first(); @endphp
                                <div class="grid grid-cols-3 gap-0.5 sm:gap-1 p-0.5 sm:p-1 rounded-xl bg-gray-100 w-full sm:w-auto sm:min-w-[22rem]" role="radiogroup" aria-label="Anwesenheit {{ $user->name }}">
                                    @foreach([
                                        'presence' => ['Anwesend', 'fa-check', 'peer-checked:bg-emerald-600', $eintrag?->presence],
                                        'online'   => ['Online', 'fa-wifi', 'peer-checked:bg-blue-600', $eintrag?->online],
                                        'excused'  => ['Entschuldigt', 'fa-ban', 'peer-checked:bg-red-600', $eintrag?->excused],
                                    ] as $wert => [$text, $icon, $farbe, $aktiv])
                                        <label class="relative cursor-pointer" style="display:block; margin:0">
                                            <input type="radio" name="presence_{{ $user->id }}" value="{{ $wert }}" class="peer sr-only" @checked($aktiv)>
                                            <span class="flex flex-col sm:flex-row items-center justify-center min-w-0 gap-0.5 sm:gap-1.5 min-h-12 sm:min-h-11 px-0.5 sm:px-2 rounded-lg text-[11px] sm:text-sm leading-tight font-semibold text-gray-600 transition-colors hover:bg-white/70 peer-checked:text-white peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 {{ $farbe }}">
                                                <i class="fas {{ $icon }} text-xs"></i> <span class="text-center hyphens-auto break-words max-w-full">{{ $text }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <button type="submit" class="thm-btn thm-btn-primary w-full mt-4"><i class="fas fa-save"></i> Speichern</button>
                </div>
            </form>
        @else
            <div class="p-5">
                <ul class="space-y-2">
                    @foreach($users as $user)
                        <li class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3 rounded-xl border border-gray-100 bg-gray-50/40">
                            <div class="flex items-center gap-2 font-medium text-gray-800">
                                @if($user->getMedia('profile')->count() != 0)
                                    <span class="thm-avatar"><img src="{{ $user->photo() }}" alt="" title="{{ $user->name }}"></span>
                                @endif
                                {{ $user->name }}
                            </div>
                            <div class="flex flex-wrap gap-4 text-sm">
                                @if($presences->where('user_id', $user->id)->where('presence', '1')->count() > 0)
                                    <span class="text-emerald-600"><i class="fas fa-check"></i> anwesend</span>
                                @endif
                                @if($presences->where('user_id', $user->id)->where('online', '1')->count() > 0)
                                    <span class="text-blue-600"><i class="fas fa-wifi"></i> online</span>
                                @endif
                                @if($presences->where('user_id', $user->id)->where('excused', '1')->count() > 0)
                                    <span class="text-red-600"><i class="fas fa-ban"></i> entschuldigt</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Gäste --}}
        <div class="px-5 py-4 border-t border-gray-100 bg-gray-50">
            <h2 class="thm-section-title mb-2">Gäste</h2>
            <ul class="space-y-2">
                @foreach($presences->filter(fn($presence) => $presence->guest_name != null) as $guest)
                    <li class="flex items-center justify-between gap-2 p-2 rounded-lg border border-gray-100 bg-white">
                        <span class="text-gray-800">{{ $guest->guest_name }}</span>
                        @if($date->isToday())
                            <a href="{{ url($group->name.'/presences/'.$guest->id.'/deleteGuest') }}" class="thm-btn thm-btn-secondary thm-btn-sm text-red-500" title="Gast entfernen" aria-label="Gast {{ $guest->guest_name }} entfernen">
                                <i class="fas fa-trash"></i>
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if($date->isToday())
                <form method="post" action="{{ url($group->name.'/presences/addGuest') }}" class="mt-3 flex flex-col sm:flex-row gap-2">
                    @csrf
                    <input type="text" name="guest_name" class="thm-input flex-1" placeholder="Name des Gastes">
                    <button type="submit" class="thm-btn thm-btn-primary"><i class="fas fa-plus"></i> Gast hinzufügen</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
