@extends('layout')

@section('content')
<div class="geme-panel">
@php
    $money = fn ($v) => '$ ' . number_format((float) $v, 2, ',', '.');
    $segment = $filters['segmento'] ?? null;
    $activeGroupId = isset($filters['group_id']) ? (int) $filters['group_id'] : null;
    $firstName = fn ($name) => trim(explode(' ', trim((string) $name))[0] ?? '');
    $waLink = function ($c) use ($message, $firstName) {
        $num = \App\Services\CustomerInsightsService::whatsappNumber($c['phone']);
        if (!$num || !$c['opt_in'] || trim($message) === '') return null;
        return 'https://wa.me/' . $num . '?text=' . rawurlencode(str_replace('{nombre}', $firstName($c['name']), $message));
    };
    $importOpen = $errors->has('file') || $errors->has('contacts_text') || $errors->has('new_group_name');
    $groupsOpen = $errors->has('name') || $errors->has('color');
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-megaphone"></i> Marketing</h1>
        <div class="text-muted small">Conoce a tus clientes, agrúpalos e impulsa campañas de WhatsApp con productos de tu catálogo.</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#importContactsPanel" aria-expanded="{{ $importOpen ? 'true' : 'false' }}">
            <i class="bi bi-person-lines-fill"></i> Importar contactos
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#groupsPanel" aria-expanded="{{ $groupsOpen ? 'true' : 'false' }}">
            <i class="bi bi-tags"></i> Grupos ({{ $groups->count() }})
        </button>
        <a href="{{ route('parties.create', ['type' => 'customer']) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-person-plus"></i> Nuevo cliente</a>
    </div>
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $e)
                <li>{{ $e }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if($importReport)
    <div class="alert alert-info">
        <strong>Importación de contactos completada:</strong>
        {{ $importReport['creados'] }} nuevos · {{ $importReport['actualizados'] }} actualizados · {{ $importReport['omitidos'] }} omitidos
        @if(($importReport['grupos_creados'] ?? 0) > 0)
            · {{ $importReport['grupos_creados'] }} grupos nuevos
        @endif
        @if(!empty($importReport['avisos']))
            <ul class="mb-0 mt-1 small">
                @foreach($importReport['avisos'] as $aviso)
                    <li>{{ $aviso }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

{{-- Panel desplegable: Importar contactos (.vcf / .csv / pegado rápido) --}}
<div class="collapse {{ $importOpen ? 'show' : '' }} mb-3" id="importContactsPanel">
    <div class="card border-primary">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-person-lines-fill"></i> Importar contactos (WhatsApp / Google Contacts / Excel)</span>
            <button type="button" class="btn-close btn-sm" data-bs-toggle="collapse" data-bs-target="#importContactsPanel" aria-label="Cerrar"></button>
        </div>
        <form method="POST" action="{{ route('marketing.import') }}" enctype="multipart/form-data" class="card-body">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="import_file">Opción 1: Subir archivo <code>.vcf</code> (vCard) o <code>.csv</code></label>
                    <input type="file" name="file" id="import_file" class="form-control form-control-sm" accept=".vcf,.csv,.txt">
                    <div class="form-text">
                        Desde tu celular o Google Contacts exporta tus contactos como <strong>.vcf</strong> o <strong>.csv</strong> (columnas opcionales: <code>nombre;telefono;correo;grupo</code>). Los duplicados por teléfono se fusionan sin duplicar clientes.
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="contacts_text">Opción 2: Pegado rápido (uno por línea)</label>
                    <textarea name="contacts_text" id="contacts_text" rows="3" class="form-control form-control-sm"
                              placeholder="María Pérez, 04141234567&#10;Carlos Gómez; 04128450418; Clientes Tecno">{{ old('contacts_text') }}</textarea>
                    <div class="form-text">Acepta <code>Nombre, Teléfono</code> o <code>Nombre; Teléfono; Grupo</code>.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Asignar a grupo(s) existente(s)</label>
                    @if($groups->isNotEmpty())
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($groups as $g)
                                <label class="form-check form-check-inline small border rounded px-2 py-1 mb-0">
                                    <input class="form-check-input" type="checkbox" name="group_ids[]" value="{{ $g->id }}">
                                    <span class="badge bg-{{ $g->color }}">{{ $g->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    @else
                        <div class="small text-muted">Aún no hay grupos creados; puedes crear uno a la derecha.</div>
                    @endif
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="new_group_name">O crear grupo nuevo al importar (opcional)</label>
                    <input type="text" name="new_group_name" id="new_group_name" class="form-control form-control-sm" maxlength="80"
                           value="{{ old('new_group_name') }}" placeholder="Ej. Contactos WhatsApp, Clientes Tecno, Mayoristas">
                </div>
                <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="opt_in" value="1" id="import_opt_in" @checked(old('opt_in'))>
                        <label class="form-check-label small" for="import_opt_in">
                            Marcar estos contactos como que <strong>aceptan promociones por WhatsApp</strong>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> Importar contactos</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Panel desplegable: Gestionar grupos de clientes --}}
<div class="collapse {{ $groupsOpen ? 'show' : '' }} mb-3" id="groupsPanel">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-tags"></i> Grupos de clientes</span>
            <button type="button" class="btn-close btn-sm" data-bs-toggle="collapse" data-bs-target="#groupsPanel" aria-label="Cerrar"></button>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('marketing.groups.store') }}" class="row g-2 align-items-end mb-3">
                @csrf
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="group_name">Nombre del grupo *</label>
                    <input type="text" name="name" id="group_name" class="form-control form-control-sm" maxlength="80"
                           value="{{ old('name') }}" placeholder="Ej. Clientes Tecno, VIP, Mayoristas" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1" for="group_color">Color</label>
                    <select name="color" id="group_color" class="form-select form-select-sm">
                        @foreach($groupColors as $ckey => $clabel)
                            <option value="{{ $ckey }}" @selected(old('color', 'primary') === $ckey)>{{ $clabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="group_desc">Descripción (opcional)</label>
                    <input type="text" name="description" id="group_desc" class="form-control form-control-sm" maxlength="255"
                           value="{{ old('description') }}" placeholder="Ej. Interesados en audífonos y accesorios">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg"></i> Crear grupo</button>
                </div>
            </form>

            @if($groups->isNotEmpty())
                <div class="d-flex flex-wrap gap-2">
                    @foreach($groups as $g)
                        <div class="d-inline-flex align-items-center gap-1 border rounded px-2 py-1 small">
                            <span class="badge bg-{{ $g->color }}">{{ $g->name }}</span>
                            <span class="text-muted">({{ $g->parties_count }})</span>
                            <form method="POST" action="{{ route('marketing.groups.destroy', $g) }}" class="d-inline"
                                  onsubmit="return confirm('¿Eliminar el grupo «{{ $g->name }}»? Los clientes no se borran.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-link btn-sm text-danger p-0 ms-1" title="Eliminar grupo"><i class="bi bi-x-lg"></i></button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="small text-muted">Todavía no has creado ningún grupo. Crea uno arriba para segmentar tus campañas de WhatsApp.</div>
            @endif
        </div>
    </div>
</div>

{{-- KPIs --}}
<div class="row g-2 mb-3">
    <div class="col-6 col-lg-3"><div class="card card-body py-2 h-100">
        <div class="text-muted small">Clientes registrados</div>
        <div class="fs-4 fw-bold">{{ $totals['customers'] }}</div>
        <div class="small text-muted">{{ $totals['buyers'] }} con compras</div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="card card-body py-2 h-100">
        <div class="text-muted small">Aceptan promociones</div>
        <div class="fs-4 fw-bold">{{ $totals['opt_in'] }}</div>
        <div class="small text-muted">{{ $totals['customers'] ? number_format($totals['opt_in'] / $totals['customers'] * 100, 0) : 0 }} % de los clientes</div>
    </div></div>
    <div class="col-12 col-lg-6"><div class="card card-body py-2 h-100 {{ $identified['pct_orders'] < 30 ? 'border-warning' : '' }}">
        <div class="text-muted small">Ventas con cliente identificado (90 días)</div>
        <div class="d-flex align-items-center gap-2">
            <div class="fs-4 fw-bold">{{ number_format($identified['pct_orders'], 0) }} %</div>
            <div class="progress flex-grow-1" style="height: 8px;"><div class="progress-bar" style="width: {{ $identified['pct_orders'] }}%"></div></div>
        </div>
        <div class="small text-muted">{{ $identified['identified'] }} de {{ $identified['orders'] }} tickets.
            @if($identified['pct_orders'] < 30)
                <span class="text-warning"><i class="bi bi-lightbulb"></i> Pide el cliente en el TPV para que Marketing tenga datos.</span>
            @endif
        </div>
    </div></div>
</div>

{{-- Segmentos automáticos --}}
<div class="row g-2 mb-3">
    @foreach($segments as $key => $s)
        <div class="col-6 col-md-4 col-xl-2">
            <a href="{{ route('marketing.index', array_filter(['segmento' => $segment === $key ? null : $key, 'group_id' => $activeGroupId, 'category_id' => $filters['category_id'] ?? null, 'mensaje' => $message ?: null])) }}"
               class="card card-body py-2 h-100 text-decoration-none {{ $segment === $key ? 'border-primary border-2' : '' }}" title="{{ $s['help'] }}" style="color: inherit;">
                <div class="small"><i class="bi {{ $s['icon'] }}"></i> {{ $s['label'] }}</div>
                <div class="fs-4 fw-bold">{{ $segmentCounts[$key] }}</div>
                <div class="small text-muted" style="font-size: .72rem;">{{ $s['help'] }}</div>
            </a>
        </div>
    @endforeach
</div>

{{-- Acceso rápido por Grupos --}}
@if($groups->isNotEmpty())
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="small text-muted fw-semibold"><i class="bi bi-tags"></i> Grupos:</span>
        <a href="{{ route('marketing.index', array_filter(['segmento' => $segment, 'category_id' => $filters['category_id'] ?? null, 'mensaje' => $message ?: null])) }}"
           class="btn btn-sm {{ !$activeGroupId ? 'btn-dark' : 'btn-outline-secondary' }}">Todos</a>
        @foreach($groups as $g)
            <a href="{{ route('marketing.index', array_filter(['group_id' => $activeGroupId === $g->id ? null : $g->id, 'segmento' => $segment, 'category_id' => $filters['category_id'] ?? null, 'mensaje' => $message ?: null])) }}"
               class="btn btn-sm {{ $activeGroupId === $g->id ? 'btn-' . $g->color : 'btn-outline-' . $g->color }}">
                {{ $g->name }} <span class="badge bg-light text-dark ms-1">{{ $g->parties_count }}</span>
            </a>
        @endforeach
    </div>
@endif

{{-- Filtros y constructor de campaña --}}
<form method="GET" action="{{ route('marketing.index') }}" class="card mb-3" id="marketingFilterForm">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small mb-1">Segmento</label>
                <select name="segmento" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach($segments as $key => $s)
                        <option value="{{ $key }}" @selected($segment === $key)>{{ $s['label'] }} ({{ $segmentCounts[$key] }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Grupo</label>
                <select name="group_id" class="form-select form-select-sm">
                    <option value="">Cualquier grupo</option>
                    @foreach($groups as $g)
                        <option value="{{ $g->id }}" @selected($activeGroupId === $g->id)>{{ $g->name }} ({{ $g->parties_count }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Compró la categoría (90 días)</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">Cualquiera</option>
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}" @selected(($filters['category_id'] ?? null) == $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Buscar</label>
                <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Nombre, documento, teléfono…">
            </div>
            <div class="col-md-2">
                <div class="form-check mb-1">
                    <input class="form-check-input" type="checkbox" name="con_consentimiento" value="1" id="conConsentimiento" @checked(!empty($filters['con_consentimiento']))>
                    <label class="form-check-label small" for="conConsentimiento">Con permiso</label>
                </div>
                <button class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel"></i> Filtrar</button>
            </div>
        </div>

        <hr>

        {{-- Selector de productos del catálogo para armar el mensaje de WhatsApp --}}
        <div class="mb-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="collapse" data-bs-target="#productPickerPanel" aria-expanded="false">
                <i class="bi bi-box-seam"></i> Elegir productos del catálogo para la campaña
                <span class="badge bg-success ms-1 d-none" id="selectedProductsBadge">0</span>
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="insertCatalogLinkBtn">
                <i class="bi bi-shop"></i> Añadir enlace del catálogo completo
            </button>
        </div>

        <div class="collapse mb-3" id="productPickerPanel">
            <div class="border rounded p-2 bg-body-tertiary">
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <select id="pickerCategoryFilter" class="form-select form-select-sm">
                            <option value="">Todas las categorías</option>
                            @foreach($categories as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <input type="text" id="pickerSearchInput" class="form-control form-control-sm" placeholder="Buscar producto por nombre o SKU…">
                    </div>
                    <div class="col-md-3 d-flex gap-1">
                        <button type="button" class="btn btn-success btn-sm flex-grow-1" id="insertSelectedProductsBtn">
                            <i class="bi bi-plus-circle"></i> Insertar en mensaje
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="clearSelectedProductsBtn" title="Limpiar selección">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>
                <div id="pickerProductList" class="border rounded bg-body p-2" style="max-height: 220px; overflow-y: auto;"></div>
                <div class="form-text mt-1">
                    Al insertar 1 producto, WhatsApp mostrará automáticamente su tarjeta con foto y precio al enviarlo.
                </div>
            </div>
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-lg-8">
                <label class="form-label small mb-1" for="campaignMessage"><i class="bi bi-whatsapp"></i> Mensaje de campaña (opcional). Usa <code>{nombre}</code> para personalizarlo.</label>
                <textarea name="mensaje" id="campaignMessage" rows="4" class="form-control form-control-sm" maxlength="2000"
                          placeholder="Hola {nombre}, esta semana tenemos novedades disponibles. ¡Escríbenos para apartar el tuyo!">{{ $message }}</textarea>
            </div>
            <div class="col-lg-4 d-grid gap-2">
                <button class="btn btn-success btn-sm"><i class="bi bi-whatsapp"></i> Preparar enlaces de WhatsApp</button>
                <button type="button" class="btn btn-outline-primary btn-sm" id="copyBroadcastMessageBtn">
                    <i class="bi bi-clipboard"></i> Copiar para Lista de Difusión / Canal
                </button>
                <a href="{{ route('marketing.export', array_filter($filters)) }}" class="btn btn-outline-success btn-sm"><i class="bi bi-filetype-csv"></i> Exportar lista ({{ $filteredOptIn }} con consentimiento)</a>
            </div>
        </div>
        <div class="form-text">
            Los enlaces y la exportación solo incluyen a clientes que <strong>aceptaron recibir promociones</strong>.
            El mensaje se abre en tu WhatsApp; GEME no envía nada por su cuenta. Cada exportación queda registrada.
        </div>
    </div>
</form>

{{-- Lista de clientes + acciones en lote --}}
<form method="POST" action="{{ route('marketing.customers.bulk') }}" id="bulkCustomersForm">
    @csrf
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span>{{ $segment ? $segments[$segment]['label'] : 'Clientes' }}</span>
                <span class="small text-muted fw-normal ms-2">{{ $filteredCount }} clientes · {{ $filteredOptIn }} con consentimiento</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-1">
                <select name="action" id="bulkActionSelect" class="form-select form-select-sm" style="width: auto;">
                    <option value="">Acción en lote…</option>
                    <option value="attach_group">Añadir al grupo…</option>
                    <option value="detach_group">Quitar del grupo…</option>
                    <option value="grant_opt_in">Marcar que aceptan promociones</option>
                    <option value="revoke_opt_in">Retirar consentimiento</option>
                </select>
                <select name="group_id" id="bulkGroupSelect" class="form-select form-select-sm d-none" style="width: auto;">
                    <option value="">Elegir grupo…</option>
                    @foreach($groups as $g)
                        <option value="{{ $g->id }}">{{ $g->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-outline-primary btn-sm" id="bulkApplyBtn" disabled>Aplicar (<span id="bulkSelectedCount">0</span>)</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 30px;"><input type="checkbox" class="form-check-input" id="selectAllCustomers" aria-label="Seleccionar todos"></th>
                        <th>Cliente</th>
                        <th>Grupos y segmentos</th>
                        <th class="text-end">Compras</th>
                        <th class="text-end">Total neto</th>
                        <th class="text-end">Ticket medio</th>
                        <th>Última compra</th>
                        <th>Categoría favorita</th>
                        <th class="text-center">Promociones</th>
                        @if(trim($message) !== '')<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($customers as $c)
                        <tr>
                            <td>
                                <input type="checkbox" class="form-check-input js-party-check" name="party_ids[]" value="{{ $c['id'] }}" aria-label="Seleccionar {{ $c['name'] }}">
                            </td>
                            <td>
                                <a href="{{ route('marketing.customers.show', $c['id']) }}">{{ $c['name'] }}</a>
                                <div class="small text-muted">{{ $c['phone'] ?: ($c['email'] ?: $c['document']) }}</div>
                            </td>
                            <td>
                                @foreach($c['groups'] ?? [] as $g)
                                    <span class="badge bg-{{ $g['color'] }} fw-normal"><i class="bi bi-tag-fill"></i> {{ $g['name'] }}</span>
                                @endforeach
                                @foreach($c['segments'] as $s)
                                    <span class="badge rounded-pill bg-secondary bg-opacity-50 fw-normal" title="{{ $segments[$s]['help'] }}"><i class="bi {{ $segments[$s]['icon'] }}"></i> {{ $segments[$s]['label'] }}</span>
                                @endforeach
                            </td>
                            <td class="text-end">{{ $c['orders'] }}</td>
                            <td class="text-end">{{ $money($c['net']) }}</td>
                            <td class="text-end">{{ $c['orders'] ? $money($c['avg_ticket']) : '—' }}</td>
                            <td class="small">
                                @if($c['last_at'])
                                    {{ $c['last_at']->format('d/m/Y') }}
                                    <div class="text-muted">hace {{ $c['days_since'] }} {{ $c['days_since'] === 1 ? 'día' : 'días' }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="small">{{ $c['favorite_category'] ?? '—' }}</td>
                            <td class="text-center">
                                @if($c['opt_in'])
                                    <span class="badge bg-success" title="Acepta promociones desde {{ $c['opt_in_at']?->format('d/m/Y') }}"><i class="bi bi-check"></i> Sí</span>
                                @else
                                    <span class="badge bg-secondary bg-opacity-50" title="Sin consentimiento">No</span>
                                @endif
                            </td>
                            @if(trim($message) !== '')
                                <td class="text-end">
                                    @if($link = $waLink($c))
                                        <a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-success btn-sm py-0"><i class="bi bi-whatsapp"></i> Enviar</a>
                                    @elseif(!$c['opt_in'])
                                        <span class="small text-muted">Sin consentimiento</span>
                                    @else
                                        <span class="small text-muted">Sin teléfono</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-muted">No hay clientes con estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
            <div class="card-footer">{{ $customers->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
</form>
</div>
@endsection

@push('scripts')
@php
    $pickerPayload = [
        'products' => $catalogProducts,
        'bcvRate' => $bcvRate,
        'catalogUrl' => $catalogUrl,
        'businessName' => $businessName,
    ];
@endphp
<script>
(function () {
    const data = @json($pickerPayload);
    const products = data.products || [];
    const bcvRate = Number(data.bcvRate || 0);
    const catalogUrl = data.catalogUrl || '';
    const businessName = data.businessName || 'nuestra tienda';

    const selectedIds = new Set();
    const listEl = document.getElementById('pickerProductList');
    const catFilterEl = document.getElementById('pickerCategoryFilter');
    const searchEl = document.getElementById('pickerSearchInput');
    const badgeEl = document.getElementById('selectedProductsBadge');
    const msgEl = document.getElementById('campaignMessage');

    function fmtNum(n) {
        return Number(n).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function updateBadge() {
        if (!badgeEl) return;
        badgeEl.textContent = String(selectedIds.size);
        badgeEl.classList.toggle('d-none', selectedIds.size === 0);
    }

    function renderPicker() {
        if (!listEl) return;
        const catId = catFilterEl ? String(catFilterEl.value) : '';
        const q = searchEl ? searchEl.value.trim().toLowerCase() : '';

        const matches = products.filter(p => {
            if (catId && String(p.category_id) !== catId) return false;
            if (q && !(p.name.toLowerCase().includes(q) || (p.sku && p.sku.toLowerCase().includes(q)))) return false;
            return true;
        });

        const visible = matches.slice(0, 80);
        if (visible.length === 0) {
            listEl.innerHTML = '<div class="small text-muted">No se encontraron productos públicos con ese filtro.</div>';
            return;
        }

        const frag = document.createDocumentFragment();
        visible.forEach(p => {
            const label = document.createElement('label');
            label.className = 'd-flex align-items-center justify-content-between gap-2 py-1 border-bottom small mb-0';
            label.style.cursor = 'pointer';

            const left = document.createElement('span');
            left.className = 'd-flex align-items-center gap-2';
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.className = 'form-check-input mt-0';
            cb.checked = selectedIds.has(p.id);
            cb.addEventListener('change', () => {
                if (cb.checked) selectedIds.add(p.id);
                else selectedIds.delete(p.id);
                updateBadge();
            });
            const title = document.createElement('span');
            title.textContent = (p.sku ? '[' + p.sku + '] ' : '') + p.name;
            const cat = document.createElement('span');
            cat.className = 'text-muted';
            cat.textContent = '· ' + p.category;

            left.appendChild(cb);
            left.appendChild(title);
            left.appendChild(cat);

            const price = document.createElement('span');
            price.className = 'fw-semibold text-success text-nowrap';
            price.textContent = '$ ' + fmtNum(p.final_price);

            label.appendChild(left);
            label.appendChild(price);
            frag.appendChild(label);
        });

        listEl.innerHTML = '';
        listEl.appendChild(frag);
        if (matches.length > visible.length) {
            const more = document.createElement('div');
            more.className = 'small text-muted pt-1';
            more.textContent = 'Mostrando ' + visible.length + ' de ' + matches.length + ' productos. Filtra por categoría o busca por nombre para acotar.';
            listEl.appendChild(more);
        }
    }

    catFilterEl?.addEventListener('change', renderPicker);
    searchEl?.addEventListener('input', renderPicker);
    renderPicker();

    document.getElementById('clearSelectedProductsBtn')?.addEventListener('click', () => {
        selectedIds.clear();
        updateBadge();
        renderPicker();
    });

    document.getElementById('insertSelectedProductsBtn')?.addEventListener('click', () => {
        if (!msgEl || selectedIds.size === 0) return;
        const chosen = products.filter(p => selectedIds.has(p.id));
        const lines = [];
        if (msgEl.value.trim() === '') {
            lines.push('Hola {nombre}, mira estas opciones disponibles en ' + businessName + ':');
            lines.push('');
        } else {
            lines.push(msgEl.value.trim());
            lines.push('');
        }
        chosen.forEach(p => {
            const bsPart = bcvRate > 0 ? ' (Ref. Bs ' + fmtNum(p.final_price * bcvRate) + ')' : '';
            lines.push('• ' + p.name + ' — $ ' + fmtNum(p.final_price) + bsPart);
            lines.push('  ' + p.url);
        });
        msgEl.value = lines.join('\n').slice(0, 2000);
        msgEl.focus();
    });

    document.getElementById('insertCatalogLinkBtn')?.addEventListener('click', () => {
        if (!msgEl || !catalogUrl) return;
        const prefix = msgEl.value.trim() === '' ? 'Hola {nombre}, revisa nuestro catálogo actualizado aquí:\n' : msgEl.value.trim() + '\n\nCatálogo completo: ';
        msgEl.value = (prefix + catalogUrl).slice(0, 2000);
        msgEl.focus();
    });

    document.getElementById('copyBroadcastMessageBtn')?.addEventListener('click', async function () {
        if (!msgEl) return;
        let text = msgEl.value.trim();
        if (!text) return;
        // Para Listas de Difusión o Canales, limpiar el marcador {nombre}
        text = text.replace(/Hola\s*\{nombre\}\s*,?\s*/gi, '¡Hola! ').replace(/\{nombre\}/gi, '').replace(/\s{2,}/g, ' ').trim();
        try {
            await navigator.clipboard.writeText(text);
        } catch (_) {
            const tmp = document.createElement('textarea');
            tmp.value = text;
            document.body.appendChild(tmp);
            tmp.select();
            document.execCommand('copy');
            document.body.removeChild(tmp);
        }
        const orig = this.innerHTML;
        this.innerHTML = '<i class="bi bi-check2"></i> Texto copiado';
        setTimeout(() => { this.innerHTML = orig; }, 2000);
    });

    // Selección en lote en la tabla de clientes
    const selectAll = document.getElementById('selectAllCustomers');
    const checks = Array.from(document.querySelectorAll('.js-party-check'));
    const bulkAction = document.getElementById('bulkActionSelect');
    const bulkGroup = document.getElementById('bulkGroupSelect');
    const bulkBtn = document.getElementById('bulkApplyBtn');
    const bulkCount = document.getElementById('bulkSelectedCount');

    function syncBulkUi() {
        const count = checks.filter(c => c.checked).length;
        if (bulkCount) bulkCount.textContent = String(count);
        const actionVal = bulkAction ? bulkAction.value : '';
        const needsGroup = actionVal === 'attach_group' || actionVal === 'detach_group';
        if (bulkGroup) bulkGroup.classList.toggle('d-none', !needsGroup);
        if (bulkBtn) {
            bulkBtn.disabled = count === 0 || !actionVal || (needsGroup && (!bulkGroup || !bulkGroup.value));
        }
    }

    selectAll?.addEventListener('change', () => {
        checks.forEach(c => { c.checked = selectAll.checked; });
        syncBulkUi();
    });
    checks.forEach(c => c.addEventListener('change', syncBulkUi));
    bulkAction?.addEventListener('change', syncBulkUi);
    bulkGroup?.addEventListener('change', syncBulkUi);
    syncBulkUi();
})();
</script>
@endpush
