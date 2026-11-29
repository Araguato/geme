@extends('layout')

@section('content')
<h1 class="h4 mb-3">Nuevo encargo</h1>
@include('preorders._flash')

<form method="POST" action="{{ route('preorders.store') }}">
    @csrf
    <div class="card mb-3">
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label class="form-label">Cliente *</label>
                <input type="text" name="customer_name" class="form-control" value="{{ old('customer_name') }}" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">WhatsApp / teléfono *</label>
                <input type="tel" name="customer_phone" class="form-control" value="{{ old('customer_phone') }}" required placeholder="0414 1234567">
            </div>
            <div class="col-md-4">
                <label class="form-label">Cédula o RIF</label>
                <input type="text" name="customer_document" class="form-control" value="{{ old('customer_document') }}" placeholder="V12345678">
            </div>
            <div class="col-md-4">
                <label class="form-label">Fecha de entrega</label>
                <input type="date" name="due_date" class="form-control" value="{{ old('due_date') }}">
            </div>
            <div class="col-md-8">
                <label class="form-label">Dirección (vacío = retiro en tienda)</label>
                <input type="text" name="address" class="form-control" value="{{ old('address') }}">
            </div>
            <div class="col-12">
                <label class="form-label">Detalles (sabor, mensaje de la torta, modelo del teléfono…)</label>
                <textarea name="instructions" rows="2" class="form-control">{{ old('instructions') }}</textarea>
            </div>
            <div class="col-12 form-check ms-2">
                <input type="checkbox" class="form-check-input" id="phone_confirmed" name="phone_confirmed" value="1" @checked(old('phone_confirmed'))>
                <label class="form-check-label" for="phone_confirmed">Ya comprobé que ese número es del cliente</label>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Productos</div>
        <div class="card-body" id="lines">
            @foreach(array_values(old('items', [[]])) as $i => $item)
                <div class="row g-2 mb-2 line">
                    <div class="col-md-6">
                        <select name="items[{{ $i }}][product_id]" class="form-select product" aria-label="Producto">
                            <option value="">Elegir producto…</option>
                            @foreach($products as $p)
                                <option value="{{ $p->id }}" data-price="{{ (float) $p->price }}"
                                    data-editable="{{ $canChangePrice || $p->is_price_change_allowed ? 1 : 0 }}"
                                    @selected(($item['product_id'] ?? null) == $p->id)>{{ $p->name }} — $ {{ number_format($p->price, 2) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <input type="number" name="items[{{ $i }}][quantity]" class="form-control" step="0.001" min="0.001"
                               value="{{ $item['quantity'] ?? 1 }}" placeholder="Cantidad" aria-label="Cantidad">
                    </div>
                    <div class="col-6 col-md-3">
                        <input type="number" name="items[{{ $i }}][unit_price]" class="form-control price" step="0.01" min="0"
                               value="{{ $item['unit_price'] ?? '' }}" placeholder="Precio $" aria-label="Precio">
                    </div>
                </div>
            @endforeach
        </div>
        <div class="card-footer">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="add-line">Agregar otro producto</button>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">Registrar encargo</button>
    <a href="{{ route('preorders.index') }}" class="btn btn-outline-secondary">Volver</a>
</form>
@endsection

@push('scripts')
<script>
(function () {
    const lines = document.getElementById('lines');
    let next = lines.querySelectorAll('.line').length;

    lines.addEventListener('change', function (e) {
        if (!e.target.classList.contains('product')) return;
        const option = e.target.selectedOptions[0];
        const price = e.target.closest('.line').querySelector('.price');
        price.value = option.dataset.price || '';
        price.readOnly = option.dataset.editable === '0';
    });

    document.getElementById('add-line').addEventListener('click', function () {
        const row = lines.querySelector('.line').cloneNode(true);
        row.querySelectorAll('[name]').forEach(function (field) {
            field.name = field.name.replace(/items\[\d+\]/, 'items[' + next + ']');
            field.value = field.type === 'number' && field.name.endsWith('[quantity]') ? 1 : '';
            field.readOnly = false;
        });
        next++;
        lines.appendChild(row);
    });
})();
</script>
@endpush
