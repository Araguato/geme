{{-- Campos de un cobro; $prefix distingue el abono de la entrega (ids y valores anteriores) --}}
@php($previous = fn (string $field, $default = null) => old('form') === $prefix ? old($field, $default) : $default)
<input type="hidden" name="form" value="{{ $prefix }}">
<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}method">Forma de pago</label>
    <select name="method" id="{{ $prefix }}method" class="form-select pay-method">
        @foreach($methods as $key => $label)
            <option value="{{ $key }}" @selected($previous('method', 'pagomovil') === $key)>{{ $label }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $prefix }}currency">Recibido en</label>
    <select name="currency" id="{{ $prefix }}currency" class="form-select">
        <option value="bs" @selected($previous('currency', 'bs') === 'bs')>Bolívares (tasa BCV {{ number_format($rate, 2, ',', '.') }})</option>
        <option value="usd" @selected($previous('currency') === 'usd')>Dólares</option>
    </select>
</div>
<div class="col-12 bank-fields">
    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label">Banco del que paga</label>
            <select name="payer_bank" class="form-select">
                <option value="">Elegir…</option>
                @foreach($banks as $code => $name)
                    <option value="{{ $code }}" @selected($previous('payer_bank') === (string) $code)>{{ $code }} {{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Cédula o RIF del que paga</label>
            <input type="text" name="payer_document" class="form-control" value="{{ $previous('payer_document', $order->customer_document) }}">
        </div>
        <div class="col-md-4">
            <label class="form-label">Teléfono del que paga</label>
            <input type="tel" name="payer_phone" class="form-control" value="{{ $previous('payer_phone', $order->customer_phone) }}">
        </div>
        <div class="col-md-4">
            <label class="form-label">Referencia</label>
            <input type="text" name="reference" class="form-control" inputmode="numeric" value="{{ $previous('reference') }}">
        </div>
        <div class="col-12">
            <div class="form-check">
                <input type="checkbox" class="form-check-input" name="verified" value="1" id="{{ $prefix }}verified">
                <label class="form-check-label fw-bold" for="{{ $prefix }}verified">Comprobé en mi banco que el dinero llegó (no basta la captura)</label>
            </div>
        </div>
    </div>
</div>
