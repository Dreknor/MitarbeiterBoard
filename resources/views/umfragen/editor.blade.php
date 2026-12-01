@extends('layouts.app')

@section('title', $umfrage ? 'Umfrage bearbeiten' : 'Neue Umfrage')

@push('css')
    @vite(['resources/css/umfragen.css', 'resources/js/umfragen.js'])
@endpush

@php
    use App\Models\Umfragen\Umfrage;
    use App\Models\Umfragen\UmfrageFrage;
    $config = [
        'url' => $umfrage
            ? route('umfragen.update', $umfrage)
            : route('umfragen.store', ['theme' => $theme, 'meeting' => $meeting?->id]),
        'methode' => $umfrage ? 'PUT' : 'POST',
        'gesperrt' => $gesperrt,
        'typen' => UmfrageFrage::TYPEN,
        'daten' => $daten,
    ];
@endphp

@section('content')
<div class="umf-wrapper umf-seite" x-data="umfrageEditor(@js($config))" x-cloak>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <a href="{{ $zurueck }}" class="umf-btn umf-btn-secondary umf-btn-sm"><i class="fas fa-arrow-left"></i> {{ $umfrage ? 'Zur Umfrage' : 'Zum Thema' }}</a>
<div class="flex items-center gap-1"><button type="button" class="umf-btn umf-btn-ghost umf-btn-sm" data-tour-start="umfragen-editor"><i class="far fa-question-circle"></i> Tour</button>
            <a href="{{ url('wiki/umfragen') }}" class="umf-btn umf-btn-ghost umf-btn-sm" target="_blank" title="Handbuch"><i class="fas fa-book"></i><span class="hidden sm:inline">Hilfe</span></a></div>
    </div>

    <div class="mb-5">
        <p class="text-sm text-gray-500">Thema „{{ $theme->theme }}“{{ $meeting ? ' · Meeting '.$meeting->date->format('d.m.Y') : ($theme->group ? ' · Gruppe '.$theme->group->name : '') }}</p>
        <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $umfrage ? 'Umfrage bearbeiten' : 'Neue Umfrage' }}</h1>
    </div>

    @if($gesperrt)
        <div class="umf-alert umf-alert-warning mb-5">
            <i class="fas fa-lock"></i>
            <p>Es gibt bereits Antworten. Änderbar sind nur noch <strong>Titel, Beschreibung, Fragetexte, Hinweise</strong> (z. B. Tippfehler) und das <strong>Ende</strong>. Jede Textänderung wird auf der Umfrage und im Export vermerkt. Modus, Sichtbarkeit, Fragetypen, Antwortmöglichkeiten und Skalen-Beschriftungen sind fest – für größere Änderungen auf der Umfrageseite „Antworten zurücksetzen“ wählen (alle Teilnehmenden werden dann benachrichtigt).</p>
        </div>
    @endif

    {{-- Fehler --}}
    <div x-ref="fehler" x-show="fehler.length" class="umf-alert umf-alert-danger mb-5" role="alert">
        <i class="fas fa-exclamation-circle"></i>
        <div>
            <ul class="space-y-0.5"><template x-for="f in fehler" :key="f"><li x-text="f"></li></template></ul>
            <button type="button" x-show="konflikt" class="umf-btn umf-btn-secondary umf-btn-sm mt-2" @click="geaendert = false; location.reload()"><i class="fas fa-sync"></i> Neu laden</button>
        </div>
    </div>

    <form @submit.prevent="speichern()" class="space-y-5" novalidate>

        {{-- Eckdaten --}}
        <section class="umf-card p-5 space-y-4" data-tour="umfe-eckdaten">
            <div>
                <label for="umf-titel" class="umf-label">Titel <span class="umf-required">*</span></label>
                <input id="umf-titel" type="text" class="umf-input" x-model="d.titel" maxlength="200" placeholder="z. B. Termin für den Pädagogischen Tag" required>
            </div>
            <div>
                <label for="umf-beschreibung" class="umf-label">Beschreibung <span class="text-gray-400 font-normal">(optional)</span></label>
                <textarea id="umf-beschreibung" class="umf-textarea" rows="3" x-model="d.beschreibung" maxlength="5000" placeholder="Worum geht es? Was passiert mit dem Ergebnis?"></textarea>
            </div>
        </section>

        {{-- Modus --}}
        <section class="umf-card p-5 space-y-4" data-tour="umfe-modus">
            <h2 class="umf-card-title"><i class="fas fa-user-shield"></i> Anonym oder namentlich?</h2>
            <div class="umf-wahl" role="radiogroup">
                <label class="umf-wahl-option" :class="{ 'is-active': !d.anonym, 'is-disabled': gesperrt }">
                    <input type="radio" :value="false" :checked="!d.anonym" @change="d.anonym = false" :disabled="gesperrt">
                    <span class="umf-wahl-icon bg-blue-100 text-blue-700"><i class="fas fa-user"></i></span>
                    <span>
                        <span class="block font-semibold text-gray-900">Namentlich</span>
                        <span class="block text-sm text-gray-600">Antworten werden mit Namen gespeichert. Teilnehmende können ihre Antwort bis zum Ende ändern.</span>
                    </span>
                </label>
                <label class="umf-wahl-option" :class="{ 'is-active': d.anonym, 'is-disabled': gesperrt }">
                    <input type="radio" :value="true" :checked="d.anonym" @change="d.anonym = true; d.ergebnisse_sichtbar = 'nach_ende'" :disabled="gesperrt">
                    <span class="umf-wahl-icon bg-violet-100 text-violet-700"><i class="fas fa-user-secret"></i></span>
                    <span>
                        <span class="block font-semibold text-gray-900">Anonym</span>
                        <span class="block text-sm text-gray-600">Ohne Namen gespeichert – auch Sie sehen nicht, wer wie geantwortet hat. Ergebnisse erst nach dem Ende.</span>
                    </span>
                </label>
            </div>
            <p class="umf-hint" x-show="!gesperrt"><i class="fas fa-lock"></i> Nach der ersten Antwort lässt sich der Modus nicht mehr ändern.</p>

            <div x-show="!d.anonym" class="pt-1">
                <label for="umf-namen" class="umf-label">Wer sieht, wer wie geantwortet hat?</label>
                <select id="umf-namen" class="umf-select" x-model="d.namen_sichtbar" :disabled="gesperrt">
                    @foreach(Umfrage::NAMEN_OPTIONEN as $wert => $label)
                        <option value="{{ $wert }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div x-show="!d.anonym">
                <label for="umf-ergebnisse" class="umf-label">Ergebnisse für Teilnehmende sichtbar …</label>
                <select id="umf-ergebnisse" class="umf-select" x-model="d.ergebnisse_sichtbar" :disabled="gesperrt">
                    @foreach(Umfrage::ERGEBNISSE_OPTIONEN as $wert => $label)
                        <option value="{{ $wert }}">{{ $label }}</option>
                    @endforeach
                </select>
                <p class="umf-hint">Sie selbst sehen die Ergebnisse immer.</p>
            </div>
            <p class="umf-alert umf-alert-anonym" x-show="d.anonym">
                <i class="fas fa-eye-slash"></i>
                <span>Ergebnisse anonymer Umfragen sieht <strong>niemand vor dem Ende</strong> – auch Sie nicht – und nur ab {{ Umfrage::MINDEST_ANTWORTEN }} Antworten (Ihre eigene zählt nicht mit). Sonst ließe sich eine neue Antwort durch Vergleichen zweier Zwischenstände ablesen. Den Stand der Teilnahme („x von y“) sehen Sie jederzeit.</span>
            </p>
            </div>
        </section>

        {{-- Zeitraum --}}
        <section class="umf-card p-5 space-y-4" data-tour="umfe-zeitraum">
            <h2 class="umf-card-title"><i class="far fa-clock"></i> Zeitraum</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <span class="umf-label">Start</span>
                    <div class="umf-segment">
                        <input type="radio" id="start-sofort" :value="true" :checked="d.start_sofort" @change="d.start_sofort = true" :disabled="gesperrt">
                        <label for="start-sofort">Sofort</label>
                        <input type="radio" id="start-geplant" :value="false" :checked="!d.start_sofort" @change="d.start_sofort = false" :disabled="gesperrt">
                        <label for="start-geplant">Geplant</label>
                    </div>
                    <input type="datetime-local" class="umf-input" x-show="!d.start_sofort" x-model="d.start_at" :disabled="gesperrt" aria-label="Startzeitpunkt">
                </div>
                <div class="space-y-2">
                    <span class="umf-label">Ende</span>
                    <div class="umf-segment">
                        <input type="radio" id="ende-mit" :value="true" :checked="d.mit_ende" @change="d.mit_ende = true">
                        <label for="ende-mit">Zum Zeitpunkt</label>
                        <input type="radio" id="ende-ohne" :value="false" :checked="!d.mit_ende" @change="d.mit_ende = false">
                        <label for="ende-ohne">Ohne festes Ende</label>
                    </div>
                    <input type="datetime-local" class="umf-input" x-show="d.mit_ende" x-model="d.ende_at" aria-label="Endzeitpunkt">
                    <p class="umf-hint" x-show="!d.mit_ende">Die Umfrage läuft, bis Sie sie beenden.</p>
                    <p class="umf-hint" x-show="d.mit_ende">Wer bis einen Tag vorher nicht teilgenommen hat, wird automatisch erinnert.</p>
                </div>
            </div>
        </section>

        {{-- Fragen --}}
        <section class="space-y-3" data-tour="umfe-fragen">
            <h2 class="umf-section-title">Fragen</h2>

            <ol x-ref="fragenListe" class="space-y-3">
                <template x-for="(frage, index) in d.fragen" :key="frage._k">
                    <li class="umf-editor-frage" :data-frage-k="frage._k">
                        {{-- Kopf --}}
                        <div class="flex items-center gap-2 px-3 sm:px-4 py-3">
                            <span class="umf-griff px-1" x-show="!gesperrt" title="Ziehen zum Sortieren" aria-hidden="true"><i class="fas fa-grip-vertical"></i></span>
                            <span class="umf-frage-nr" x-text="index + 1"></span>
                            <button type="button" class="flex-1 min-w-0 text-left" @click="frage.offen = !frage.offen" :aria-expanded="frage.offen">
                                <span class="block truncate font-semibold text-gray-900" x-text="frage.text || 'Neue Frage'"></span>
                                <span class="block text-xs text-gray-500">
                                    <i :class="typIcon(frage.typ)"></i> <span x-text="typLabel(frage.typ)"></span>
                                    <span x-show="frage.pflicht"> · Pflicht</span>
                                </span>
                            </button>
                            <div class="flex items-center">
                                <button type="button" class="umf-btn-icon !w-9 !h-9" x-show="!gesperrt" @click="verschieben(index, -1)" :disabled="index === 0" title="Nach oben" aria-label="Nach oben"><i class="fas fa-arrow-up"></i></button>
                                <button type="button" class="umf-btn-icon !w-9 !h-9" x-show="!gesperrt" @click="verschieben(index, 1)" :disabled="index === d.fragen.length - 1" title="Nach unten" aria-label="Nach unten"><i class="fas fa-arrow-down"></i></button>
                                <button type="button" class="umf-btn-icon !w-9 !h-9" x-show="!gesperrt" @click="frageKopieren(index)" title="Kopieren" aria-label="Frage kopieren"><i class="far fa-copy"></i></button>
                                <button type="button" class="umf-btn-icon is-danger !w-9 !h-9" x-show="!gesperrt" @click="frageEntfernen(index)" title="Entfernen" aria-label="Frage entfernen"><i class="far fa-trash-alt"></i></button>
                                <button type="button" class="umf-btn-icon !w-9 !h-9" @click="frage.offen = !frage.offen" :aria-label="frage.offen ? 'Zuklappen' : 'Aufklappen'"><i class="fas fa-chevron-down transition-transform" :class="frage.offen && 'rotate-180'"></i></button>
                            </div>
                        </div>

                        {{-- Inhalt --}}
                        <div x-show="frage.offen" class="border-t border-gray-100 px-3 sm:px-4 py-4 space-y-4">
                            <div class="grid gap-3 sm:grid-cols-3">
                                <div class="sm:col-span-2">
                                    <label class="umf-label" :for="'ft-' + frage._k">Frage <span class="umf-required">*</span></label>
                                    <textarea :id="'ft-' + frage._k" data-fragetext class="umf-textarea !min-h-0" rows="2" x-model="frage.text" maxlength="1000"></textarea>
                                </div>
                                <div>
                                    <label class="umf-label" :for="'typ-' + frage._k">Art</label>
                                    <select :id="'typ-' + frage._k" class="umf-select" :value="frage.typ" @change="typAendern(frage, $event.target.value)" :disabled="gesperrt">
                                        <template x-for="(label, wert) in typen" :key="wert">
                                            <option :value="wert" x-text="label" :selected="wert === frage.typ"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="umf-label" :for="'fh-' + frage._k">Hinweis <span class="text-gray-400 font-normal">(optional)</span></label>
                                <input :id="'fh-' + frage._k" type="text" class="umf-input" x-model="frage.hinweis" maxlength="500" placeholder="Zusätzliche Erklärung unter der Frage">
                            </div>

                            {{-- Antwortmöglichkeiten --}}
                            <div x-show="hatOptionen(frage)" class="space-y-2">
                                <span class="umf-label">Antwortmöglichkeiten</span>
                                <template x-for="(option, oi) in frage.optionen" :key="option._k">
                                    <div class="flex items-center gap-2">
                                        <i class="text-gray-300" :class="frage.typ === 'mehrfach' ? 'far fa-square' : 'far fa-circle'"></i>
                                        <input type="text" class="umf-input" :id="'opt-' + option._k" x-model="option.text" maxlength="500" :readonly="gesperrt"
                                               :placeholder="'Antwort ' + (oi + 1)" :aria-label="'Antwortmöglichkeit ' + (oi + 1)"
                                               @keydown.enter.prevent="!gesperrt && optionHinzufuegen(frage, oi)">
                                        <button type="button" class="umf-btn-icon is-danger shrink-0" x-show="!gesperrt" @click="optionEntfernen(frage, oi)" :disabled="frage.optionen.length <= 2" title="Entfernen" aria-label="Antwortmöglichkeit entfernen"><i class="fas fa-times"></i></button>
                                    </div>
                                </template>
                                <button type="button" class="umf-btn umf-btn-ghost umf-btn-sm" x-show="!gesperrt" @click="optionHinzufuegen(frage)"><i class="fas fa-plus"></i> Antwort hinzufügen</button>
                            </div>
                            <p x-show="frage.typ === 'janein'" class="text-sm text-gray-600"><i class="fas fa-info-circle text-gray-400"></i> Feste Antworten: Ja · Nein · Enthaltung</p>
                            <div x-show.important="frage.typ === 'skala'" class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="umf-label" :for="'smin-' + frage._k">Beschriftung 1</label>
                                    <input :id="'smin-' + frage._k" type="text" class="umf-input" x-model="frage.skala_min" :readonly="gesperrt" maxlength="60" placeholder="z. B. trifft nicht zu">
                                </div>
                                <div>
                                    <label class="umf-label" :for="'smax-' + frage._k">Beschriftung 5</label>
                                    <input :id="'smax-' + frage._k" type="text" class="umf-input" x-model="frage.skala_max" :readonly="gesperrt" maxlength="60" placeholder="z. B. trifft voll zu">
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-x-6 gap-y-2 pt-1 text-sm text-gray-700">
                                <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="frage.pflicht" :disabled="gesperrt"> Pflichtfrage</label>
                                <label class="inline-flex items-center gap-2 cursor-pointer" x-show.important="hatOptionen(frage)"><input type="checkbox" x-model="frage.sonstiges" :disabled="gesperrt"> „Sonstiges“ mit eigenem Text erlauben</label>
                            </div>
                        </div>
                    </li>
                </template>
            </ol>

            <div x-show="!gesperrt" class="umf-card p-4" data-tour="umfe-neu">
                <p class="text-sm font-semibold text-gray-700 mb-3">Frage hinzufügen</p>
                <div class="umf-typ-wahl">
                    @foreach(UmfrageFrage::TYPEN as $wert => $label)
                        <button type="button" class="umf-typ-btn" @click="frageHinzufuegen('{{ $wert }}')">
                            <i class="{{ ['einfach' => 'far fa-dot-circle', 'mehrfach' => 'far fa-check-square', 'text' => 'fas fa-align-left', 'skala' => 'fas fa-sliders-h', 'janein' => 'fas fa-thumbs-up'][$wert] }}"></i>
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
        </section>

        <div class="umf-leiste">
            <span class="mr-auto text-xs text-gray-500 hidden sm:inline" x-show.important="!gesperrt">
                <span x-text="d.fragen.length"></span> <span x-text="d.fragen.length === 1 ? 'Frage' : 'Fragen'"></span> ·
                <span x-text="d.anonym ? 'anonym' : 'namentlich'"></span>
            </span>
            <a href="{{ $zurueck }}" class="umf-btn umf-btn-secondary" @click="geaendert = false">Abbrechen</a>
            <button type="submit" class="umf-btn umf-btn-primary" :disabled="speichert">
                <i class="fas" :class="speichert ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                {{ $umfrage ? 'Speichern' : '' }}<span x-show="{{ $umfrage ? 'false' : 'true' }}" x-text="d.start_sofort ? 'Umfrage starten' : 'Umfrage planen'"></span>
            </button>
        </div>
    </form>
</div>

<x-tour id="umfragen-editor" :steps="[
    ['target' => 'umfe-eckdaten', 'title' => 'Titel & Beschreibung', 'text' => 'Ein klarer Titel und ein Satz, was mit dem Ergebnis passiert, erhöhen die Beteiligung.'],
    ['target' => 'umfe-modus', 'title' => 'Anonym oder namentlich', 'text' => 'Anonym: Antworten ohne Namen, auch für Sie nicht zuordenbar. Namentlich: Sie legen fest, ob alle oder nur Sie die Namen sehen. Nach der ersten Antwort ist der Modus fest.'],
    ['target' => 'umfe-zeitraum', 'title' => 'Zeitraum', 'text' => 'Sofort oder geplant starten. Beim Start werden alle Teilnahmeberechtigten benachrichtigt, einen Tag vor dem Ende werden Fehlende erinnert.'],
    ['target' => 'umfe-fragen', 'title' => 'Fragen', 'text' => 'Auswahl, Mehrfachauswahl, Freitext, Skala oder Ja/Nein. Ziehen am Griff sortiert, Pflichtfragen werden markiert.'],
]" />
@endsection
