@extends('arbeitsblaetter.geraet.layout')

@section('content')
{{-- iPad der Schulbegleitung: Blatt fotografieren → angepasste Fassung für das gekoppelte Kind --}}
<div class="ab-wrapper" style="max-width: 56rem; margin-inline: auto" x-data="abErfassung({
        url: @js(route('ab-geraet.store')),
        maxSeiten: {{ $maxSeiten }},
        ki: true,
    })" x-cloak>
    <h1 class="ab-page-title mb-1">Neues Blatt</h1>
    <p class="ab-page-sub mb-4">Blatt flach hinlegen, fotografieren und die Ecken an das Blatt ziehen. Danach wird es für {{ $kind->vorname }} vergrößert gesetzt und kann gedruckt werden.</p>

    @if($sperrgrund)
        <div class="ab-alert ab-alert-amber mb-4"><i class="fas fa-exclamation-triangle mt-0.5"></i><div>{{ $sperrgrund }}</div></div>
    @else
        <input type="file" x-ref="kamera" accept="image/*" capture="environment" multiple class="hidden" @change="bilderGewaehlt($event)">
        <input type="file" x-ref="datei" accept=".{{ str_replace(',', ',.', $endungen) }}" class="hidden" @change="dateiGewaehlt($event)">

        <template x-if="!aktuell && !seiten.length && !datei">
            <button type="button" class="ab-quelle w-full mb-3" @click="art = 'kamera'; $refs.kamera.click()">
                <i class="fas fa-camera"></i><span class="font-semibold">Blatt fotografieren</span>
                <span class="text-xs text-slate-500">Mehrere Seiten nacheinander aufnehmen</span>
            </button>
        </template>

        {{-- Ecken ziehen --}}
        <template x-if="aktuell">
            <div class="ab-card mb-4">
                <div class="ab-card-body">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h2 class="ab-card-title"><i class="fas fa-crop-alt"></i> Seite <span x-text="seiten.length + 1"></span>: Ecken an das Blatt ziehen</h2>
                        <div class="flex gap-2">
                            <button type="button" class="ab-btn ab-btn-ghost ab-btn-sm" @click="drehen()"><i class="fas fa-redo"></i> Drehen</button>
                            <button type="button" class="ab-btn ab-btn-ghost ab-btn-sm" @click="eckenZuruecksetzen()"><i class="fas fa-expand"></i> Ganzes Bild</button>
                        </div>
                    </div>
                    <div class="ab-ecken">
                        <canvas x-ref="leinwand"></canvas>
                        <template x-for="(p, i) in ecken" :key="i">
                            <span class="ab-griff" :style="`left:${p.x * 100}%;top:${p.y * 100}%`" @pointerdown.prevent="griffStart($event, i)" role="slider" :aria-label="`Ecke ${i + 1}`" tabindex="0"></span>
                        </template>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 mt-3">
                        <button type="button" class="ab-btn ab-btn-secondary" @click="verwerfen()">Verwerfen</button>
                        <button type="button" class="ab-btn ab-btn-primary" @click="uebernehmen()" :disabled="beschaeftigt"><i class="fas fa-check"></i> Seite übernehmen</button>
                    </div>
                </div>
            </div>
        </template>

        {{-- aufgenommene Seiten --}}
        <template x-if="!aktuell && seiten.length">
            <div class="ab-card mb-4">
                <div class="ab-card-body flex flex-wrap items-center gap-3">
                    <template x-for="(s, i) in seiten" :key="i">
                        <div class="ab-seite-mini">
                            <img :src="s.vorschau" :alt="`Seite ${i + 1}`">
                            <button type="button" class="ab-icon-btn absolute top-1 right-1 bg-white/90" @click="seiteEntfernen(i)" title="Seite entfernen"><i class="fas fa-times"></i></button>
                        </div>
                    </template>
                    <button type="button" class="ab-btn ab-btn-secondary" @click="$refs.kamera.click()" x-show="seiten.length < maxSeiten"><i class="fas fa-camera"></i> Weitere Seite</button>
                </div>
            </div>
        </template>

        <template x-if="art === 'upload' && datei">
            <div class="ab-alert ab-alert-blue mb-4"><i class="fas fa-file mt-0.5"></i><div><strong x-text="datei.name"></strong>
                <button type="button" class="underline ml-2" @click="datei = null; art = 'kamera'">entfernen</button></div></div>
        </template>

        <template x-if="fehler">
            <div class="ab-alert ab-alert-red mb-4" role="alert"><i class="fas fa-exclamation-circle mt-0.5"></i><div x-text="fehler"></div></div>
        </template>

        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
            <button type="button" class="text-sm underline text-slate-600" @click="art = 'upload'; $refs.datei.click()" x-show="!aktuell && !seiten.length">oder Datei (PDF) wählen</button>
            <span x-show="aktuell || seiten.length"></span>
            <button type="button" class="ab-btn ab-btn-primary" @click="absenden()" :disabled="!bereit() || beschaeftigt" x-show="seiten.length || datei">
                <i class="fas" :class="beschaeftigt ? 'fa-spinner fa-spin' : 'fa-magic'"></i> Blatt anpassen
            </button>
        </div>
    @endif

    <h2 class="ab-card-title mb-2"><i class="fas fa-history"></i> Zuletzt angepasst</h2>
    <div class="ab-card">
        @if($fassungen->isEmpty())
            <div class="ab-card-body text-sm text-slate-500">Noch keine angepassten Blätter für {{ $kind->vorname }}.</div>
        @else
            <ul class="ab-fassungen">
                @foreach($fassungen as $f)
                    <li>
                        <span><span class="font-semibold">{{ $f['titel'] }}</span> <span class="text-xs text-slate-500">{{ $f['datum'] }}</span></span>
                        <a href="{{ $f['url'] }}" target="_blank" rel="noopener" class="ab-btn ab-btn-secondary ab-btn-sm"><i class="fas fa-print"></i> Öffnen &amp; drucken</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
@endsection
