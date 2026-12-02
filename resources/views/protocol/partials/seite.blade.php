{{--
    Protokoll schreiben / bearbeiten (Gruppen-Themen).
    Erwartet: $theme, optional $protocol (= Bearbeiten).
--}}
@php
    $bearbeiten   = isset($protocol);
    $gruppe       = request()->segment(1);
    $themaUrl     = url($gruppe.'/themes/'.$theme->id);
    $action       = $bearbeiten ? url($gruppe.'/protocols/'.$protocol->id) : url($gruppe.'/protocols/'.$theme->id);
    $mitTimer     = $theme->date && $theme->date->isToday();
    $frueher      = $theme->protocols->when($bearbeiten, fn ($c) => $c->where('id', '!=', $protocol->id))->sortByDesc('created_at');
    $anhaenge     = $bearbeiten ? $protocol->getMedia()->sortBy('name') : collect();
    $kannSchliessen = auth()->user()->can('complete theme');
@endphp

<div class="theme-wrapper" x-cloak
     x-data="{ showTask: false, meldung: null, sending: false }"
     @aufgabe-gespeichert.window="meldung = $event.detail; if ($event.detail.ok) showTask = false">

    {{-- Kopfzeile --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <a href="{{ $themaUrl }}" class="thm-btn thm-btn-secondary thm-btn-sm"><i class="fas fa-arrow-left"></i> Zum Thema</a>
        <div class="flex flex-wrap items-center gap-2">
            @if($mitTimer)
                <span class="thm-timer-chip" id="timer" title="Restzeit für dieses Thema ({{ $theme->duration }} Minuten)">
                    <i class="far fa-clock"></i> <span id="duration">--:--</span>
                </span>
            @endif
            <button type="button" class="thm-btn thm-btn-primary thm-btn-sm" @click="showTask = true">
                <i class="fas fa-tasks"></i> Aufgabe vergeben
            </button>
        </div>
    </div>

    <div class="mb-5 min-w-0">
        <p class="thm-section-title mb-1">{{ $bearbeiten ? 'Protokoll bearbeiten' : 'Protokoll schreiben' }}</p>
        <h1 class="thm-page-title text-2xl font-bold text-gray-900 break-words">{{ $theme->theme }}</h1>
        <p class="text-sm text-gray-500 mt-1">
            {{ $theme->group?->name }}
            @if($theme->type) · <span class="thm-badge thm-badge-blue align-middle">{{ $theme->type->type }}</span>@endif
            · {{ $theme->duration }} min
            @if($bearbeiten) · Eintrag vom {{ $protocol->created_at->format('d.m.Y H:i') }} @endif
        </p>
    </div>

    {{-- Rückmeldung der Aufgaben-Erstellung (ohne Neuladen, damit der Protokolltext erhalten bleibt) --}}
    <template x-if="meldung">
        <div class="thm-alert flex items-start gap-3" :class="'thm-alert-' + (meldung.type || 'info')" role="status">
            <i class="fas mt-0.5" :class="meldung.ok ? 'fa-check-circle' : 'fa-exclamation-triangle'"></i>
            <span class="flex-1" x-text="meldung.Meldung"></span>
            <button type="button" class="thm-modal-close text-lg" @click="meldung = null" aria-label="Hinweis schließen">&times;</button>
        </div>
    </template>

    @if ($errors->any())
        <div class="thm-alert thm-alert-danger">
            <ul class="space-y-1">
                @foreach ($errors->all() as $error)
                    <li><i class="fas fa-exclamation-circle"></i> {{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        {{-- Formular --}}
        <form action="{{ $action }}" method="post" enctype="multipart/form-data" class="xl:col-span-2 min-w-0"
              @submit="if (sending) { $event.preventDefault(); return; } sending = true">
            @csrf
            @if($bearbeiten) @method('put') @endif

            <div class="thm-card thm-card-visible">
                <div class="p-4 sm:p-5 space-y-5">
                    <div>
                        <label for="protocolEditor" class="thm-label">Protokoll <span class="text-red-500">*</span></label>
                        <textarea name="protocol" id="protocolEditor" class="thm-textarea" rows="12">{{ old('protocol', $bearbeiten ? $protocol->protocol : '') }}</textarea>
                    </div>

                    <div>
                        <span class="thm-label">Dateien</span>
                        @if($anhaenge->isNotEmpty())
                            <ul class="mb-2 space-y-1">
                                @foreach($anhaenge as $media)
                                    <li class="flex items-center gap-2 text-sm min-w-0">
                                        <i class="fas fa-file-download text-gray-400"></i>
                                        <a href="{{ url('/image/'.$media->id) }}" target="_blank" class="text-blue-600 hover:underline truncate min-w-0">{{ $media->name }}</a>
                                        <span class="text-xs text-gray-400 shrink-0">{{ $media->created_at->format('d.m.Y') }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @include('protocol.partials.dateien', ['id' => 'protokoll_dateien', 'label' => $anhaenge->isNotEmpty() ? 'Weitere Dateien anhängen' : 'Dateien anhängen'])
                    </div>

                    @if($kannSchliessen)
                        <label class="flex items-start gap-3 rounded-xl border border-gray-200 px-4 py-3 cursor-pointer hover:bg-gray-50" style="display:flex; margin:0; font-weight:normal">
                            <input type="checkbox" name="completed" id="completed" value="1" class="mt-1 accent-blue-600" @checked(old('completed'))>
                            <span class="text-sm">
                                <span class="font-semibold text-gray-900">Thema damit abschließen</span>
                                <span class="block text-gray-500">Das Thema wird nach dem Speichern geschlossen und verschwindet aus der Themenliste.</span>
                            </span>
                        </label>
                    @endif
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 px-4 sm:px-5 py-4 border-t border-gray-100 bg-gray-50 rounded-b-2xl">
                    <p class="text-xs text-gray-500"><i class="fas fa-info-circle"></i> Der Text wird erst mit „Speichern“ übernommen.</p>
                    <div class="flex gap-2">
                        <a href="{{ $themaUrl }}" class="thm-btn thm-btn-secondary flex-1 sm:flex-none">Abbrechen</a>
                        <button type="submit" class="thm-btn thm-btn-success flex-1 sm:flex-none" :disabled="sending">
                            <i class="fas" :class="sending ? 'fa-circle-notch fa-spin' : 'fa-save'"></i> Speichern
                        </button>
                    </div>
                </div>
            </div>
        </form>

        {{-- Seitenspalte: Kontext zum Thema --}}
        <aside class="space-y-6 min-w-0">
            <div class="thm-card">
                <div class="p-4 sm:p-5 space-y-3 text-sm">
                    <h2 class="thm-section-title">Zum Thema</h2>
                    @if($theme->goal)
                        <div><span class="text-gray-500">Ziel:</span> <span class="text-gray-800">{{ $theme->goal }}</span></div>
                    @endif
                    <div><span class="text-gray-500">Eingebracht von:</span> <span class="text-gray-800">{{ $theme->ersteller?->name }}</span></div>
                    @if(trim(strip_tags($theme->information ?? '')) !== '')
                        <details class="group">
                            <summary class="cursor-pointer text-blue-600 font-medium select-none">Informationen anzeigen</summary>
                            <div class="thm-prose text-gray-800 mt-2">{!! $theme->information_html !!}</div>
                        </details>
                    @endif
                </div>
            </div>

            <div class="thm-card">
                <div class="p-4 sm:p-5">
                    <h2 class="thm-section-title mb-3">Bisherige Einträge <span class="font-normal normal-case text-gray-400">({{ $frueher->count() }})</span></h2>
                    @if($frueher->isEmpty())
                        <p class="text-sm text-gray-400 italic">Noch keine Einträge.</p>
                    @else
                        <ul class="space-y-3">
                            @foreach($frueher->take(5) as $eintrag)
                                <li class="text-sm border-l-2 border-gray-200 pl-3 min-w-0">
                                    <p class="text-xs text-gray-500 mb-1">{{ $eintrag->created_at->format('d.m.Y H:i') }} · {{ $eintrag->ersteller->name }}</p>
                                    <div class="thm-prose text-gray-700 thm-auszug">{!! $eintrag->protocol_html !!}</div>
                                </li>
                            @endforeach
                        </ul>
                        @if($frueher->count() > 5)
                            <a href="{{ $themaUrl }}" class="inline-block mt-3 text-sm text-blue-600 hover:underline">Alle {{ $frueher->count() }} Einträge ansehen</a>
                        @endif
                    @endif
                </div>
            </div>
        </aside>
    </div>

    {{-- Modal: Aufgabe vergeben (per fetch – das Protokoll bleibt ungespeichert erhalten) --}}
    <div class="thm-modal-backdrop" x-show="showTask" x-transition.opacity @keydown.escape.window="showTask = false" style="display:none;">
        <div class="thm-modal thm-modal-lg" @click.outside="showTask = false" role="dialog" aria-modal="true" aria-labelledby="aufgabeTitel">
            <div class="thm-modal-header">
                <h3 class="thm-modal-title" id="aufgabeTitel">Aufgabe vergeben</h3>
                <button type="button" class="thm-modal-close" @click="showTask = false" aria-label="Schließen">&times;</button>
            </div>
            <div class="thm-modal-body">
                @include('tasks.partials.task_form', [
                    'action'   => route('themes.tasks.store', ['groupname' => $theme->group->name, 'theme' => $theme->id]),
                    'users'    => $theme->group->users->sortBy('name')->values(),
                    'allLabel' => 'Ganze Gruppe',
                    'ui'       => 'thm',
                    'cancel'   => 'showTask = false',
                    'ajax'     => true,
                ])
            </div>
        </div>
    </div>
</div>

@push('js')
    @if($mitTimer)
        <script>
            (function () {
                const ende = Date.now() + {{ (int) $theme->duration }} * 60000;
                const zwei = n => String(n).padStart(2, '0');
                function tick() {
                    let rest = Math.round((ende - Date.now()) / 1000);
                    const vorbei = rest < 0;
                    rest = Math.abs(rest);
                    const h = Math.floor(rest / 3600), m = Math.floor((rest % 3600) / 60), s = rest % 60;
                    const el = document.getElementById('duration');
                    if (el) el.textContent = (vorbei ? '+' : '') + (h ? zwei(h) + ':' : '') + zwei(m) + ':' + zwei(s);
                    document.getElementById('timer')?.classList.toggle('is-over', vorbei);
                }
                tick();
                setInterval(tick, 1000);
            })();
        </script>
    @endif

    <script src="{{ asset('js/plugins/tinymce/jquery.tinymce.min.js') }}"></script>
    <script src="{{ asset('js/plugins/tinymce/tinymce.min.js') }}"></script>
    <script src="{{ asset('js/plugins/tinymce/langs/de.js') }}"></script>
    <script>
        tinymce.init({
            selector: '#protocolEditor',
            lang: 'de',
            height: window.innerWidth < 640 ? 360 : 480,
            menubar: window.innerWidth >= 768,
            autosave_ask_before_unload: true,
            autosave_interval: '40s',
            autosave_prefix: 'tinymce-protokoll-{{ $bearbeiten ? 'p'.$protocol->id : 't'.$theme->id }}-',
            plugins: [
                'advlist autolink lists link charmap',
                'searchreplace visualblocks code',
                'insertdatetime table paste code wordcount autosave',
            ],
            toolbar: window.innerWidth < 640
                ? 'undo redo | bold italic | bullist numlist | link | restoredraft'
                : 'undo redo | bold italic backcolor forecolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | removeformat | link | restoredraft',
            toolbar_mode: 'sliding',
            table_default_attributes: { border: '1' },
        });
        // Nach erfolgreichem Absenden keinen Entwurf mehr anbieten
        document.querySelector('form[action="{{ $action }}"]')?.addEventListener('submit', () => {
            tinymce.activeEditor?.plugins?.autosave?.removeDraft?.(false);
            if (tinymce.activeEditor) tinymce.activeEditor.isNotDirty = true;
        });
    </script>
@endpush
