{{--
    Datei-Auswahl für Protokolle (Kurzprotokoll, Protokollseite, Bearbeiten – Gruppen und Meetings).
    Feldname files[] (validiert in ProtocolRequest), angehängt über Protocol::dateienAnhaengen().
    Optional: $id (Input-ID), $label (Text des Auswahl-Links), $kompakt (kleinere Fläche).
--}}
@php
    $fid     = $id ?? 'protokoll_dateien_'.\Illuminate\Support\Str::random(6);
    $maxKb   = (int) config('app.maxFileSize', 15000);
    $maxText = $maxKb >= 1000 ? round($maxKb / 1000).' MB' : $maxKb.' KB';
    $kompakt = $kompakt ?? false;
@endphp
@once
    <script>
        window.protokollDateien = function (maxKb) {
            return {
                max: maxKb,
                dateien: [],
                ziehen: false,
                get zuGross() { return this.dateien.some(d => d.size > this.max * 1024); },
                groesse(b) { return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
                // Mehrfaches Auswählen/Ziehen sammelt die Dateien, statt die vorige Auswahl zu ersetzen.
                setzen(neu) {
                    const dt = new DataTransfer();
                    [...this.dateien, ...neu].forEach(f => dt.items.add(f));
                    this.$refs.input.files = dt.files;
                    this.dateien = [...dt.files];
                },
                auswahl(e) { const neu = [...e.target.files]; this.setzen(neu); },
                ablegen(e) { this.ziehen = false; if (e.dataTransfer?.files?.length) this.setzen([...e.dataTransfer.files]); },
                entfernen(i) {
                    const dt = new DataTransfer();
                    this.dateien.forEach((f, j) => { if (j !== i) dt.items.add(f); });
                    this.$refs.input.files = dt.files;
                    this.dateien = [...dt.files];
                },
            };
        };
    </script>
@endonce
<div x-data="protokollDateien({{ $maxKb }})" class="min-w-0">
    <input type="file" name="files[]" multiple id="{{ $fid }}" class="sr-only" x-ref="input" @change="auswahl($event)">
    <label for="{{ $fid }}"
           @dragover.prevent="ziehen = true" @dragleave.prevent="ziehen = false" @drop.prevent="ablegen($event)"
           class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border-2 border-dashed cursor-pointer transition-colors {{ $kompakt ? 'px-3 py-2' : 'px-4 py-3' }}"
           :class="ziehen ? 'border-blue-400 bg-blue-50' : 'border-gray-200 bg-gray-50 hover:border-blue-300'"
           style="display:flex; margin:0; font-weight:normal">
        <i class="fas fa-paperclip text-gray-400"></i>
        <span class="text-sm text-gray-600 min-w-0">
            <span class="font-semibold text-blue-600">{{ $label ?? 'Dateien anhängen' }}</span>
            <span class="hidden sm:inline">oder hierher ziehen</span>
        </span>
        <span class="ml-auto text-xs text-gray-400">max. {{ $maxText }} je Datei</span>
    </label>
    <ul x-show="dateien.length" style="display:none" class="mt-2 space-y-1">
        <template x-for="(d, i) in dateien" :key="d.name + '-' + i">
            <li class="flex items-center gap-2 text-sm rounded-lg bg-white border border-gray-200 pl-3 pr-1 py-1" style="display:flex">
                <i class="far fa-file text-gray-400"></i>
                <span class="min-w-0 flex-1 break-all sm:truncate text-gray-800" x-text="d.name" :title="d.name"></span>
                <span class="text-xs shrink-0" :class="d.size > max * 1024 ? 'text-red-600 font-semibold' : 'text-gray-400'" x-text="groesse(d.size)"></span>
                <button type="button" @click="entfernen(i)" class="shrink-0 w-8 h-8 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50" style="border:0; background:none" :aria-label="'Datei ' + d.name + ' entfernen'">
                    <i class="fas fa-times"></i>
                </button>
            </li>
        </template>
    </ul>
    <p x-show="zuGross" style="display:none" class="text-xs text-red-600 mt-1">
        <i class="fas fa-exclamation-triangle"></i> Mindestens eine Datei ist größer als {{ $maxText }} und wird abgelehnt.
    </p>
    @if($errors->has('files') || $errors->has('files.*'))
        <p class="text-xs text-red-600 mt-1">{{ $errors->first('files') ?: $errors->first('files.*') }}</p>
    @endif
</div>
