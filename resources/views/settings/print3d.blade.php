@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="mb-0"><i class="bi bi-box-seam"></i> Impresión 3D</h1>
        <div class="text-muted small">Módulo opcional de costos, impresoras y control de filamento/resina para tiendas de impresión 3D.</div>
    </div>
    @if($config['enabled'])
        <a href="{{ $calculatorUrl }}" class="btn btn-primary">
            <i class="bi bi-calculator"></i> Abrir Calculadora 3D
        </a>
    @endif
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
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

{{-- 1. Configuración general del taller --}}
<form action="{{ route('settings.print3d.update') }}" method="POST" class="card mb-4">
    @csrf
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Configuración del taller y tarifas por defecto</strong>
        <div class="form-check form-switch m-0">
            <input class="form-check-input" type="checkbox" role="switch" id="print3d_enabled" name="enabled" value="1" @checked(old('enabled', $config['enabled']))>
            <label class="form-check-label fw-semibold" for="print3d_enabled">Activar módulo Impresión 3D</label>
        </div>
    </div>
    <div class="card-body">
        <h6 class="text-uppercase text-muted small fw-bold mb-2">Electricidad y respaldo energético</h6>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label" for="electricity_mode">Modo de cálculo eléctrico</label>
                <select name="electricity_mode" id="electricity_mode" class="form-select" onchange="toggleElectricityMode()">
                    <option value="monthly" @selected(old('electricity_mode', $config['electricity_mode']) === 'monthly')>Gasto mensual fijo (Recomendado en Venezuela)</option>
                    <option value="kwh" @selected(old('electricity_mode', $config['electricity_mode']) === 'kwh')>Por tarifa kWh (medidor comercial)</option>
                    <option value="none" @selected(old('electricity_mode', $config['electricity_mode']) === 'none')>No incluir electricidad ($0 — cubierto en gastos fijos)</option>
                </select>
                <div class="form-text">En Venezuela suele ser más realista prorratear CORPOELEC + UPS/planta al mes que estimar un $/kWh.</div>
            </div>

            <div class="col-md-4 elec-monthly">
                <label class="form-label" for="monthly_electricity_usd">Gasto mensual luz + respaldo ($)</label>
                <input type="number" step="0.01" min="0" name="monthly_electricity_usd" id="monthly_electricity_usd" class="form-control"
                       value="{{ old('monthly_electricity_usd', $config['monthly_electricity_usd']) }}" oninput="updateMonthlyRatePreview()">
                <div class="form-text">Ej: recibo CORPOELEC + gasolina planta/baterías UPS al mes.</div>
            </div>

            <div class="col-md-4 elec-monthly">
                <label class="form-label" for="monthly_print_hours">Horas totales de impresión / mes</label>
                <input type="number" step="1" min="1" name="monthly_print_hours" id="monthly_print_hours" class="form-control"
                       value="{{ old('monthly_print_hours', $config['monthly_print_hours']) }}" oninput="updateMonthlyRatePreview()">
                <div class="form-text">Costo estimado: <strong id="monthlyRatePreview">$ 0.00 / hora</strong>.</div>
            </div>

            <div class="col-md-4 elec-kwh" style="display:none;">
                <label class="form-label" for="kwh_price_usd">Tarifa eléctrica ($ / kWh)</label>
                <input type="number" step="0.001" min="0" name="kwh_price_usd" id="kwh_price_usd" class="form-control"
                       value="{{ old('kwh_price_usd', $config['kwh_price_usd']) }}">
                <div class="form-text">Se multiplicará por el consumo en vatios (W) de cada impresora.</div>
            </div>
        </div>

        <hr>

        <h6 class="text-uppercase text-muted small fw-bold mb-2">Mano de obra, fallos y margen por defecto</h6>
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label" for="prep_hourly_rate">Preparación / laminado ($/h)</label>
                <input type="number" step="0.01" min="0" name="prep_hourly_rate" id="prep_hourly_rate" class="form-control"
                       value="{{ old('prep_hourly_rate', $config['prep_hourly_rate']) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="post_hourly_rate">Post-procesado ($/h)</label>
                <input type="number" step="0.01" min="0" name="post_hourly_rate" id="post_hourly_rate" class="form-control"
                       value="{{ old('post_hourly_rate', $config['post_hourly_rate']) }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="default_failure_percent">Merma / fallos (%)</label>
                <input type="number" step="0.5" min="0" max="100" name="default_failure_percent" id="default_failure_percent" class="form-control"
                       value="{{ old('default_failure_percent', $config['default_failure_percent']) }}">
                <div class="form-text">Ej: 10–15% por soportes o cortes de luz.</div>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="default_markup_percent">Margen por defecto (%)</label>
                <input type="number" step="1" min="0" name="default_markup_percent" id="default_markup_percent" class="form-control"
                       value="{{ old('default_markup_percent', $config['default_markup_percent']) }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="default_packaging_usd">Embalaje base ($)</label>
                <input type="number" step="0.01" min="0" name="default_packaging_usd" id="default_packaging_usd" class="form-control"
                       value="{{ old('default_packaging_usd', $config['default_packaging_usd']) }}">
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="whatsapp_header">Encabezado del presupuesto para WhatsApp</label>
                <input type="text" name="whatsapp_header" id="whatsapp_header" class="form-control"
                       value="{{ old('whatsapp_header', $config['whatsapp_header']) }}" placeholder="Cotización de Impresión 3D">
            </div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-end">
        <button type="submit" class="btn btn-primary">Guardar configuración</button>
    </div>
