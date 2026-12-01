@extends('layouts.app')

@section('title', 'Umfrage: '.$umfrage->titel)

@push('css')
    @vite(['resources/css/umfragen.css'])
@endpush

@php
    use App\Models\Umfragen\Umfrage;
    use App\Models\Umfragen\UmfrageFrage;
    $user = auth()->user();
    $status = $umfrage->status();
    $statusBadge = ['geplant' => 'umf-badge-amber', 'laeuft' => 'umf-badge-green', 'beendet' => 'umf-badge-gray'][$status];
    $darfBeenden = $user->can('close', $umfrage);
    $darfLoeschen = $user->can('delete', $umfrage);
    $darfBearbeiten = $user->can('update', $umfrage);
    $darfZuruecksetzen = $user->can('reset', $umfrage) && $hatAntworten;
    $darfErinnern = $user->can('remind', $umfrage);
    $prozent = $stand['berechtigt'] > 0 ? (int) round($stand['teilgenommen'] / $stand['berechtigt'] * 100) : 0;
    $zeigeStand = $istErsteller || ($zugang['darf'] ?? false);
@endphp

@section('content')
<div class="umf-wrapper umf-seite" x-data="{ dialog: null }" @keydown.escape.window="dialog = null">

    {{-- Kopf --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        @if($zurueck)
            <a href="{{ $zurueck }}" class="umf-btn umf-btn-secondary umf-btn-sm"><i class="fas fa-arrow-left"></i> Zum Thema</a>
        @else
            <span></span>
        @endif
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="umf-btn umf-btn-ghost umf-btn-sm" data-tour-start="umfragen" title="Kurze Einführung">
                <i class="far fa-question-circle"></i><span class="hidden sm:inline">Tour</span>
            </button>
            <a href="{{ url('wiki/umfragen') }}" class="umf-btn umf-btn-ghost umf-btn-sm" target="_blank" title="Handbuch"><i class="fas fa-book"></i><span class="hidden sm:inline">Hilfe</span></a>
            @if($darfBearbeiten)
                <a href="{{ route('umfragen.edit', $umfrage) }}" class="umf-btn umf-btn-secondary umf-btn-sm" data-tour="umf-bearbeiten">
                    <i class="fas fa-pen"></i> Bearbeiten
                </a>
            @endif
            @if($darfErinnern || $darfBeenden || $darfZuruecksetzen || $darfLoeschen)
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" data-tour="umf-verwalten">
                    <button type="button" class="umf-btn umf-btn-secondary umf-btn-sm" @click="open = !open" :aria-expanded="open">
                        <i class="fas fa-ellipsis-h"></i> Verwalten
                    </button>
                    <div x-show="open" x-transition x-cloak class="absolute right-0 mt-2 w-64 bg-white rounded-xl shadow-xl border border-gray-100 py-1 z-40 text-sm text-gray-700">
                        @if($darfErinnern)
                            @if($darfHeuteErinnern)
                                <form method="post" action="{{ route('umfragen.erinnern', $umfrage) }}">
                                    @csrf
                                    <button type="submit" class="w-full text-left px-4 py-2 hover:bg-gray-50 flex items-center gap-2">
                                        <i class="far fa-bell w-4 text-gray-400"></i> Fehlende erinnern
                                    </button>
                                </form>
                            @else
                                <p class="px-4 py-2 text-gray-400 flex items-center gap-2"><i class="far fa-bell w-4"></i> Heute schon erinnert</p>
                            @endif
                        @endif
                        @if($darfBeenden)
                            <button type="button" class="w-full text-left px-4 py-2 hover:bg-gray-50 flex items-center gap-2" @click="dialog = 'beenden'; open = false">
                                <i class="fas fa-flag-checkered w-4 text-gray-400"></i> Jetzt beenden
                            </button>
                        @endif
                        @if($darfZuruecksetzen)
                            <button type="button" class="w-full text-left px-4 py-2 hover:bg-gray-50 flex items-center gap-2 text-amber-700" @click="dialog = 'zuruecksetzen'; open = false">
                                <i class="fas fa-undo w-4"></i> Antworten zurücksetzen
                            </button>
                        @endif
                        @if($darfLoeschen)
                            <button type="button" class="w-full text-left px-4 py-2 hover:bg-red-50 flex items-center gap-2 text-red-600" @click="dialog = 'loeschen'; open = false">
                                <i class="far fa-trash-alt w-4"></i> Umfrage löschen
                            </button>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="umf-card mb-5">
        <div class="p-5 sm:p-6 space-y-3">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="umf-badge {{ $statusBadge }}">{{ $umfrage->statusLabel() }}</span>
                @if($umfrage->anonym)
                    <span class="umf-badge umf-badge-violet"><i class="fas fa-user-secret"></i> Anonym</span>
                @else
                    <span class="umf-badge umf-badge-blue"><i class="fas fa-user"></i> Namentlich</span>
                @endif
                <span class="text-gray-500">
                    Thema „{{ $umfrage->theme->theme }}“
                    @if($umfrage->ersteller) · von {{ $umfrage->ersteller->name }} @endif
                </span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $umfrage->titel }}</h1>
            @if($umfrage->beschreibung)
                <p class="text-sm text-gray-700 whitespace-pre-line">{{ $umfrage->beschreibung }}</p>
            @endif
            <dl class="flex flex-wrap gap-x-5 gap-y-1 text-sm text-gray-600">
                <div><dt class="inline text-gray-400">Start:</dt> <dd class="inline">{{ $umfrage->start_at->format('d.m.Y H:i') }} Uhr</dd></div>
                @if($umfrage->beendet_at)
                    <div><dt class="inline text-gray-400">Beendet:</dt> <dd class="inline">{{ $umfrage->beendet_at->format('d.m.Y H:i') }} Uhr</dd></div>
                @elseif($umfrage->ende_at)
                    <div><dt class="inline text-gray-400">Ende:</dt> <dd class="inline">{{ $umfrage->ende_at->format('d.m.Y H:i') }} Uhr</dd></div>
                @else
                    <div><dt class="inline text-gray-400">Ende:</dt> <dd class="inline">offen (wird manuell beendet)</dd></div>
                @endif
                <div><dt class="inline text-gray-400">Ergebnisse:</dt> <dd class="inline">{{ Umfrage::ERGEBNISSE_OPTIONEN[$umfrage->ergebnisse_sichtbar] }}</dd></div>
            </dl>
        </div>

        @if($umfrage->texte_geaendert_at)
            <div class="px-5 sm:px-6 pb-3">
                <div class="umf-alert umf-alert-warning">
                    <i class="fas fa-pen"></i>
                    <p>Texte wurden nach den ersten Antworten geändert – am {{ $umfrage->texte_geaendert_at->format('d.m.Y \u\m H:i') }} Uhr{{ $umfrage->texteGeaendertVon ? ' von '.$umfrage->texteGeaendertVon->name : '' }}. Antwortmöglichkeiten bleiben dabei immer unverändert.</p>
                </div>
            </div>
        @endif

        {{-- Was mit meinen Antworten passiert --}}
        <div class="px-5 sm:px-6 pb-5" data-tour="umf-modus">
            @if($umfrage->anonym)
                <div class="umf-alert umf-alert-anonym">
                    <i class="fas fa-user-secret"></i>
                    <div>
                        <p class="font-semibold">Anonyme Umfrage</p>
                        <p>Ihre Antworten werden <strong>ohne Namen und ohne Uhrzeit</strong> gespeichert und bis zum Ende nur verschlüsselt und mit allen anderen gemischt aufbewahrt. Über das MitarbeiterBoard kann niemand – auch nicht die Leitung oder Administrator:innen im Board – eine Antwort Ihnen zuordnen. Nur wer direkten Zugriff auf den Server hat, könnte mit erheblichem technischem Aufwand Rückschlüsse ziehen. Festgehalten wird nur, <em>dass</em> Sie teilgenommen haben (damit niemand doppelt abstimmt und Erinnerungen nur an Fehlende gehen).</p>
                        <p class="mt-1">Ergebnisse gibt es für alle – auch für die erstellende Person – erst <strong>nach dem Ende</strong> und nur ab {{ Umfrage::MINDEST_ANTWORTEN }} Antworten. Eine abgeschickte Antwort lässt sich nicht mehr ändern.</p>
                    </div>
                </div>
            @else
                <div class="umf-alert umf-alert-info">
                    <i class="fas fa-user"></i>
                    <div>
                        <p class="font-semibold">Namentliche Umfrage</p>
                        <p>
                            Ihr Name wird zu Ihren Antworten gespeichert.
                            @if($umfrage->namen_sichtbar === Umfrage::NAMEN_ALLE)
                                Wer wie geantwortet hat, sehen <strong>alle Teilnehmenden</strong>, sobald sie die Ergebnisse sehen.
                            @else
                                Wer wie geantwortet hat, sieht <strong>nur {{ $umfrage->ersteller?->name ?? 'die erstellende Person' }}</strong>; alle anderen sehen nur die Summen.
                            @endif
                            Solange die Umfrage läuft, können Sie Ihre Antwort ändern.
                        </p>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Stand der Teilnahme --}}
    @if($zeigeStand && $status !== 'geplant')
        <section class="umf-card p-5 mb-5" data-tour="umf-stand">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <h2 class="umf-card-title"><i class="fas fa-users"></i> Teilnahme</h2>
                <span class="text-sm font-semibold text-gray-700">{{ $stand['teilgenommen'] }} von {{ $stand['berechtigt'] }} ({{ $prozent }} %)</span>
            </div>
            <div class="umf-fortschritt" role="progressbar" aria-valuenow="{{ $prozent }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $prozent }}%"></span></div>
            @if($fehlende !== null && $fehlende->isNotEmpty() && $umfrage->laeuft())
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer text-gray-600">Noch nicht teilgenommen ({{ $fehlende->count() }})</summary>
                    <p class="mt-2 text-gray-700">{{ $fehlende->pluck('name')->join(', ') }}</p>
                </details>
            @elseif($umfrage->anonym && $istErsteller)
                <p class="umf-hint">Bei anonymen Umfragen wird nicht angezeigt, wer noch fehlt. „Fehlende erinnern“ erreicht trotzdem nur diese Personen.</p>
            @endif
        </section>
    @endif

    {{-- Teilnahme --}}
    @if($formularZeigen)
        <form method="post" action="{{ route('umfragen.antworten', $umfrage) }}" class="space-y-4 mb-6" data-tour="umf-formular"
              x-data="{ sendet: false, bestaetigt: {{ $umfrage->anonym ? 'false' : 'true' }}, nachfragen: false }"
              @submit="if (!bestaetigt) { $event.preventDefault(); nachfragen = true; return; } sendet = true">
            @csrf
            <div class="flex items-center justify-between gap-2">
                <h2 class="umf-section-title">{{ $teilgenommen ? 'Antwort ändern' : 'Ihre Antwort' }}</h2>
                <span class="text-xs text-gray-500"><span class="umf-required">*</span> Pflichtfrage</span>
            </div>

            @if($errors->any())
                <div class="umf-alert umf-alert-danger" role="alert">
                    <i class="fas fa-exclamation-circle"></i>
                    <ul class="space-y-0.5">@foreach($errors->all() as $fehler)<li>{{ $fehler }}</li>@endforeach</ul>
                </div>
            @endif

            @foreach($umfrage->fragen as $nr => $frage)
                @php
                    $feld = 'antworten.'.$frage->id;
                    $eigen = $eigene[$frage->id] ?? ['optionen' => [], 'wert' => null, 'sonstiges' => null];
                    $alt = old('antworten.'.$frage->id, $frage->typ === UmfrageFrage::MEHRFACH
                        ? array_merge(array_map('strval', $eigen['optionen']), $eigen['sonstiges'] !== null ? ['__sonstiges'] : [])
                        : ($eigen['sonstiges'] !== null ? '__sonstiges' : ($eigen['optionen'][0] ?? $eigen['wert'])));
                    $altSonst = old('sonstiges.'.$frage->id, $eigen['sonstiges']);
                @endphp
                <div role="group" aria-labelledby="fl-{{ $frage->id }}" class="umf-frage {{ $errors->has($feld) ? 'is-invalid' : '' }}"
                          x-data="{ sonst: {{ ($frage->typ === UmfrageFrage::MEHRFACH ? in_array('__sonstiges', (array) $alt, true) : $alt === '__sonstiges') ? 'true' : 'false' }} }">
                    <div id="fl-{{ $frage->id }}" class="flex items-start gap-3 mb-3 w-full">
                        <span class="umf-frage-nr">{{ $nr + 1 }}</span>
                        <span class="flex-1 min-w-0">
                            <span class="block font-semibold text-gray-900">{{ $frage->text }}@if($frage->pflicht) <span class="umf-required" title="Pflichtfrage">*</span>@endif</span>
                            @if($frage->hinweis)<span class="block text-sm text-gray-500 mt-0.5">{{ $frage->hinweis }}</span>@endif
                            @if($frage->typ === UmfrageFrage::MEHRFACH)<span class="block text-xs text-gray-400 mt-0.5">Mehrere Antworten möglich</span>@endif
                        </span>
                    </div>

                    @switch($frage->typ)
                        @case(UmfrageFrage::TEXT)
                            <textarea name="antworten[{{ $frage->id }}]" rows="3" maxlength="2000" class="umf-textarea" aria-label="Antwort auf Frage {{ $nr + 1 }}" @if($frage->pflicht) required @endif>{{ is_string($alt) ? $alt : '' }}</textarea>
                            @if($umfrage->anonym)
                                <p class="umf-hint"><i class="fas fa-info-circle"></i> Achtung: Was Sie hier schreiben (Formulierungen, Details), kann Rückschlüsse auf Sie zulassen.</p>
                            @endif
                            @break

                        @case(UmfrageFrage::SKALA)
                            <div class="umf-skala" role="radiogroup">
                                @foreach(UmfrageFrage::SKALA_WERTE as $w)
                                    <div class="relative">
                                        <input type="radio" id="f{{ $frage->id }}-{{ $w }}" name="antworten[{{ $frage->id }}]" value="{{ $w }}" @checked((string) $alt === (string) $w) @if($frage->pflicht) required @endif>
                                        <label for="f{{ $frage->id }}-{{ $w }}">{{ $w }}</label>
                                    </div>
                                @endforeach
                            </div>
                            @if($frage->skala_min || $frage->skala_max)
                                <div class="flex justify-between gap-4 mt-1.5 text-xs text-gray-500">
                                    <span>1 = {{ $frage->skala_min }}</span><span class="text-right">5 = {{ $frage->skala_max }}</span>
                                </div>
                            @endif
                            @break

                        @default
                            @php $mehrfach = $frage->typ === UmfrageFrage::MEHRFACH; @endphp
                            <div class="space-y-2">
                                @foreach($frage->optionen as $option)
                                    <label class="umf-option">
                                        @if($mehrfach)
                                            <input type="checkbox" name="antworten[{{ $frage->id }}][]" value="{{ $option->id }}" @checked(in_array((string) $option->id, array_map('strval', (array) $alt), true))>
                                        @else
                                            <input type="radio" name="antworten[{{ $frage->id }}]" value="{{ $option->id }}" @checked((string) $alt === (string) $option->id) @change="sonst = false" @if($frage->pflicht) required @endif>
                                        @endif
                                        <span>{{ $option->text }}</span>
                                    </label>
                                @endforeach
                                @if($frage->erlaubtSonstiges())
                                    <label class="umf-option">
                                        @if($mehrfach)
                                            <input type="checkbox" name="antworten[{{ $frage->id }}][]" value="__sonstiges" x-model="sonst" @checked(in_array('__sonstiges', (array) $alt, true))>
                                        @else
                                            <input type="radio" name="antworten[{{ $frage->id }}]" value="__sonstiges" @change="sonst = true" @checked($alt === '__sonstiges')>
                                        @endif
                                        <span>Sonstiges</span>
                                    </label>
                                    <div x-show="sonst" x-cloak>
                                        <input type="text" name="sonstiges[{{ $frage->id }}]" value="{{ $altSonst }}" maxlength="500" class="umf-input" placeholder="Bitte angeben …" aria-label="Sonstiges zu Frage {{ $nr + 1 }}" :required="sonst">
                                    </div>
                                @endif
                            </div>
                    @endswitch

                    @error($feld)<p class="umf-error">{{ $message }}</p>@enderror
                </div>
            @endforeach

            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
                <p class="text-xs text-gray-500">
                    @if($umfrage->anonym)
                        <i class="fas fa-lock"></i> Anonym – nach dem Absenden nicht mehr änderbar.
                    @else
                        <i class="fas fa-user"></i> Namentlich – Sie können Ihre Antwort bis zum Ende ändern.
                    @endif
                </p>
                <div class="flex gap-2">
                    @if($teilgenommen)
                        <a href="{{ route('umfragen.show', $umfrage) }}" class="umf-btn umf-btn-secondary">Abbrechen</a>
                    @endif
                    <button type="submit" class="umf-btn umf-btn-primary w-full sm:w-auto" :disabled="sendet">
                        <i class="fas fa-paper-plane"></i> {{ $teilgenommen ? 'Änderung speichern' : 'Absenden' }}
                    </button>
                </div>
            </div>

            @if($umfrage->anonym)
                <div class="umf-dialog-backdrop" x-show.important="nachfragen" x-cloak @click.self="nachfragen = false" @keydown.escape.window="nachfragen = false">
                    <div class="umf-dialog" role="dialog" aria-modal="true" aria-labelledby="dlg-absenden">
                        <h3 id="dlg-absenden" class="text-lg font-bold">Anonym absenden?</h3>
                        <p class="text-sm text-gray-600">Ihre Antwort wird ohne Namen gespeichert und lässt sich danach <strong>nicht mehr ändern</strong> – auch nicht von Ihnen.</p>
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" class="umf-btn umf-btn-secondary" @click="nachfragen = false">Noch einmal prüfen</button>
                            <button type="button" class="umf-btn umf-btn-primary" @click="bestaetigt = true; nachfragen = false; $nextTick(() => $root.requestSubmit())"><i class="fas fa-paper-plane"></i> Endgültig absenden</button>
                        </div>
                    </div>
                </div>
            @endif
        </form>
    @else
        <div class="mb-5">
            @if($status === 'geplant')
                <div class="umf-alert umf-alert-warning"><i class="far fa-clock"></i><p>Die Umfrage startet am {{ $umfrage->start_at->format('d.m.Y') }} um {{ $umfrage->start_at->format('H:i') }} Uhr.</p></div>
            @elseif($teilgenommen)
                <div class="umf-alert umf-alert-success">
                    <i class="fas fa-check-circle"></i>
                    <div class="flex-1 flex flex-wrap items-center justify-between gap-2">
                        <p>Sie haben teilgenommen. Danke!</p>
                        @if($darfAntworten && ! $umfrage->anonym)
                            <a href="{{ route('umfragen.show', ['umfrage' => $umfrage, 'aendern' => 1]) }}" class="umf-btn umf-btn-secondary umf-btn-sm"><i class="fas fa-pen"></i> Antwort ändern</a>
                        @endif
                    </div>
                </div>
            @elseif($status === 'beendet')
                <div class="umf-alert umf-alert-info"><i class="fas fa-flag-checkered"></i><p>Die Umfrage ist beendet.</p></div>
            @elseif(! $berechtigt)
                <div class="umf-alert umf-alert-info"><i class="fas fa-info-circle"></i><p>Sie gehören nicht zum Kreis der Teilnehmenden dieses Themas.</p></div>
            @endif
        </div>
    @endif

    {{-- Ergebnisse --}}
    <section class="space-y-4" data-tour="umf-ergebnisse" id="ergebnisse">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="umf-section-title">Ergebnisse</h2>
            @if($ergebnisse)
                <div class="flex gap-2" data-tour="umf-export">
                    <a href="{{ route('umfragen.export', [$umfrage, 'xlsx']) }}" class="umf-btn umf-btn-secondary umf-btn-sm"><i class="far fa-file-excel"></i> Excel</a>
                    <a href="{{ route('umfragen.export', [$umfrage, 'pdf']) }}" target="_blank" class="umf-btn umf-btn-secondary umf-btn-sm"><i class="far fa-file-pdf"></i> PDF</a>
                </div>
            @endif
        </div>

        @if($ergebnisse)
            @include('umfragen.partials.ergebnisse', ['ergebnisse' => $ergebnisse, 'umfrage' => $umfrage])
        @elseif($zugang['grund'])
            <div class="umf-alert umf-alert-info"><i class="fas fa-eye-slash"></i><p>{{ $zugang['grund'] }}</p></div>
        @endif
    </section>

    {{-- Dialoge --}}
    @if($darfBeenden)
        <div class="umf-dialog-backdrop" x-show.important="dialog === 'beenden'" x-cloak @click.self="dialog = null">
            <form method="post" action="{{ route('umfragen.beenden', $umfrage) }}" class="umf-dialog" role="dialog" aria-modal="true" aria-labelledby="dlg-beenden">
                @csrf
                <h3 id="dlg-beenden" class="text-lg font-bold">Umfrage jetzt beenden?</h3>
                <p class="text-sm text-gray-600">Danach kann niemand mehr antworten. Das lässt sich nicht rückgängig machen.</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="umf-btn umf-btn-secondary" @click="dialog = null">Abbrechen</button>
                    <button type="submit" class="umf-btn umf-btn-primary"><i class="fas fa-flag-checkered"></i> Beenden</button>
                </div>
            </form>
        </div>
    @endif
    @if($darfZuruecksetzen)
        <div class="umf-dialog-backdrop" x-show.important="dialog === 'zuruecksetzen'" x-cloak @click.self="dialog = null">
            <form method="post" action="{{ route('umfragen.zuruecksetzen', $umfrage) }}" class="umf-dialog" role="dialog" aria-modal="true" aria-labelledby="dlg-reset" x-data="{ ok: false }">
                @csrf
                <h3 id="dlg-reset" class="text-lg font-bold">Alle Antworten löschen?</h3>
                <p class="text-sm text-gray-600">Alle {{ $stand['teilgenommen'] }} Antworten werden endgültig gelöscht. Danach können Sie die Fragen wieder frei bearbeiten – alle müssen erneut teilnehmen.</p>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="bestaetigung" value="1" x-model="ok"> Ja, alle Antworten endgültig löschen</label>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="umf-btn umf-btn-secondary" @click="dialog = null">Abbrechen</button>
                    <button type="submit" class="umf-btn umf-btn-danger" :disabled="!ok"><i class="fas fa-undo"></i> Zurücksetzen</button>
                </div>
            </form>
        </div>
    @endif
    @if($darfLoeschen)
        <div class="umf-dialog-backdrop" x-show.important="dialog === 'loeschen'" x-cloak @click.self="dialog = null">
            <form method="post" action="{{ route('umfragen.destroy', $umfrage) }}" class="umf-dialog" role="dialog" aria-modal="true" aria-labelledby="dlg-loeschen">
                @csrf
                @method('DELETE')
                <h3 id="dlg-loeschen" class="text-lg font-bold">Umfrage löschen?</h3>
                <p class="text-sm text-gray-600">Die Umfrage „{{ $umfrage->titel }}“ wird mit allen Fragen und {{ $stand['teilgenommen'] }} Antworten endgültig gelöscht.</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="umf-btn umf-btn-secondary" @click="dialog = null">Abbrechen</button>
                    <button type="submit" class="umf-btn umf-btn-danger"><i class="far fa-trash-alt"></i> Löschen</button>
                </div>
            </form>
        </div>
    @endif
