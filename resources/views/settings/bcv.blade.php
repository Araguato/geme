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

<form action="{{ route('settings.bcv.update') }}" method="POST" class="mt-3" style="max-width: 440px;">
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
                                @endphp
                                <tr>
                                    <td>{{ $rowDate }}</td>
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