</form>

{{-- 2. Perfiles de impresoras 3D --}}
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <strong>Perfiles de Impresoras 3D (amortización y desgaste por hora)</strong>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillPreset('Creality K1 / K1C', 'fdm', 520, 24, 6, 180, 6, 10)">+ Creality K1/K1C</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillPreset('Creality K1 Max', 'fdm', 780, 24, 6, 240, 8, 10)">+ Creality K1 Max</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillPreset('Creality K2 Plus (CFS)', 'fdm', 1400, 24, 6, 250, 10, 10)">+ Creality K2 Plus</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillPreset('Creality Ender 3 V3 / KE', 'fdm', 280, 24, 6, 130, 5, 12)">+ Creality Ender 3 V3</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillPreset('Creality Halot Mage (Resina)', 'resin', 360, 24, 4, 80, 10, 15)">+ Creality Halot (Resina)</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillPreset('Bambu Lab A1', 'fdm', 480, 24, 6, 130, 6, 10)">+ Bambu A1</button>
        </div>
    </div>
    <div class="card-body">
        @if($printers->isEmpty())
            <div class="alert alert-info mb-3">
                Aún no hay impresoras registradas. Agrega tus máquinas abajo (puedes usar un preset rápido y ajustar el precio real).
            </div>
        @else
            <div class="table-responsive mb-4">
                <table class="table table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Impresora</th>
                            <th>Tipo</th>
                            <th class="text-end">Compra ($)</th>
                            <th class="text-end">Amortización</th>
                            <th class="text-end">Vatios</th>
                            <th class="text-end">Mant./mes</th>
                            <th class="text-end">Costo máquina/h</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($printers as $printer)
                            <tr>
                                <td>
                                    <strong>{{ $printer->name }}</strong>
                                    @if($printer->notes)
                                        <div class="small text-muted">{{ $printer->notes }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $printer->technology === 'resin' ? 'bg-info text-dark' : 'bg-secondary' }}">
                                        {{ $printer->technology === 'resin' ? 'Resina' : 'Filamento (FDM)' }}
                                    </span>
                                </td>
                                <td class="text-end">$ {{ number_format($printer->purchase_price, 2) }}</td>
                                <td class="text-end">{{ $printer->amortization_months }}m · {{ $printer->daily_usage_hours }}h/día</td>
                                <td class="text-end">{{ $printer->power_watts }} W</td>
                                <td class="text-end">$ {{ number_format($printer->monthly_maintenance, 2) }}</td>
                                <td class="text-end">
                                    <strong>$ {{ number_format($printer->machineCostPerHour(), 3) }}/h</strong>
                                    <div class="small text-muted">
                                        Dep: ${{ number_format($printer->depreciationPerHour(), 3) }} · Mant: ${{ number_format($printer->maintenancePerHour(), 3) }}
                                    </div>
                                </td>
                                <td>
                                    @if($printer->is_active)
                                        <span class="badge bg-success">Activa</span>
                                    @else
                                        <span class="badge bg-secondary">Inactiva</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                            onclick='editPrinter(@json($printer))'>Editar</button>
                                    <form action="{{ route('settings.print3d.printers.destroy', $printer) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar esta impresora?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <form id="printerForm" action="{{ route('settings.print3d.printers.store') }}" method="POST" class="border rounded p-3 bg-light">
            @csrf
            <input type="hidden" name="_method" id="printerFormMethod" value="POST">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="mb-0" id="printerFormTitle">Agregar nueva impresora</h6>
                <button type="button" class="btn btn-sm btn-link text-secondary d-none" id="cancelEditPrinterBtn" onclick="resetPrinterForm()">Cancelar edición</button>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Nombre</label>
                    <input type="text" name="name" id="p_name" class="form-control" required placeholder="Ej: Bambu Lab A1 Combo">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Tecnología</label>
                    <select name="technology" id="p_technology" class="form-select">
                        <option value="fdm">Filamento (FDM)</option>
                        <option value="resin">Resina (SLA/LCD)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Costo compra ($)</label>
                    <input type="number" step="0.01" min="0" name="purchase_price" id="p_purchase_price" class="form-control" value="400" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Amortización (meses)</label>
                    <input type="number" min="1" max="240" name="amortization_months" id="p_amortization_months" class="form-control" value="24" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Uso diario (h/día)</label>
                    <input type="number" step="0.5" min="0.5" max="24" name="daily_usage_hours" id="p_daily_usage_hours" class="form-control" value="6" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Consumo (W)</label>
                    <input type="number" min="0" max="10000" name="power_watts" id="p_power_watts" class="form-control" value="120" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Mant. mensual ($)</label>
                    <input type="number" step="0.01" min="0" name="monthly_maintenance" id="p_monthly_maintenance" class="form-control" value="5">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Merma / fallos (%)</label>
                    <input type="number" step="0.5" min="0" max="100" name="default_failure_percent" id="p_default_failure_percent" class="form-control" value="{{ $config['default_failure_percent'] }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Notas (opcional)</label>
                    <input type="text" name="notes" id="p_notes" class="form-control" placeholder="Boquilla 0.4mm, AMS Lite...">
                </div>
                <div class="col-md-2 d-flex align-items-end justify-content-between gap-2">
                    <div class="form-check mb-2">
                        <input type="checkbox" name="is_active" id="p_is_active" class="form-check-input" value="1" checked>
                        <label for="p_is_active" class="form-check-label">Activa</label>
                    </div>
                    <button type="submit" class="btn btn-success" id="printerSubmitBtn">Agregar</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleElectricityMode() {
        const mode = document.getElementById('electricity_mode').value;
        document.querySelectorAll('.elec-monthly').forEach(el => el.style.display = mode === 'monthly' ? '' : 'none');
        document.querySelectorAll('.elec-kwh').forEach(el => el.style.display = mode === 'kwh' ? '' : 'none');
        updateMonthlyRatePreview();
    }

    function updateMonthlyRatePreview() {
        const usd = parseFloat(document.getElementById('monthly_electricity_usd').value) || 0;
        const hrs = Math.max(1, parseFloat(document.getElementById('monthly_print_hours').value) || 1);
        document.getElementById('monthlyRatePreview').textContent = '$ ' + (usd / hrs).toFixed(3) + ' / hora';
    }

    function fillPreset(name, tech, price, months, daily, watts, maint, fail) {
        resetPrinterForm();
        document.getElementById('p_name').value = name;
        document.getElementById('p_technology').value = tech;
        document.getElementById('p_purchase_price').value = price;
        document.getElementById('p_amortization_months').value = months;
        document.getElementById('p_daily_usage_hours').value = daily;
        document.getElementById('p_power_watts').value = watts;
        document.getElementById('p_monthly_maintenance').value = maint;
        document.getElementById('p_default_failure_percent').value = fail;
        document.getElementById('p_name').focus();
    }

    function editPrinter(printer) {
        const form = document.getElementById('printerForm');
        form.action = '{{ url('settings/print3d/printers') }}/' + printer.id;
        document.getElementById('printerFormMethod').value = 'PUT';
        document.getElementById('printerFormTitle').textContent = 'Editando: ' + printer.name;
        document.getElementById('printerSubmitBtn').textContent = 'Actualizar';
        document.getElementById('cancelEditPrinterBtn').classList.remove('d-none');

        document.getElementById('p_name').value = printer.name || '';
        document.getElementById('p_technology').value = printer.technology || 'fdm';
        document.getElementById('p_purchase_price').value = printer.purchase_price ?? 0;
        document.getElementById('p_amortization_months').value = printer.amortization_months ?? 24;
        document.getElementById('p_daily_usage_hours').value = printer.daily_usage_hours ?? 6;
        document.getElementById('p_power_watts').value = printer.power_watts ?? 120;
        document.getElementById('p_monthly_maintenance').value = printer.monthly_maintenance ?? 0;
        document.getElementById('p_default_failure_percent').value = printer.default_failure_percent ?? 12;
        document.getElementById('p_notes').value = printer.notes || '';
        document.getElementById('p_is_active').checked = !!printer.is_active;
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function resetPrinterForm() {
        const form = document.getElementById('printerForm');
        form.action = '{{ route('settings.print3d.printers.store') }}';
        document.getElementById('printerFormMethod').value = 'POST';
        document.getElementById('printerFormTitle').textContent = 'Agregar nueva impresora';
        document.getElementById('printerSubmitBtn').textContent = 'Agregar';
        document.getElementById('cancelEditPrinterBtn').classList.add('d-none');
        form.reset();
        document.getElementById('p_is_active').checked = true;
    }

    toggleElectricityMode();
</script>
@endsection
