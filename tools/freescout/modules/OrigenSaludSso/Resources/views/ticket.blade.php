@extends('origensaludsso::layout')

@section('content')
<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
        <h1 style="margin:0;font-size:20px;">#{{ $conversation->number ?: $conversation->id }} · {{ $conversation->subject }}</h1>
        <span class="badge">{{ $conversation->getStatusName() }}</span>
    </div>
    <p class="muted" style="margin-top:6px;">Organización: {{ $sso['org_name'] ?? '' }}</p>
</div>

@foreach($threads as $thread)
<div class="card" style="{{ $thread->type === \App\Thread::TYPE_CUSTOMER ? '' : 'border-color:#99f6e4;background:#f0fdfa;' }}">
    <div style="display:flex;justify-content:space-between;font-size:12px;color:#64748b;margin-bottom:8px;">
        <strong>{{ $thread->type === \App\Thread::TYPE_CUSTOMER ? ($sso['full_name'] ?? $sso['email']) : 'Equipo de Soporte' }}</strong>
        <span>{{ $thread->created_at }}</span>
    </div>
    <div style="font-size:14px;">{!! $thread->getBodyWithFormatedLinks() !!}</div>
</div>
@endforeach

<div class="card">
    @if(in_array('support.create', (array) ($sso['permissions'] ?? []), true))
        <form method="post" action="{{ route('origensaludsso.tickets.reply', ['id' => $conversation->id]) }}">
            {{ csrf_field() }}
            <label for="reply-body" style="display:block;font-weight:600;margin-bottom:8px;">Responder</label>
            <textarea id="reply-body" name="body" rows="4" minlength="2" maxlength="4000" required class="field"></textarea>
            <div style="margin-top:12px;">
                <button type="submit" class="btn">Enviar respuesta</button>
            </div>
        </form>
    @else
        <p class="muted">Tu rol actual solo permite consultar tickets. Para responder, solicitá permisos a un administrador de tu organización.</p>
    @endif
</div>
@endsection
