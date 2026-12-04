@extends('layouts.app')

@push('css')
    @vite(['resources/css/arbeitsblaetter.css', 'resources/js/arbeitsblaetter.js'])
@endpush

@section('content')
<div class="ab-wrapper ab-schmal" x-data="abEinstellungen(@js([
        'ordner' => old('ab_ordner_vorlage', $werte['ab_ordner_vorlage']),
        'datei' => old('ab_datei_vorlage', $werte['ab_datei_vorlage']),
        'status' => $status,
        'vorschauUrl' => route('arbeitsblaetter.einstellungen.vorschau'),
        'pruefenUrl' => route('arbeitsblaetter.einstellungen.pruefen'),
    ]))" x-cloak>
    <a href="{{ route('arbeitsblaetter.index') }}" class="ab-back mb-3"><i class="fas fa-arrow-left"></i> Bibliothek</a>
    <h1 class="ab-page-title">Einstellungen: Angepasste Arbeitsblätter</h1>
    <p class="ab-page-sub mb-5">Ablage in der Nextcloud, Automatik im Wochenplan, Word-Ausgabe und KI-Kontingent. KI-Anbieter und Zugangsdaten stehen in der .env (<code>AB_KI_TREIBER</code> = anthropic, gemini, openrouter_auto oder openrouter_free; <code>AB_KI_*</code>, <code>AB_GEMINI_*</code>, <code>AB_OPENROUTER_*</code>, <code>AB_NEXTCLOUD_*</code>).</p>

    @if(session('Meldung'))
        <div class="ab-alert ab-alert-gruen mb-4"><i class="fas fa-check-circle mt-0.5"></i><div>{{ session('Meldung') }}</div></div>
    @endif
    @if($errors->any())
        <div class="ab-alert ab-alert-red mb-4" role="alert"><i class="fas fa-exclamation-circle mt-0.5"></i><div>{{ $errors->first() }}</div></div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <form method="post" action="{{ route('arbeitsblaetter.einstellungen.update') }}" class="ab-card lg:col-span-2">
            @csrf @method('PUT')
            <div class="ab-card-body grid gap-5">
                <section>
                    <h2 class="ab-card-title mb-3"><i class="fas fa-folder-open"></i> Nextcloud-Ablage</h2>
                    <div class="grid gap-3">
                        <div>
                            <label class="ab-label" for="ab-ordner">Ordner einer Fassung</label>
                            <input id="ab-ordner" name="ab_ordner_vorlage" type="text" class="ab-input" x-model="ordner" @input="vorschau()" maxlength="255" required>
                            <p class="ab-error" x-show="fehler.ab_ordner_vorlage" x-text="fehler.ab_ordner_vorlage"></p>
                        </div>
                        <div>
                            <label class="ab-label" for="ab-datei">Dateiname (ohne Endung)</label>
                            <input id="ab-datei" name="ab_datei_vorlage" type="text" class="ab-input" x-model="datei" @input="vorschau()" maxlength="255" required>
                            <p class="ab-error" x-show="fehler.ab_datei_vorlage" x-text="fehler.ab_datei_vorlage"></p>
                        </div>
                        <p class="ab-hint mt-0">Platzhalter: @foreach($platzhalter as $p)<code>{{ '{'.$p.'}' }}</code> @endforeach</p>
                        <div class="ab-alert ab-alert-blue" x-show.important="beispiel"><i class="fas fa-eye mt-0.5"></i><div>Beispiel: <code x-text="beispiel"></code></div></div>
                    </div>
                </section>

                <section>
                    <h2 class="ab-card-title mb-3"><i class="fas fa-toggle-on"></i> Abläufe</h2>
                    <div class="grid gap-2">
                        <input type="hidden" name="ab_wochenplan_automatisch" value="0">
                        <label class="ab-check"><input type="checkbox" name="ab_wochenplan_automatisch" value="1" @checked(old('ab_wochenplan_automatisch', $werte['ab_wochenplan_automatisch']))>
                            <span><strong>Wochenplan: automatisch anpassen</strong><br><span class="text-slate-500">Neue Arbeitsblätter an Klassenplänen werden erkannt, wenn die Klasse Kinder mit Sehprofil hat. Nach der Freigabe ersetzt die angepasste Fassung das Original im Kinderplan.</span></span></label>
                        <input type="hidden" name="ab_docx_ausgabe" value="0">
                        <label class="ab-check"><input type="checkbox" name="ab_docx_ausgabe" value="1" @checked(old('ab_docx_ausgabe', $werte['ab_docx_ausgabe']))>
                            <span><strong>Zusätzlich Word-Datei (DOCX)</strong><br><span class="text-slate-500">Neben dem PDF auch eine bearbeitbare Word-Datei erzeugen.</span></span></label>
                        <input type="hidden" name="ab_ki_gutachten" value="0">
                        <label class="ab-check"><input type="checkbox" name="ab_ki_gutachten" value="1" @checked(old('ab_ki_gutachten', $werte['ab_ki_gutachten']))>
                            <span><strong>KI-Gutachter prüft jede Erkennung</strong><br><span class="text-slate-500">Nach der Erkennung vergleicht ein zweites, stärkeres Modell ({{ config('arbeitsblaetter.ki.gutachten_modell') ?: config('arbeitsblaetter.ki.nachfrage_modell') }}) das Ergebnis mit dem Original, berichtigt fehlende oder falsch abgeschriebene Teile und meldet seine Befunde im Editor. Kostet zusätzlich etwa 5–15 Cent je Blatt (zählt zum KI-Limit) und dauert ein bis zwei Minuten länger.</span></span></label>
                    </div>
                </section>

                <section>
                    <h2 class="ab-card-title mb-3"><i class="fas fa-font"></i> Schriften Arial und Verdana</h2>
                    <p class="text-sm text-slate-600 mb-2">Arial und Verdana gehören Microsoft und werden nicht mitgeliefert. Ohne sie werden die gleich breite Liberation Sans (statt Arial) bzw. die ähnliche DejaVu Sans (statt Verdana) verwendet.</p>
                    <input type="hidden" name="ab_ms_schriften_laden" value="0">
                    <label class="ab-check"><input type="checkbox" name="ab_ms_schriften_laden" value="1" @checked(old('ab_ms_schriften_laden', $werte['ab_ms_schriften_laden']))>
                        <span><strong>Arial und Verdana von Microsoft laden</strong><br><span class="text-slate-500">Ich akzeptiere die <a href="{{ \App\Services\Arbeitsblaetter\AbSchriftenService::LIZENZ_URL }}" target="_blank" rel="noopener" class="underline">Lizenzbedingungen der Microsoft „Core Fonts for the Web“</a>. Der Online-Updater lädt die Originalpakete dann selbst; sonst über „Jetzt laden“.</span></span></label>
                    <p class="ab-hint">Alternativ die Dateien <code>arial.ttf</code>, <code>arialbd.ttf</code>, <code>verdana.ttf</code>, <code>verdanab.ttf</code> nach <code>{{ $schriftenOrdner }}</code> kopieren oder <code>php artisan arbeitsblaetter:schriften</code> ausführen.</p>
                </section>

                <section>
                    <h2 class="ab-card-title mb-3"><i class="fas fa-robot"></i> KI-Kontingent pro Monat</h2>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label class="ab-label" for="ab-seiten">Seiten (0 = ohne)</label>
                            <input id="ab-seiten" name="ab_ki_limit_seiten" type="number" min="0" class="ab-input" value="{{ old('ab_ki_limit_seiten', $werte['ab_ki_limit_seiten']) }}">
                        </div>
                        <div>
                            <label class="ab-label" for="ab-euro">Euro (0 = ohne)</label>
                            <input id="ab-euro" name="ab_ki_limit_euro" type="text" inputmode="decimal" class="ab-input" value="{{ old('ab_ki_limit_euro', str_replace('.', ',', $werte['ab_ki_limit_euro'])) }}">
                        </div>
                        <div>
                            <label class="ab-label" for="ab-warnung">Warnung ab (%)</label>
                            <input id="ab-warnung" name="ab_ki_warnung_prozent" type="number" min="1" max="100" class="ab-input" value="{{ old('ab_ki_warnung_prozent', $werte['ab_ki_warnung_prozent']) }}">
                        </div>
                    </div>
                    <p class="ab-hint">Ist das Kontingent aufgebraucht, werden Blätter manuell erfasst (Original neben leerem Editor).</p>
                </section>

                <div class="flex justify-end"><button type="submit" class="ab-btn ab-btn-primary"><i class="fas fa-save"></i> Speichern</button></div>
            </div>
        </form>

        <div class="flex flex-col gap-4">
            <div class="ab-card">
                <div class="ab-card-body">
                    <h2 class="ab-card-title mb-3"><i class="fas fa-chart-bar"></i> Verbrauch {{ now()->translatedFormat('F Y') }}</h2>
                    <div class="ab-balken mb-2"><span class="{{ $prozent >= 100 ? 'is-voll' : ($prozent >= (int) $werte['ab_ki_warnung_prozent'] ? 'is-warnung' : '') }}" style="width: {{ min(100, $prozent) }}%"></span></div>
                    <dl class="grid grid-cols-2 gap-1 text-sm">
                        <dt class="text-slate-500">Seiten</dt><dd class="text-right">{{ $verbrauch['seiten'] }}{{ $limits['seiten'] ? ' / '.$limits['seiten'] : '' }}</dd>
                        <dt class="text-slate-500">Kosten</dt><dd class="text-right">{{ number_format($verbrauch['kosten_cent'] / 100, 2, ',', '.') }} €{{ $limits['cent'] ? ' / '.number_format($limits['cent'] / 100, 2, ',', '.').' €' : '' }}</dd>
                        <dt class="text-slate-500">Erkennungen</dt><dd class="text-right">{{ $verbrauch['aufrufe'] }}</dd>
                    </dl>
                    <p class="ab-hint">Kosten sind eine Schätzung aus den gemeldeten Token.</p>
                </div>
            </div>
            <div class="ab-card">
                <div class="ab-card-body">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <h2 class="ab-card-title"><i class="fas fa-plug"></i> Status</h2>
                        <button type="button" class="ab-btn ab-btn-secondary ab-btn-sm" @click="pruefen()" :disabled="prueft"><i class="fas" :class="prueft ? 'fa-spinner fa-spin' : 'fa-sync'"></i> Verbindungen prüfen</button>
                    </div>
                    <template x-for="(eintrag, schluessel) in status" :key="schluessel">
                        <div class="ab-status-zeile">
                            <i class="fas mt-0.5" :class="eintrag.ok === true ? 'fa-check-circle text-emerald-600' : (eintrag.ok === false ? 'fa-times-circle text-red-600' : 'fa-info-circle text-slate-400')"></i>
                            <div><div class="font-semibold" x-text="eintrag.titel"></div><div class="text-xs text-slate-600" x-text="eintrag.text"></div></div>
                        </div>
                    </template>
                    <p class="ab-hint mt-2">Auf dem Server: <code>php artisan arbeitsblaetter:pruefen --verbindung</code></p>
                </div>
            </div>
            <div class="ab-card">
                <div class="ab-card-body">
                    <h2 class="ab-card-title mb-2"><i class="fas fa-font"></i> Schriften</h2>
                    @foreach($schriften as $name => $original)
                        <div class="ab-status-zeile">
                            <i class="fas mt-0.5 {{ $original ? 'fa-check-circle text-emerald-600' : 'fa-info-circle text-slate-400' }}"></i>
                            <div><div class="font-semibold">{{ $name }}</div><div class="text-xs text-slate-600">{{ $original ? 'Original vorhanden' : 'Ersatzschrift aktiv' }}</div></div>
                        </div>
                    @endforeach
                    @if(in_array(false, $schriften, true))
                        <form method="post" action="{{ route('arbeitsblaetter.einstellungen.schriften') }}" class="mt-3">
                            @csrf
                            <button type="submit" class="ab-btn ab-btn-secondary ab-btn-sm" @disabled(! $werte['ab_ms_schriften_laden']) title="{{ $werte['ab_ms_schriften_laden'] ? '' : 'Zuerst die Lizenzbedingungen akzeptieren und speichern' }}"><i class="fas fa-download"></i> Jetzt laden</button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="ab-card">
                <div class="ab-card-body">
                    <h2 class="ab-card-title mb-2"><i class="fas fa-bug"></i> Letzte KI-Aufrufe</h2>
                    @forelse($protokoll as $eintrag)
                        <div class="ab-status-zeile">
                            <i class="fas mt-0.5 {{ $eintrag->http_status === 200 ? 'fa-check-circle text-emerald-600' : 'fa-times-circle text-red-600' }}"></i>
                            <div class="min-w-0">
                                <div class="font-semibold">{{ $eintrag->created_at?->format('d.m. H:i') }} · {{ $eintrag->modell }} · {{ $eintrag->http_status ? 'HTTP '.$eintrag->http_status : 'keine Antwort' }} · {{ number_format($eintrag->dauer_ms / 1000, 1, ',', '.') }} s</div>
                                @if($eintrag->fehler)<div class="text-xs text-red-700">{{ \Illuminate\Support\Str::limit($eintrag->fehler, 160) }}</div>@endif
                                @if($eintrag->blatt)<a href="{{ route('arbeitsblaetter.edit', $eintrag->blatt_id) }}" class="text-xs underline">{{ $eintrag->blatt->titel }}</a>@endif
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Noch keine Aufrufe.</p>
                    @endforelse
                    <p class="ab-hint mt-2">Details (Anfrage und Antwort) im Editor des Blatts unter „KI-Protokoll“.</p>
                </div>
            </div>
            <div class="ab-card">
                <div class="ab-card-body text-sm">
                    <h2 class="ab-card-title mb-2"><i class="fas fa-user-check"></i> KI-Gutachter (30 Tage)</h2>
                    @if($gutachten['anzahl'])
                        <p>{{ $gutachten['anzahl'] }} Blätter begutachtet, {{ $gutachten['korrigiert'] }} korrigiert{{ $gutachten['fehler'] ? ', '.$gutachten['fehler'].' ohne Ergebnis' : '' }} · {{ number_format($gutachten['kosten_euro'], 2, ',', '.') }} €</p>
                        @if($gutachten['kategorien'])
                            <ul class="mt-2 grid gap-1">
                                @foreach($gutachten['kategorien'] as $k)
                                    <li class="flex justify-between gap-2"><span>{{ $k['label'] }}</span><span class="font-semibold whitespace-nowrap">{{ $k['anzahl'] }}{{ $k['kritisch'] ? ' ('.$k['kritisch'].' kritisch)' : '' }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <p class="text-slate-500">Noch keine Begutachtungen.</p>
                    @endif
                    <form method="GET" action="{{ route('arbeitsblaetter.einstellungen.gutachten-export') }}" class="mt-3 grid gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <label for="ab-gutachten-tage" class="text-sm">Zeitraum</label>
                            <select id="ab-gutachten-tage" name="tage" class="ab-select ab-input-sm w-auto">
                                <option value="30">30 Tage</option>
                                <option value="90">90 Tage</option>
                                <option value="365">1 Jahr</option>
                            </select>
                            <button type="submit" class="ab-btn ab-btn-secondary ab-btn-sm"><i class="fas fa-download"></i> Export (JSONL)</button>
                        </div>
                        <label class="ab-check"><input type="checkbox" name="ohne_struktur" value="1"> <span>ohne Bausteine vorher/nachher (kleinere Datei)</span></label>
                    </form>
                    <p class="ab-hint mt-2">Eine Begutachtung je Zeile: Befunde mit Kategorie, Modelle, Prompt-Versionen und die Bausteine vor und nach der Korrektur – für die Weiterentwicklung der Erkennung. Keine Personendaten. Auf dem Server zusätzlich mit Übersicht: <code>php artisan arbeitsblaetter:gutachten-auswerten</code></p>
                </div>
            </div>
            <div class="ab-card">
                <div class="ab-card-body text-sm">
                    <h2 class="ab-card-title mb-2"><i class="fas fa-layer-group"></i> Bibliothek</h2>
                    <p>{{ $statistik['blaetter'] }} Blätter, davon {{ $statistik['zur_pruefung'] }} zur Prüfung und {{ $statistik['fehler'] }} mit Fehler.</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
