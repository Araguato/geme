@extends('layout')

@section('content')
<h1>Configuración de tasa BCV</h1>
<p class="text-muted">Administrador y contable: registra la tasa oficial del BCV (Bs por 1 USD) para hoy o para una fecha específica del histórico.</p>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if((float) $bcvRate > 0)
    <div class="alert alert-info py-2 px-3 d-inline-flex align-items-center gap-2" role="status">
        <span>Tasa vigente actual del TPV:</span>
        <strong>{{ number_format((float) $bcvRate, 6, ',', '.') }} Bs / USD</strong>
    </div>
@endif

<div class="row g-4 mt-1">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Registrar o corregir tasa por fecha</h2>
                <form action="{{ route('settings.bcv.update') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="rate_date" class="form-label">
                            Fecha de la tasa
                            <x-help title="Fecha de vigencia" text="Por defecto es hoy. Puedes elegir una fecha pasada para cargar o corregir el histórico, o una fecha futura si el BCV ya publicó la tasa del próximo día hábil." />
                        </label>
                        <input type="date" id="rate_date" name="rate_date" class="form-control" value="{{ old('rate_date', $today ?? now()->toDateString()) }}" required>
                        <div class="form-text">Si ya existe un registro para esa fecha, se actualizará su valor sin sobrescribir una tasa vigente más reciente del TPV.</div>
                    </div>
                    <div class="mb-3">
                        <label for="bcv_rate" class="form-label">
                            Tasa BCV (Bs / USD)
                            <x-help title="Tasa BCV del TPV" text="Es la tasa en bolívares por 1 USD que publica el BCV. Acepta hasta 6 decimales. Si guardas una fecha anterior, solo se actualiza el histórico y no cambia la tasa vigente actual del TPV." />
                        </label>
                        <input type="number" id="bcv_rate" step="0.000001" min="0.000001" name="bcv_rate" class="form-control" value="{{ old('bcv_rate', $bcvRate) }}" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Guardar tasa</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h5 mb-2">Actualización automática BCV</h2>
                <p class="text-muted small mb-3">
                    Consulta automáticamente la tasa oficial del BCV (DolarApi con respaldo DolarVZLA).
                    En sábados, domingos y feriados mantiene automáticamente la última tasa hábil y nunca sobrescribe fechas editadas a mano.
                </p>

                <form action="{{ route('settings.bcv.auto-sync') }}" method="POST" class="mb-3">
                    @csrf
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="bcv_auto_sync" name="bcv_auto_sync" value="1" @checked($autoSyncEnabled ?? true) onchange="this.form.submit()">
                        <label class="form-check-label" for="bcv_auto_sync">
                            Actualizar tasa BCV automáticamente todos los días hábiles
                        </label>
                    </div>
                </form>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <form action="{{ route('settings.bcv.sync') }}" method="POST" class="d-inline">
                        @csrf
                        <input type="hidden" name="mode" value="current">
                        <button type="submit" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-arrow-repeat"></i> Sincronizar tasa actual ahora
                        </button>
                    </form>

                    <form action="{{ route('settings.bcv.sync') }}" method="POST" class="d-inline">
                        @csrf
                        <input type="hidden" name="mode" value="history">
                        <button type="submit" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-clock-history"></i> Importar histórico (últimos 365 días)
                        </button>
                    </form>
                </div>

                <div class="small text-muted">
                    @if(!empty($lastSyncAt))
                        <div><strong>Última sincronización:</strong> {{ \Carbon\Carbon::parse($lastSyncAt)->format('Y-m-d H:i') }} ({{ $lastSyncSource ?: 'api' }})</div>
                    @else
                        <div><strong>Última sincronización:</strong> aún no ejecutada.</div>
                    @endif
                    @if(!empty($lastSyncError))
                        <div class="text-danger mt-1"><strong>Último aviso:</strong> {{ $lastSyncError }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@if(isset($rates) && $rates->count() > 0)
    <hr class="my-4">
    <h2 class="h5 mb-3">Histórico (últimos {{ $rates->count() }} registros)</h2>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <canvas id="bcvChart" height="120"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-sm mb-0 align-middle">
                            <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Origen</th>
                                <th class="text-end">Bs / USD</th>
                                <th class="text-end">Acción</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($rates->reverse() as $row)
                                @php
                                    $rowDate = $row->rate_date instanceof \Carbon\CarbonInterface
                                        ? $row->rate_date->format('Y-m-d')
                                        : substr((string) $row->rate_date, 0, 10);
                                    $isManual = ($row->source ?? 'manual') === 'manual';
                                @endphp
                                <tr>
                                    <td>{{ $rowDate }}</td>
                                    <td>
                                        @if($isManual)
                                            <span class="badge bg-secondary">Manual</span>
                                        @else
                                            <span class="badge bg-success">BCV auto</span>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ number_format((float) $row->bs_per_usd, 6, ',', '.') }}</td>
                                    <td class="text-end">
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary btn-sm py-0 px-2 js-edit-bcv"
                                            data-date="{{ $rowDate }}"
                                            data-rate="{{ number_format((float) $row->bs_per_usd, 6, '.', '') }}"
                                        >Editar</button>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        const bcvLabels = @json($rates->map(fn($r) => $r->rate_date instanceof \Carbon\CarbonInterface ? $r->rate_date->format('Y-m-d') : substr((string) $r->rate_date, 0, 10)));
        const bcvValues = @json($rates->map(fn($r) => (float) $r->bs_per_usd));

        const ctx = document.getElementById('bcvChart');
        if (ctx) {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: bcvLabels,
                    datasets: [{
                        label: 'Tasa BCV (Bs / USD)',
                        data: bcvValues,
                        borderWidth: 2,
                        tension: 0.25,
                        pointRadius: 2,
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { display: true },
                    },
                    scales: {
                        y: { beginAtZero: false }
                    }
                }
            });
        }

        document.querySelectorAll('.js-edit-bcv').forEach((btn) => {
            btn.addEventListener('click', () => {
                const dateInput = document.getElementById('rate_date');
                const rateInput = document.getElementById('bcv_rate');
                if (dateInput) dateInput.value = btn.dataset.date || '';
                if (rateInput) {
                    rateInput.value = btn.dataset.rate || '';
                    rateInput.focus();
                    rateInput.select();
                }
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });
    </script>
@endif
@endsection
