@extends('layout')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="mb-0">Datos de la empresa y modo fiscal</h1>
    @if($operationMode === \App\Services\Fiscal\OperationMode::PRE_FISCAL)
        <span class="badge text-bg-warning fs-6">Modo Pre-fiscal (sin emisión SENIAT)</span>
    @else
        <span class="badge text-bg-success fs-6">Modo Fiscal activo</span>
    @endif
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('settings.company.update') }}">
    @csrf

    <div class="card mb-4">
        <div class="card-header fw-semibold">Modo de operación</div>
        <div class="card-body">
            @foreach($operationModes as $modeKey => $modeLabel)
                <div class="form-check mb-2">
                    <input class="form-check-input js-op-mode" type="radio" name="operation_mode"
                           id="mode_{{ $modeKey }}" value="{{ $modeKey }}"
                           @checked(old('operation_mode', $operationMode) === $modeKey)>
                    <label class="form-check-label fw-semibold" for="mode_{{ $modeKey }}">{{ $modeLabel }}</label>
                </div>
            @endforeach
            <div class="small text-muted mt-2">
                <strong>Pre-fiscal:</strong> pensado para comercios en etapa informal o de prueba. El RIF es opcional, los tickets del TPV salen marcados como <em>«COMPROBANTE INTERNO · SIN VALIDEZ FISCAL»</em> y la emisión fiscal externa permanece desactivada. Cuando formalices ante el SENIAT, podrás activar el modo <strong>Fiscal</strong> (o solicitar a Quorix Tech el arranque en limpio desde cero).
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="company_name">Razón social / Nombre del negocio *</label>
            <input type="text" id="company_name" name="company_name" class="form-control" value="{{ old('company_name', $companyName) }}" required>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="company_tax_id">
                RIF <span id="rif-required-label">{{ old('operation_mode', $operationMode) === 'pre_fiscal' ? '(opcional en Pre-fiscal)' : '*' }}</span>
            </label>
            <input type="text" id="company_tax_id" name="company_tax_id" class="form-control"
                   value="{{ old('company_tax_id', $companyTaxId) }}"
                   placeholder="J123456789"
                   @required(old('operation_mode', $operationMode) !== 'pre_fiscal')>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="company_address">Dirección fiscal / comercial</label>
            <input type="text" id="company_address" name="company_address" class="form-control" value="{{ old('company_address', $companyAddress) }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="company_phone">Teléfono</label>
            <input type="text" id="company_phone" name="company_phone" class="form-control" value="{{ old('company_phone', $companyPhone) }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="company_email">Correo</label>
            <input type="email" id="company_email" name="company_email" class="form-control" value="{{ old('company_email', $companyEmail) }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="fiscal_regime">Régimen fiscal</label>
            <select id="fiscal_regime" name="fiscal_regime" class="form-select">
                <option value="ORDINARIO" {{ old('fiscal_regime', $fiscalRegime) === 'ORDINARIO' ? 'selected' : '' }}>Ordinario</option>
                <option value="SIMPLIFICADO" {{ old('fiscal_regime', $fiscalRegime) === 'SIMPLIFICADO' ? 'selected' : '' }}>Simplificado</option>
                <option value="ESPECIAL" {{ old('fiscal_regime', $fiscalRegime) === 'ESPECIAL' ? 'selected' : '' }}>Especial</option>
            </select>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary">Guardar configuración</button>
        <a href="{{ route('fiscal-ledger.index') }}" class="btn btn-outline-secondary">Ir al Libro Electrónico</a>
    </div>
</form>

<script>
    (function () {
        const taxInput = document.getElementById('company_tax_id');
        const rifLabel = document.getElementById('rif-required-label');
        document.querySelectorAll('.js-op-mode').forEach((radio) => {
            radio.addEventListener('change', () => {
                const isPre = radio.value === 'pre_fiscal';
                if (taxInput) taxInput.required = !isPre;
                if (rifLabel) rifLabel.textContent = isPre ? '(opcional en Pre-fiscal)' : '*';
            });
        });
    })();
</script>
@endsection