</div>

<x-tour id="umfragen" :steps="[
    ['target' => 'umf-modus', 'title' => 'Anonym oder namentlich', 'text' => 'Hier steht, was mit Ihren Antworten passiert: Bei anonymen Umfragen wird Ihr Name nicht gespeichert, bei namentlichen steht, wer die Namen sehen darf.'],
    $formularZeigen ? ['target' => 'umf-formular', 'title' => 'Teilnehmen', 'text' => 'Beantworten Sie die Fragen und senden Sie ab. Mit * markierte Fragen sind Pflicht.'] : null,
    $zeigeStand && $status !== 'geplant' ? ['target' => 'umf-stand', 'title' => 'Teilnahme', 'text' => 'Wie viele der Teilnahmeberechtigten schon geantwortet haben.'] : null,
    ['target' => 'umf-ergebnisse', 'title' => 'Ergebnisse', 'text' => 'Bei namentlichen Umfragen legt die erstellende Person fest, wann die Ergebnisse sichtbar sind. Anonyme Ergebnisse erscheinen für alle erst nach dem Ende und ab '.Umfrage::MINDEST_ANTWORTEN.' Antworten, Freitexte in zufälliger Reihenfolge.'],
    $darfErinnern || $darfBeenden ? ['target' => 'umf-verwalten', 'title' => 'Verwalten', 'text' => 'Fehlende einmal am Tag erinnern, die Umfrage vorzeitig beenden, Antworten zurücksetzen oder die Umfrage löschen.'] : null,
    $darfBearbeiten ? ['target' => 'umf-bearbeiten', 'title' => 'Bearbeiten', 'text' => 'Solange niemand geantwortet hat, ist alles änderbar. Danach nur noch Texte (Tippfehler) und das Ende.'] : null,
]" />
@endsection
