@extends('layouts.app')

@push('css')
    @vite('resources/css/themes.css')
@endpush

@section('content')
    @include('protocol.partials.seite', ['theme' => $theme, 'protocol' => $protocol])
@stop
