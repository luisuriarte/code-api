@extends('origensaludsso::layout')

@section('content')
<div class="card">
    <h1 style="margin-top:0;font-size:20px;">Mis tickets de soporte</h1>
    @if($conversations->isEmpty())
        <p class="muted">Todavía no hay conversaciones registradas para tu organización.</p>
    @else
        @foreach($conversations as $conv)
            <div style="padding:12px 0;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;gap:12px;">
                <div>
                    <a href="{{ route('origensaludsso.tickets.show', ['id' => $conv->id]) }}" style="font-weight:600;color:#0f172a;text-decoration:none;">
                        #{{ $conv->number ?: $conv->id }} · {{ $conv->subject }}
                    </a>
                    {{-- Se evita $conv->preview: puede contener una nota interna. --}}
                    <div class="muted">{{ $conv->updated_at }}</div>
                </div>
                <span class="badge">{{ $conv->getStatusName() }}</span>
            </div>
        @endforeach
    @endif
</div>
@endsection
