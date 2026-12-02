{{--
    Vorhandene Anhänge eines Protokolls im Bearbeiten-Formular, je Datei „entfernen“ (dateien_entfernen[]).
    Erwartet: $protocol
--}}
@php $medien = $protocol->getMedia()->sortBy('name'); @endphp
@if($medien->isNotEmpty())
    <ul class="mb-2 space-y-1" x-data="{ weg: [] }">
        @foreach($medien as $media)
            <li class="flex items-center gap-2 text-sm min-w-0 rounded-lg border border-gray-200 bg-white pl-3 pr-1 py-1" style="display:flex"
                :class="weg.includes({{ $media->id }}) && 'opacity-60 bg-red-50 border-red-200'">
                <i class="fas fa-file-download text-gray-400"></i>
                <a href="{{ url('/image/'.$media->id) }}" target="_blank" title="{{ $media->file_name }}"
                   class="text-blue-600 hover:underline min-w-0 flex-1 break-all sm:truncate" :class="weg.includes({{ $media->id }}) && 'line-through'">{{ $media->name }}</a>
                <span class="text-xs text-gray-400 shrink-0 hidden sm:inline">{{ $media->human_readable_size }}</span>
                <label class="shrink-0 inline-flex items-center gap-1.5 text-xs text-gray-600 cursor-pointer rounded-lg px-2 min-h-9 pointer-coarse:min-h-11 hover:bg-red-50 hover:text-red-700" style="display:inline-flex; margin:0; font-weight:normal">
                    <input type="checkbox" name="dateien_entfernen[]" value="{{ $media->id }}" class="accent-red-600"
                           @change="$event.target.checked ? weg.push({{ $media->id }}) : weg = weg.filter(i => i !== {{ $media->id }})">
                    entfernen
                </label>
            </li>
        @endforeach
        <li x-show="weg.length" style="display:none" class="text-xs text-red-700"><i class="fas fa-info-circle"></i> Markierte Dateien werden beim Speichern entfernt.</li>
    </ul>
@endif
