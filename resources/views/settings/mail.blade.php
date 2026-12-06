@extends('layout')

@section('content')
<div class="geme-panel">
@php
    $val = fn (string $key, $default = '') => old($key, $v[$key] ?? $default);
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-envelope-at"></i> Correo (SMTP)</h1>
        <div class="text-muted small">Cada tienda envía con su propia cuenta de correo. Mientras no esté activo, GEME no envía ningún correo.</div>
    </div>
    <span class="badge rounded-pill fs-6 {{ $usable ? 'bg-success' : 'bg-secondary' }}">
        <i class="bi {{ $usable ? 'bi-toggle-on' : 'bi-toggle-off' }}"></i>
        {{ $usable ? 'Activo' : 'Sin enviar' }}
    </span>
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="row g-3">
    <div class="col-lg-7">
        <form method="POST" action="{{ route('settings.mail.update') }}" class="card">
            @csrf
            <div class="card-header">Cuenta de correo</div>
            <div class="card-body">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="enabled" name="enabled" value="1" @checked((bool) $val('enabled', false))>
                    <label class="form-check-label fw-semibold" for="enabled">Enviar correos con esta cuenta</label>
                </div>

                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="host">Servidor SMTP *</label>
                        <input type="text" class="form-control" id="host" name="host" required maxlength="253"
                               placeholder="smtp.tudominio.com" value="{{ $val('host') }}" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="port">Puerto *</label>
                        <select class="form-select" id="port" name="port" required>
                            @foreach($ports as $p)
                                <option value="{{ $p }}" @selected((int) $val('port', 587) === $p)>{{ $p }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="encryption">Cifrado *</label>
                        <select class="form-select" id="encryption" name="encryption" required>
                            <option value="tls" @selected($val('encryption', 'tls') === 'tls')>STARTTLS (puerto 587 o 25)</option>
                            <option value="ssl" @selected($val('encryption', 'tls') === 'ssl')>SSL/TLS directo (puerto 465)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="username">Usuario *</label>
                        <input type="text" class="form-control" id="username" name="username" required maxlength="255"
                               value="{{ $val('username') }}" autocomplete="off">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="password">Contraseña {{ $passwordHint ? '' : '*' }}</label>
                        <input type="password" class="form-control" id="password" name="password" maxlength="255"
                               autocomplete="new-password" placeholder="{{ $passwordHint ?: '' }}">
                        <div class="form-text">
                            @if($passwordHint)
                                Ya hay una contraseña guardada ({{ $passwordHint }}). Déjalo en blanco para conservarla.
                            @else
                                Se guarda cifrada y no se vuelve a mostrar.
                            @endif
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="from_address">Enviar desde *</label>
                        <input type="email" class="form-control" id="from_address" name="from_address" required maxlength="255"
                               placeholder="no-responder@tudominio.com" value="{{ $val('from_address') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="from_name">Nombre del remitente *</label>
                        <input type="text" class="form-control" id="from_name" name="from_name" required maxlength="120"
                               placeholder="Mi negocio" value="{{ $val('from_name') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="reply_to">Responder a (opcional)</label>
                        <input type="email" class="form-control" id="reply_to" name="reply_to" maxlength="255"
                               placeholder="ventas@tudominio.com" value="{{ $val('reply_to') }}">
                        <div class="form-text">Si quien recibe el correo responde, la respuesta llega a esta dirección (que sí lees).</div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Guardar</button>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">Probar</div>
            <div class="card-body">
                <p class="small text-muted mb-2">Envía un correo de prueba a tu propio correo ({{ auth()->user()->email }}). Guarda primero los cambios.</p>
                <form method="POST" action="{{ route('settings.mail.test') }}">
                    @csrf
                    <button class="btn btn-outline-primary" type="submit" @disabled(!$usable)><i class="bi bi-send"></i> Enviar correo de prueba</button>
                </form>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Para que no caiga en spam</div>
            <div class="card-body small">
                <p class="mb-2">Pide a quien administra el dominio del remitente que configure estos registros DNS (el proveedor del correo te da los valores):</p>
                <ul class="mb-0">
                    <li><strong>SPF</strong>: qué servidores pueden enviar por tu dominio.</li>
                    <li><strong>DKIM</strong>: firma de cada correo.</li>
                    <li><strong>DMARC</strong>: qué hacer con los correos que no pasan SPF/DKIM.</li>
                </ul>
            </div>
        </div>

        <div class="card border-danger-subtle">
            <div class="card-header">Desactivar y borrar</div>
            <div class="card-body">
                <p class="small text-muted">Borra el servidor, el usuario y la contraseña guardados. GEME dejará de enviar correos.</p>
                <form method="POST" action="{{ route('settings.mail.disable') }}" onsubmit="return confirm('¿Borrar la configuración de correo?');">
                    @csrf
                    <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-trash"></i> Borrar configuración</button>
                </form>
            </div>
        </div>
    </div>
</div>
</div>
@endsection
