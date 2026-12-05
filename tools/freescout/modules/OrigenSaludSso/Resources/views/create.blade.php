@extends('origensaludsso::layout')

@section('content')
<div class="card">
    <h1 style="margin-top:0;font-size:20px;">Nuevo ticket de soporte</h1>
    <form method="post" action="{{ route('origensaludsso.tickets.store') }}">
        {{ csrf_field() }}
        <div style="margin-bottom:14px;">
            <label for="subject" style="display:block;font-weight:600;margin-bottom:6px;">Asunto *</label>
            <input id="subject" name="subject" type="text" minlength="3" maxlength="200" required class="field">
        </div>
        <div style="margin-bottom:14px;">
            <label for="body" style="display:block;font-weight:600;margin-bottom:6px;">Mensaje *</label>
            <textarea id="body" name="body" rows="6" minlength="5" maxlength="4000" required class="field"></textarea>
        </div>
        <button type="submit" class="btn">Crear ticket</button>
    </form>
</div>
@endsection
