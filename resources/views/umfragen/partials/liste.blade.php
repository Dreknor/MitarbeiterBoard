{{--
    Umfragen an einem Thema – auf der Gruppen-Themenseite und der Meeting-Themenseite.
    Erwartet: $theme, $umfragen (UmfrageService::fuerThema), $darfAnlegen, optional $meeting.
    Bringt eigenen .umf-wrapper + CSS mit.
--}}
@once
    @push('css')
        @vite('resources/css/umfragen.css')
    @endpush
@endonce

@if($umfragen->isNotEmpty() || $darfAnlegen)
<div class="umf-wrapper" id="umfragen">
    <section class="umf-card" data-tour="umfragen-karte">
        <div class="umf-card-head">
            <h2 class="umf-card-title"><i class="fas fa-poll"></i> Umfragen <span class="text-gray-400 font-normal text-sm">({{ $umfragen->count() }})</span></h2>
            @if($darfAnlegen)
                <a href="{{ route('umfragen.create', ['theme' => $theme, 'meeting' => ($meeting ?? null)?->id]) }}" class="umf-btn umf-btn-primary umf-btn-sm">
                    <i class="fas fa-plus"></i> Umfrage erstellen
                </a>
            @endif
        </div>

        @if($theme->completed && $umfragen->contains(fn ($u) => $u->laeuft()))
            <p class="px-5 pt-4 text-sm text-amber-800"><i class="fas fa-info-circle"></i> Das Thema ist abgeschlossen – laufende Umfragen bleiben bis zu ihrem Ende geöffnet.</p>
        @endif

        @if($umfragen->isEmpty())
            <p class="px-5 py-4 text-sm text-gray-500">Noch keine Umfrage. Stimmen Sie Termine ab oder holen Sie ein Stimmungsbild ein – anonym oder namentlich.</p>
        @else
            <div>
                @foreach($umfragen as $u)
                    @php
                        $status = $u->status();
                        $stand = $u->stand;
                    @endphp
                    <a href="{{ route('umfragen.show', $u) }}" class="umf-eintrag">
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2 mb-0.5">
                                <span class="font-semibold text-gray-900 truncate">{{ $u->titel }}</span>
                                @if($u->anonym)
                                    <span class="umf-badge umf-badge-violet"><i class="fas fa-user-secret"></i> Anonym</span>
                                @else
                                    <span class="umf-badge umf-badge-blue"><i class="fas fa-user"></i> Namentlich</span>
                                @endif
                            </div>
                            <p class="text-xs text-gray-500">
                                @if($status === 'geplant')
                                    Startet {{ $u->start_at->format('d.m.Y H:i') }} Uhr
                                @elseif($status === 'laeuft')
                                    {{ $u->ende_at ? 'Läuft bis '.$u->ende_at->format('d.m.Y H:i').' Uhr' : 'Läuft (ohne festes Ende)' }}
                                @else
                                    Beendet {{ $u->endeZeitpunkt()?->format('d.m.Y') }}
                                @endif
                                · {{ $stand['teilgenommen'] }} von {{ $stand['berechtigt'] }} teilgenommen
                            </p>
                        </div>
                        <div class="shrink-0">
                            @if($u->kann_antworten)
                                <span class="umf-btn umf-btn-primary umf-btn-sm"><i class="fas fa-vote-yea"></i> Teilnehmen</span>
                            @elseif($u->teilgenommen)
                                <span class="umf-badge umf-badge-green"><i class="fas fa-check"></i> Teilgenommen</span>
                            @elseif($status === 'geplant')
                                <span class="umf-badge umf-badge-amber">Geplant</span>
                            @else
                                <span class="umf-badge umf-badge-gray">{{ $u->statusLabel() }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endif
