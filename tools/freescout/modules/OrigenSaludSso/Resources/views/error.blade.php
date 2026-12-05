@extends('origensaludsso::layout')

@section('content')
<div class="card">
    <h1 style="margin-top:0;font-size:20px;">No pudimos iniciar sesión en Soporte</h1>
    <p>{{ $message ?? 'Error de autenticación SSO.' }}</p>
    @if(!empty($portalUrl))
        <a class="btn" href="{{ $portalUrl }}">Volver a Origen Salud</a>
    @endif
</div>
@endsection
