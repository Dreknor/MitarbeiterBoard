{{-- Von der Schule bereitgestellte Schriften (nicht im Repository, siehe WpPdfService) als @font-face. --}}
@foreach(['WpComicSans' => $comicSans ?? null, 'WpSchulschrift' => $schulschrift ?? null] as $familie => $dateien)
    @if(!empty($dateien))
        @font-face { font-family: '{{ $familie }}'; font-style: normal; font-weight: normal; src: url("{{ $dateien['normal'] }}") format('truetype'); }
        @font-face { font-family: '{{ $familie }}'; font-style: normal; font-weight: bold; src: url("{{ $dateien['bold'] ?? $dateien['normal'] }}") format('truetype'); }
    @endif
@endforeach
