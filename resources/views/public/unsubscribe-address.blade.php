@extends('layouts.public')

@section('title', 'Darse de baja')

@section('content')
    @if ($done)
        <h1>Te diste de baja</h1>
        <p role="status">{{ $email }} ya no recibirá correos de {{ $organization->name }}. Sentimos verte partir.</p>
    @else
        <h1>¿Darte de baja?</h1>
        <p>Dejarás de recibir los correos de {{ $organization->name }} en {{ $email }}.</p>
        <form method="post" action="{{ $actionUrl }}">
            @csrf
            <button type="submit">Confirmar la baja</button>
        </form>
    @endif
@endsection
