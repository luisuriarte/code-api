<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Soporte · Origen Salud</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; }
        .wrap { max-width: 960px; margin: 0 auto; padding: 24px 16px; }
        .top { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; border-bottom: 1px solid #e2e8f0; padding-bottom: 16px; margin-bottom: 24px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px; margin-bottom: 16px; }
        .btn { display: inline-block; padding: 8px 14px; border-radius: 8px; border: 1px solid #0d9488; background: #0d9488; color: #fff; text-decoration: none; font-size: 14px; font-weight: 600; cursor: pointer; }
        .btn-sec { background: #fff; color: #0f172a; border-color: #cbd5e1; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; font-size: 12px; font-weight: 600; }
        .field { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
        .muted { color: #64748b; font-size: 13px; }
    </style>
</head>
<body>
<div class="wrap">
    @if(!empty($sso))
    <div class="top">
        <div>
            <strong>Soporte Origen Salud</strong>
            <div class="muted">{{ $sso['org_name'] ?? '' }} ({{ $sso['org_code'] ?? '' }}) · {{ $sso['email'] ?? '' }}</div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
            <a class="btn btn-sec" href="{{ route('origensaludsso.tickets.index') }}">Mis tickets</a>
            @if(in_array('support.create', (array) ($sso['permissions'] ?? []), true))
                <a class="btn" href="{{ route('origensaludsso.tickets.create') }}">Nuevo ticket</a>
            @endif
            <form method="post" action="{{ route('origensaludsso.logout') }}" style="margin:0;">
                {{ csrf_field() }}
                <button type="submit" class="btn btn-sec">Salir</button>
            </form>
        </div>
    </div>
    @endif

    @yield('content')
</div>
</body>
</html>
