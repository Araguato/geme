@extends('layouts.public')

@section('title', 'Pago Móvil · Pedido ' . $order->order_number)

@section('content')
<section class="hero">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="h3 fw-bold mb-1">Pago Móvil · {{ $order->order_number }}</h1>
                <p class="mb-0 text-white-50">
                    Cliente: {{ $order->customer_name }}
                    @if($bcvRate > 0)
                        · Tasa BCV vigente: <strong class="text-white">{{ number_format($bcvRate, 4, ',', '.') }} Bs/USD</strong>
                    @endif
                </p>
            </div>
            <a href="{{ route('public.pagomovil.lookup') }}" class="btn btn-outline-light btn-sm">
                <i class="bi bi-arrow-left"></i> Consultar otro pedido
            </a>
        </div>
    </div>
</section>

<section class="py-4 bg-light flex-grow-1">
    <div class="container">
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-4">
            {{-- Columna izquierda: Resumen de saldo + Datos Pago Móvil del comercio --}}
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">Resumen del pedido</div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Total del pedido</span>
                            <strong>$ {{ number_format((float) $order->total, 2) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Abonado verificado</span>
                            <strong class="text-success">$ {{ number_format($paid, 2) }}</strong>
                        </div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-baseline">
                            <span class="fw-semibold">Saldo pendiente</span>
                            <span class="fs-4 fw-bold text-primary">$ {{ number_format($balance, 2) }}</span>
                        </div>
                        @if($balanceBs > 0)
                            <div class="text-end text-success fw-semibold mt-1">
                                Monto exacto: Bs {{ number_format($balanceBs, 2, ',', '.') }}
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-semibold"><i class="bi bi-bank text-success"></i> Datos para tu Pago Móvil</span>
                        @if($configured)
                            <button type="button" class="btn btn-outline-success btn-sm py-0 px-2" id="copy-all-pm">
                                <i class="bi bi-clipboard"></i> Copiar todo
                            </button>
                        @endif
                    </div>
                    <div class="card-body">
                        @if($configured)
                            <div class="list-group list-group-flush small">
                                <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="text-muted">Banco receptor</div>
                                        <div class="fw-semibold">{{ $merchant['bank'] }} · {{ $merchant['bank_name'] }}</div>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 js-copy" data-copy="{{ $merchant['bank'] }}">Copiar</button>
                                </div>
                                <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="text-muted">RIF / Cédula</div>
                                        <div class="fw-semibold">{{ $merchant['document'] }}</div>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 js-copy" data-copy="{{ $merchant['document'] }}">Copiar</button>
                                </div>
                                <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="text-muted">Teléfono</div>
                                        <div class="fw-semibold">{{ $merchant['phone'] }}</div>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 js-copy" data-copy="{{ $merchant['phone'] }}">Copiar</button>
                                </div>
                                @if($balanceBs > 0)
                                    <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                        <div>
                                            <div class="text-muted">Monto exacto (Bs)</div>
                                            <div class="fw-bold text-success">{{ number_format($balanceBs, 2, ',', '.') }}</div>
                                        </div>
                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 js-copy" data-copy="{{ number_format($balanceBs, 2, ',', '') }}">Copiar</button>
                                    </div>
                                @endif
                            </div>
                        @else
                            <div class="alert alert-warning mb-0 small">
                                El comercio aún no ha configurado sus datos de Pago Móvil en el sistema. Consúltalos por WhatsApp antes de transferir.
                            </div>
                        @endif

                        @if($whatsappUrl)
                            <div class="mt-3">
                                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm w-100">
                                    <i class="bi bi-whatsapp"></i> ¿Dudas? Escribir por WhatsApp
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Columna derecha: Formulario de reporte + Historial de reportes --}}
            <div class="col-lg-7">
                @if($order->status === 'pending' && !$order->is_presupuesto && $balance > 0.005)
                    <div class="card border-0 shadow-sm mb-4">
                        <div class="card-header bg-white fw-semibold">
                            <i class="bi bi-check2-circle text-success"></i> Reportar Pago Móvil realizado
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('public.pagomovil.store', ['orderNumber' => $order->order_number]) }}" class="row g-3">
                                @csrf
                                <div class="d-none" aria-hidden="true">
                                    <input type="text" name="website" tabindex="-1" autocomplete="off">
                                </div>

                                <div class="col-md-6">
                                    <label for="payer_bank" class="form-label">Banco desde donde pagaste *</label>
                                    <select id="payer_bank" name="payer_bank" class="form-select" required>
                                        <option value="">Seleccione tu banco…</option>
                                        @foreach($banks as $code => $name)
                                            <option value="{{ $code }}" @selected(old('payer_bank') === $code)>{{ $code }} · {{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label for="payment_date" class="form-label">Fecha del Pago Móvil *</label>
                                    <input type="date" id="payment_date" name="payment_date" class="form-control"
                                           value="{{ old('payment_date', now()->toDateString()) }}"
                                           max="{{ now()->toDateString() }}" required>
                                </div>

                                <div class="col-md-6">
                                    <label for="payer_document" class="form-label">Cédula / RIF de quien pagó *</label>
                                    <input type="text" id="payer_document" name="payer_document" class="form-control text-uppercase"
                                           value="{{ old('payer_document', $order->customer_document) }}"
                                           placeholder="V12345678" required>
                                </div>

                                <div class="col-md-6">
                                    <label for="payer_phone" class="form-label">Teléfono desde donde pagó *</label>
                                    <input type="tel" id="payer_phone" name="payer_phone" class="form-control"
                                           value="{{ old('payer_phone', $order->customer_phone) }}"
                                           placeholder="0414 1234567" required>
                                </div>

                                <div class="col-md-6">
                                    <label for="reference" class="form-label">Número de referencia *</label>
                                    <input type="text" id="reference" name="reference" class="form-control" inputmode="numeric"
                                           value="{{ old('reference') }}"
                                           placeholder="Últimos 6 o más dígitos" required>
                                </div>

                                <div class="col-md-6">
                                    <label for="amount_bs" class="form-label">Monto pagado en Bs *</label>
                                    <input type="number" id="amount_bs" name="amount_bs" step="0.01" min="0.01" class="form-control"
                                           value="{{ old('amount_bs', $balanceBs > 0 ? number_format($balanceBs, 2, '.', '') : '') }}" required>
                                </div>

                                <div class="col-12">
                                    <label for="notes" class="form-label">Nota opcional</label>
                                    <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}"
                                           placeholder="Ej: Abono del 50 % o pago total">
                                </div>

                                <div class="col-12">
                                    <button type="submit" class="btn btn-success btn-lg w-100">
                                        <i class="bi bi-send-check"></i> Enviar comprobación de Pago Móvil
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @elseif($order->is_presupuesto)
                    <div class="alert alert-info">
                        Este número corresponde a un <strong>presupuesto</strong>. Espera a que el comercio lo confirme como pedido antes de realizar el pago.
                    </div>
                @elseif($balance <= 0.005)
                    <div class="alert alert-success">
                        <i class="bi bi-check-circle-fill"></i> ¡Tu pedido ya está pagado por completo! Gracias por tu compra.
                    </div>
                @else
                    <div class="alert alert-secondary">
                        Este pedido tiene estado <strong>{{ $order->status }}</strong> y ya no admite nuevos reportes de pago.
                    </div>
                @endif

                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-semibold">Reportes enviados para este pedido</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Banco / Ref.</th>
                                    <th class="text-end">Monto Bs</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($order->pagoMovilReports as $rep)
                                    @php
                                        [$badgeLabel, $badgeColor] = $rep->statusBadge();
                                    @endphp
                                    <tr>
                                        <td class="small">{{ $rep->payment_date?->format('d/m/Y') }}</td>
                                        <td>
                                            <div class="fw-semibold">{{ $rep->bankName() }}</div>
                                            <div class="small text-muted">Ref. {{ $rep->reference }}</div>
                                        </td>
                                        <td class="text-end fw-semibold">Bs {{ number_format($rep->amount_bs, 2, ',', '.') }}</td>
                                        <td>
                                            <span class="badge text-bg-{{ $badgeColor }}">{{ $badgeLabel }}</span>
                                            @if($rep->verifier_message)
                                                <div class="small text-muted mt-1">{{ $rep->verifier_message }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-3">Aún no has reportado pagos para este pedido.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
@php
    $copyAllSummary = 'Pago Móvil ' . ($merchant['holder'] ?: '') . "\n"
        . "Banco: {$merchant['bank']} ({$merchant['bank_name']})\n"
        . "RIF/CI: {$merchant['document']}\n"
        . "Teléfono: {$merchant['phone']}"
        . ($balanceBs > 0 ? "\nMonto: Bs " . number_format($balanceBs, 2, ',', '.') : '');
@endphp
<script>
    (function () {
        document.querySelectorAll('.js-copy').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const value = btn.dataset.copy || '';
                try {
                    await navigator.clipboard.writeText(value);
                    const prev = btn.textContent;
                    btn.textContent = 'Copiado';
                    setTimeout(() => { btn.textContent = prev; }, 1600);
                } catch (_) {
                    window.prompt('Copia este dato:', value);
                }
            });
        });

        document.getElementById('copy-all-pm')?.addEventListener('click', async function () {
            const summary = @json($copyAllSummary);
            try {
                await navigator.clipboard.writeText(summary);
                this.innerHTML = '<i class="bi bi-check2"></i> Copiado';
                setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard"></i> Copiar todo'; }, 1800);
            } catch (_) {
                window.prompt('Datos de Pago Móvil:', summary);
            }
        });
    })();
</script>
@endpush
