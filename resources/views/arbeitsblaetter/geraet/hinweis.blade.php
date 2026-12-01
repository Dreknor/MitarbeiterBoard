@extends('arbeitsblaetter.geraet.layout')

@section('content')
{{-- Neutrale Hinweisseite: keine Daten, keine Fehlerdetails --}}
<div class="ab-wrapper" style="max-width: 40rem; margin-inline: auto">
    <div class="ab-card mt-6">
        <div class="ab-card-body text-center py-8">
            <i class="fas fa-tablet-alt text-4xl text-slate-400"></i>
            @if(($grund ?? '') === 'kopplung_ungueltig')
                <h1 class="ab-page-title mt-3">Der Code ist nicht mehr gültig</h1>
                <p class="ab-page-sub mt-2">Der QR-Code ist abgelaufen oder wurde schon benutzt. Bitte die Lehrkraft, auf der Sehprofil-Seite einen neuen Code zu erzeugen.</p>
            @else
                <h1 class="ab-page-title mt-3">Dieses iPad ist nicht (mehr) eingerichtet</h1>
                <p class="ab-page-sub mt-2">Bitte eine Lehrkraft ansprechen.</p>
            @endif
        </div>
    </div>
</div>
@endsection
