@extends('layouts.app')

@section('title_full', __('WhatsApp (Origen)'.' - '.__('Configuración')))

@section('sidebar')
    @include('partials/sidebar_menu_toggle')
    <div class="sidebar-title">
        {{ __('WhatsApp (Origen)') }}
    </div>
    <ul class="sidebar-menu">
        <li class="active">
            <i class="glyphicon glyphicon-cog"></i>
            <a href="{{ route('origensaludwhatsapp.admin.index') }}">{{ __('Configuración') }}</a>
        </li>
    </ul>
@endsection

@section('content')
    <div class="section-heading">
        {{ __('WhatsApp (Origen)') }}
    </div>

    @include('partials/flash_messages')

    <div class="row-container">
        <div class="row">
            <div class="col-xs-12">

                <div class="panel panel-default">
                    <div class="panel-heading">{{ __('Estado') }}</div>
                    <div class="panel-body">
                        <table class="table table-condensed">
                            <tbody>
                            <tr>
                                <th style="width: 38%;">{{ __('Canal') }}</th>
                                <td>
                                    @if ($enabled)
                                        <span class="label label-success">{{ __('Activado') }}</span>
                                    @else
                                        <span class="label label-default">{{ __('Desactivado') }}</span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th>{{ __('Secreto compartido') }}</th>
                                <td>
                                    @if ($secretConfigured)
                                        <span class="label label-success">{{ __('Configurado en el entorno') }}</span>
                                    @else
                                        <span class="label label-danger">{{ __('No configurado') }}</span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th>{{ __('Origen Salud') }}</th>
                                <td><code>{{ $origenBaseUrl !== '' ? $origenBaseUrl : '-' }}</code></td>
                            </tr>
                            <tr>
                                <th>{{ __('Webhook entrante') }}</th>
                                <td><code>{{ $webhookPath }}</code></td>
                            </tr>
                            <tr>
                                <th>{{ __('Health') }}</th>
                                <td><code>{{ $healthPath }}</code></td>
                            </tr>
                            </tbody>
                        </table>

                        <p class="text-muted">
                            {{ __('Este módulo no guarda ni muestra credenciales de OpenWA. La API Key, el Session ID y el Webhook Secret viven únicamente en Origen Salud.') }}
                        </p>
                    </div>
                </div>

                <div class="panel panel-default">
                    <div class="panel-heading">{{ __('Configuración del canal') }}</div>
                    <div class="panel-body">
                        <form method="POST" action="{{ route('origensaludwhatsapp.admin.save') }}">
                            {{ csrf_field() }}

                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="enabled" value="1" @if ($enabled) checked @endif>
                                    {{ __('Activar el canal WhatsApp para este módulo') }}
                                </label>
                                <p class="help-block">
                                    {{ __('Requiere ORIGEN_WHATSAPP_SHARED_SECRET en el entorno. La activación no envía mensajes ni registra webhooks.') }}
                                </p>
                            </div>

                            <div class="form-group">
                                <label for="mailbox_id">{{ __('Buzón destino') }}</label>
                                <select class="form-control" id="mailbox_id" name="mailbox_id" required>
                                    @foreach ($mailboxes as $mailbox)
                                        <option value="{{ $mailbox->id }}" @if ((int) $mailbox->id === $selectedMailboxId) selected @endif>
                                            {{ $mailbox->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <p class="help-block">
                                    {{ __('Las conversaciones nuevas de WhatsApp se asociarán a este buzón.') }}
                                </p>
                            </div>

                            <button type="submit" class="btn btn-primary">{{ __('Guardar') }}</button>
                        </form>
                    </div>
                </div>

                <div class="panel panel-default">
                    <div class="panel-heading">{{ __('Verificar comunicación con Origen Salud') }}</div>
                    <div class="panel-body">
                        <p class="text-muted">
                            {{ __('Consulta el endpoint público de salud de Origen Salud. No envía el secreto compartido ni datos de conversaciones.') }}
                        </p>
                        <form method="POST" action="{{ route('origensaludwhatsapp.admin.test') }}" style="display:inline-block;">
                            {{ csrf_field() }}
                            <button type="submit" class="btn btn-default">{{ __('Probar comunicación') }}</button>
                        </form>
                        <form method="POST" action="{{ route('origensaludwhatsapp.admin.clear') }}" style="display:inline-block;">
                            {{ csrf_field() }}
                            <button type="submit" class="btn btn-link">{{ __('Limpiar diagnósticos') }}</button>
                        </form>
                    </div>
                </div>

                <div class="panel panel-default">
                    <div class="panel-heading">{{ __('Errores recientes') }}</div>
                    <div class="panel-body">
                        @if (empty($recentErrors))
                            <p class="text-muted">{{ __('Sin errores registrados.') }}</p>
                        @else
                            <table class="table table-condensed">
                                <thead>
                                <tr>
                                    <th>{{ __('Fecha') }}</th>
                                    <th>{{ __('Contexto') }}</th>
                                    <th>{{ __('Motivo') }}</th>
                                    <th>{{ __('Detalle') }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach ($recentErrors as $entry)
                                    <tr>
                                        <td>{{ $entry['at'] ?? '' }}</td>
                                        <td>{{ $entry['context'] ?? '' }}</td>
                                        <td>{{ $entry['reason'] ?? '' }}</td>
                                        <td>
                                            @if (!empty($entry['meta']) && is_array($entry['meta']))
                                                @foreach ($entry['meta'] as $key => $value)
                                                    <span class="label label-default">{{ $key }}={{ $value }}</span>
                                                @endforeach
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>

            </div>
        </div>
    </div>
@endsection
