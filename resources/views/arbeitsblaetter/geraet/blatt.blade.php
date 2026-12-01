@extends('arbeitsblaetter.geraet.layout')

@section('content')
{{-- iPad: Erkennung abwarten → Abbildungen prüfen (immer) → Fassung des Kindes öffnen und drucken --}}
<div class="ab-wrapper" style="max-width: 56rem; margin-inline: auto" x-data="abSchnellStatus(@js([
        'blatt' => $daten,
        'fertig' => $fertig,
        'fertigUrl' => route('ab-geraet.fertig', $blatt->id),
        'pruefungImmer' => true,
    ]))" x-cloak>
    <h1 class="ab-page-title mb-4" x-text="blatt.titel"></h1>

    <ol class="ab-schritte mb-5" x-show.important="schritt !== 'fertig' && schritt !== 'fehler'">
        <template x-for="(s, i) in schritte" :key="s.key">
            <li :class="{ 'is-fertig': i < schrittIndex(), 'is-aktiv': i === schrittIndex() }">
                <i class="fas" :class="i < schrittIndex() ? 'fa-check-circle' : (i === schrittIndex() ? 'fa-spinner fa-spin' : 'fa-circle')"></i>
                <span x-text="s.text"></span>
            </li>
        </template>
    </ol>
    <p class="text-sm text-slate-500 mb-4" x-show="schritt === 'erkennung'">Das dauert meist unter einer Minute – bitte die Seite geöffnet lassen.</p>
    <div class="ab-alert ab-alert-amber mb-4" x-show.important="schritt === 'erkennung' && blatt.fehler"><i class="fas fa-exclamation-triangle mt-0.5"></i><div x-text="blatt.fehler"></div></div>

    {{-- Bildprüfung --}}
    <template x-if="schritt === 'pruefen'">
        <div class="ab-card mb-4">
            <div class="ab-card-body">
                <p class="mb-1 font-semibold">Passen die Bilder?</p>
                <p class="mb-4 text-sm text-slate-600">Rechts ist der Ausschnitt rot auf dem Foto markiert. Fehlt am Rand etwas: „Größer schneiden“. Gehört ein Bild nicht aufs Blatt: „Weglassen“.</p>
                <div class="ab-pruef-raster">
                    <template x-for="e in pruefliste" :key="e.id">
                        <div class="ab-pruef-bild" :class="e.weg && 'is-weg'">
                            <div class="ab-pruef-kopf"><strong x-text="'Bild ' + e.nr"></strong><span x-text="e.beschreibung"></span></div>
                            <p class="ab-pruef-warnung" x-show="e.zaehlen"><i class="fas fa-exclamation-triangle"></i> Zählbild: Sind wirklich alle Dinge im Ausschnitt? Sonst „Größer schneiden“.</p>
                            <p class="ab-pruef-warnung" x-show="e.kopf"><i class="fas fa-exclamation-triangle"></i> Der Ausschnitt reicht bis an den Seitenkopf – steckt Text mit im Bild? Dann „Weglassen“ oder der Lehrkraft Bescheid geben.</p>
                            <div class="ab-pruef-paar">
                                <img :src="e.url" :alt="'Ausschnitt Bild ' + e.nr">
                                <img :src="e.seite" alt="Lage auf dem Foto" x-show="e.seite">
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="ab-btn ab-btn-ghost ab-btn-sm" @click="groesser(e)" :disabled="e.laedt || e.weg"><i class="fas" :class="e.laedt ? 'fa-spinner fa-spin' : 'fa-expand'"></i> Größer schneiden</button>
                                <button type="button" class="ab-btn ab-btn-ghost ab-btn-sm" @click="e.weg = !e.weg"><i class="fas" :class="e.weg ? 'fa-undo' : 'fa-trash-alt'"></i> <span x-text="e.weg ? 'Doch behalten' : 'Weglassen'"></span></button>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="flex justify-end mt-4">
                    <button type="button" class="ab-btn ab-btn-primary" @click="pruefungFertig()" :disabled="pruefSpeichert"><i class="fas" :class="pruefSpeichert ? 'fa-spinner fa-spin' : 'fa-check'"></i> Bilder passen – Blatt setzen</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Fehler --}}
    <template x-if="schritt === 'fehler'">
        <div>
            <div class="ab-alert ab-alert-red mb-4" role="alert"><i class="fas fa-exclamation-circle mt-0.5"></i>
                <div><span x-text="fehler"></span> Bitte noch einmal fotografieren oder eine Lehrkraft ansprechen.</div></div>
            <a href="{{ route('ab-geraet.start') }}" class="ab-btn ab-btn-primary"><i class="fas fa-camera"></i> Neu fotografieren</a>
        </div>
    </template>

    {{-- Fertig: PDF öffnen → Teilen → Drucken (AirPrint) --}}
    <template x-if="schritt === 'fertig' && ergebnis">
        <div>
            <div class="ab-alert ab-alert-gruen mb-4"><i class="fas fa-check-circle mt-0.5"></i>
                <div>Fertig! Das angepasste Blatt für {{ $kind->vorname }} steht bereit.</div></div>
            <div class="ab-alert ab-alert-amber mb-4" x-show.important="ergebnis.hinweise.length"><i class="fas fa-search mt-0.5"></i>
                <div>Bitte kurz ansehen, ob alles da ist. Falls etwas fehlt oder falsch aussieht, der Lehrkraft Bescheid geben.</div></div>
            <template x-for="f in ergebnis.fassungen" :key="f.id">
                <a :href="f.ansehen" target="_blank" rel="noopener" class="ab-quelle w-full mb-3">
                    <i class="fas fa-print"></i><span class="font-semibold">Öffnen &amp; drucken</span>
                    <span class="text-xs text-slate-500">Im PDF oben auf „Teilen“ <i class="fas fa-share-square"></i> tippen, dann „Drucken“</span>
                </a>
            </template>
            <div class="flex justify-end mt-2">
                <a href="{{ route('ab-geraet.start') }}" class="ab-btn ab-btn-secondary"><i class="fas fa-camera"></i> Nächstes Blatt</a>
            </div>
        </div>
    </template>

    {{-- unsichtbare Arbeitsfläche für die Originale (Ausschneiden der Abbildungen) --}}
    <div x-ref="original" class="hidden" aria-hidden="true"></div>
</div>
@endsection
