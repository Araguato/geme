@extends('layout')

@section('content')
<div class="geme-panel">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-box-arrow-in-down"></i> Traspaso de catálogo</h1>
        <div class="text-muted small">Exporte o importe categorías y productos, con sus imágenes, en un solo archivo ZIP.</div>
    </div>
    <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Volver a productos</a>
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

@if($report)
    <div class="alert {{ empty($report['errores']) ? 'alert-success' : 'alert-warning' }}">
        <strong>{{ $report['simulacion'] ? 'Simulación (no se guardó nada)' : 'Importación terminada' }}</strong>
        <ul class="mb-0 mt-2">
            <li>Categorías: {{ $report['categorias_creadas'] }} nuevas, {{ $report['categorias_actualizadas'] }} actualizadas</li>
            <li>Productos: {{ $report['productos_creados'] }} nuevos, {{ $report['productos_actualizados'] }} actualizados</li>
            <li>Imágenes: {{ $report['imagenes'] }}</li>
        </ul>
        @if(!empty($report['errores']))
            <div class="mt-2"><strong>Filas con error (omitidas):</strong>
                <ul class="mb-0">@foreach(array_slice($report['errores'], 0, 50) as $e)<li>{{ $e }}</li>@endforeach</ul>
                @if(count($report['errores']) > 50)<div class="small">… y {{ count($report['errores']) - 50 }} más</div>@endif
            </div>
        @endif
        @if(!empty($report['avisos']))
            <div class="mt-2"><strong>Avisos:</strong>
                <ul class="mb-0">@foreach(array_slice(array_unique($report['avisos']), 0, 30) as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
    </div>
@endif

<div class="row g-3">
    <div class="col-lg-6" id="exportar">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Exportar</span>
                <span class="badge bg-light text-dark border">{{ $counts['categorias'] }} categorías · {{ $counts['productos'] }} productos</span>
            </div>
            <div class="card-body">
                @php
                    $hasPreselected = !empty($preselectedCategoryIds);
                @endphp
                <form method="GET" action="{{ route('catalog.export') }}" id="catalog-export-form">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Qué exportar</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="scope" id="scope_all" value="all" @checked(!$hasPreselected)>
                            <label class="form-check-label" for="scope_all">
                                Todas las categorías ({{ $counts['productos'] }} productos)
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="scope" id="scope_selected" value="selected" @checked($hasPreselected)>
                            <label class="form-check-label" for="scope_selected">
                                Seleccionar categorías específicas
                            </label>
                        </div>
                    </div>

                    <div id="category-picker-box" class="border rounded p-2 mb-3 bg-light {{ $hasPreselected ? '' : 'd-none' }}">
                        <div class="d-flex flex-wrap gap-1 align-items-center mb-2">
                            <input type="text" id="cat-filter-input" class="form-control form-control-sm" placeholder="Buscar categoría (ej. Tecno, Cables)..." style="max-width: 240px;">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="cat-select-all">Todas</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="cat-select-none">Ninguna</button>
                        </div>

                        @if(!empty($categoryGroups))
                            <div class="d-flex flex-wrap gap-1 align-items-center mb-2">
                                <span class="small text-muted me-1">Grupos:</span>
                                @foreach($categoryGroups as $groupName => $groupIds)
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm py-0 px-2 cat-group-btn"
                                            data-ids="{{ implode(',', $groupIds) }}"
                                            title="Seleccionar todas las categorías de {{ $groupName }}">
                                        + {{ $groupName }} ({{ count($groupIds) }})
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        <div id="cat-checkbox-list" class="bg-white border rounded p-2" style="max-height: 220px; overflow-y: auto;">
                            @forelse($categories as $cat)
                                <div class="form-check cat-item" data-name="{{ mb_strtolower($cat->name) }}">
                                    <input class="form-check-input export-cat-cb"
                                           type="checkbox"
                                           name="category_ids[]"
                                           value="{{ $cat->id }}"
                                           id="exp_cat_{{ $cat->id }}"
                                           data-count="{{ $cat->products_count }}"
                                           @checked(in_array($cat->id, $preselectedCategoryIds, true))>
                                    <label class="form-check-label small d-flex justify-content-between gap-2" for="exp_cat_{{ $cat->id }}">
                                        <span>{{ $cat->name }}</span>
                                        <span class="text-muted">({{ $cat->products_count }})</span>
                                    </label>
                                </div>
                            @empty
                                <div class="small text-muted">No hay categorías creadas.</div>
                            @endforelse

                            @if($uncategorizedCount > 0)
                                <div class="form-check cat-item border-top mt-1 pt-1" data-name="sin categoria">
                                    <input class="form-check-input export-uncat-cb"
                                           type="checkbox"
                                           name="include_uncategorized"
                                           value="1"
                                           id="exp_cat_uncat"
                                           data-count="{{ $uncategorizedCount }}">
                                    <label class="form-check-label small d-flex justify-content-between gap-2" for="exp_cat_uncat">
                                        <em>Sin categoría</em>
                                        <span class="text-muted">({{ $uncategorizedCount }})</span>
                                    </label>
                                </div>
                            @endif
                        </div>

                        <div class="small text-muted mt-1" id="cat-selection-summary">
                            Seleccionadas: 0 categorías · 0 productos
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Formato de archivo</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="format" id="fmt_zip" value="zip" checked @disabled(!$zipOk)>
                            <label class="form-check-label" for="fmt_zip">
                                Paquete completo (.zip) — categorías, productos e imágenes
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="format" id="fmt_csv" value="csv" @checked(!$zipOk)>
                            <label class="form-check-label" for="fmt_csv">
                                Solo productos (.csv sin comprimir) — listo para Excel, Sheets o IA
                            </label>
                        </div>
                    </div>

                    <div class="form-check mb-3" id="exp_images_wrap">
                        <input class="form-check-input" type="checkbox" name="images" value="1" id="exp_images" checked>
                        <label class="form-check-label" for="exp_images">Incluir imágenes en el ZIP</label>
                    </div>

                    <button type="submit" class="btn btn-primary" id="export-submit-btn">
                        <i class="bi bi-download"></i> <span id="export-btn-label">Descargar catálogo (.zip)</span>
                    </button>
                    @unless($zipOk)<div class="text-warning small mt-2">El servidor no tiene la extensión ZIP de PHP; solo está disponible la descarga en CSV.</div>@endunless
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-6" id="importar">
        <div class="card h-100">
            <div class="card-header">Importar</div>
            <div class="card-body">
                <form method="POST" action="{{ route('catalog.import') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="file">Archivo (.zip de GEME, o un .csv de productos sin imágenes)</label>
                        <input type="file" class="form-control" name="file" id="file" accept=".zip,.csv,.txt" required>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="dry_run" checked>
                        <label class="form-check-label" for="dry_run">Solo simular (revisar el resultado sin guardar)</label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="with_stock" value="1" id="with_stock">
                        <label class="form-check-label" for="with_stock">Importar también las existencias (ajusta el inventario)</label>
                    </div>
                    <button class="btn btn-outline-primary"><i class="bi bi-upload"></i> Importar</button>
                </form>
                <hr>
                <div class="small text-muted">
                    Los productos se reconocen por SKU (o categoría + nombre). Una celda vacía conserva el valor actual.
                    El ZIP exportado incluye un LEEME.txt con el formato de las columnas.
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-whatsapp text-success"></i> Publicar en WhatsApp Business / Instagram (Meta Catalog)</span>
        <a href="{{ route('catalog.index') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-box-arrow-up-right"></i> Ver catálogo público
        </a>
    </div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            GEME genera un feed CSV estándar compatible con <strong>Meta Commerce Manager</strong> (WhatsApp Business Catalog e Instagram Shopping) con tus productos vendibles, variantes, fotos, precios y disponibilidad actualizada.
        </p>

        @php
            $metaFeedUrl = route('catalog.feed.meta');
        @endphp
        <div class="mb-3">
            <label for="meta-feed-url" class="form-label fw-semibold small">Enlace del feed automático (USD):</label>
            <div class="input-group">
                <input type="text" id="meta-feed-url" class="form-control" value="{{ $metaFeedUrl }}" readonly>
                <button type="button" class="btn btn-outline-primary" id="copy-meta-feed-btn">
                    <i class="bi bi-clipboard"></i> Copiar enlace
                </button>
            </div>
            <div class="form-text">También disponible en bolívares a tasa BCV vigente añadiendo <code>?currency=VES</code> al enlace.</div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <a href="{{ route('catalog.feed.meta', ['download' => 1]) }}" class="btn btn-success btn-sm">
                <i class="bi bi-download"></i> Descargar CSV para Meta (USD)
            </a>
            <a href="{{ route('catalog.feed.meta', ['download' => 1, 'currency' => 'VES']) }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-download"></i> Descargar CSV para Meta (Bs · BCV)
            </a>
        </div>

        <details class="small text-muted">
            <summary class="fw-semibold" style="cursor: pointer;">Cómo conectarlo a WhatsApp Business en 4 pasos</summary>
            <ol class="mt-2 mb-0">
                <li>Abre <strong>Meta Commerce Manager</strong> y entra a tu catálogo (vinculado a tu cuenta de WhatsApp Business).</li>
                <li>Ve a <strong>Catálogo → Orígenes de datos → Agregar artículos → Lista de datos (Data feed)</strong>.</li>
                <li>Elige <strong>Usar una URL</strong>, pega el enlace de arriba y selecciona actualización automática diaria (o por hora).</li>
                <li>Guarda: Meta importará tus fotos, precios y enlaces directos a <code>/catalogo</code> para que los clientes puedan hacer pedidos en línea.</li>
            </ol>
        </details>
    </div>
</div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const scopeAll = document.getElementById('scope_all');
        const scopeSelected = document.getElementById('scope_selected');
        const pickerBox = document.getElementById('category-picker-box');
        const filterInput = document.getElementById('cat-filter-input');
        const selectAllBtn = document.getElementById('cat-select-all');
        const selectNoneBtn = document.getElementById('cat-select-none');
        const summaryEl = document.getElementById('cat-selection-summary');
        const catCheckboxes = Array.from(document.querySelectorAll('.export-cat-cb'));
        const uncatCheckbox = document.querySelector('.export-uncat-cb');
        const allCheckboxes = uncatCheckbox ? [...catCheckboxes, uncatCheckbox] : catCheckboxes;

        const fmtZip = document.getElementById('fmt_zip');
        const fmtCsv = document.getElementById('fmt_csv');
        const imagesWrap = document.getElementById('exp_images_wrap');
        const imagesInput = document.getElementById('exp_images');
        const btnLabel = document.getElementById('export-btn-label');
        const exportForm = document.getElementById('catalog-export-form');

        function updateSummary() {
            if (!summaryEl) return;
            let cats = 0;
            let prods = 0;
            allCheckboxes.forEach((cb) => {
                if (cb.checked) {
                    cats += 1;
                    prods += parseInt(cb.dataset.count || '0', 10);
                }
            });
            summaryEl.textContent = `Seleccionadas: ${cats} categoría${cats === 1 ? '' : 's'} · ${prods} producto${prods === 1 ? '' : 's'}`;
        }

        function syncScope() {
            const isSelected = Boolean(scopeSelected && scopeSelected.checked);
            if (pickerBox) pickerBox.classList.toggle('d-none', !isSelected);
            allCheckboxes.forEach((cb) => {
                cb.disabled = !isSelected;
            });
            updateSummary();
        }

        function syncFormat() {
            const isCsv = Boolean(fmtCsv && fmtCsv.checked);
            if (imagesWrap) imagesWrap.classList.toggle('d-none', isCsv);
            if (imagesInput) imagesInput.disabled = isCsv;
            if (btnLabel) {
                btnLabel.textContent = isCsv ? 'Descargar productos (.csv)' : 'Descargar catálogo (.zip)';
            }
        }

        scopeAll?.addEventListener('change', syncScope);
        scopeSelected?.addEventListener('change', syncScope);
        fmtZip?.addEventListener('change', syncFormat);
        fmtCsv?.addEventListener('change', syncFormat);
        allCheckboxes.forEach((cb) => cb.addEventListener('change', updateSummary));

        filterInput?.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            document.querySelectorAll('#cat-checkbox-list .cat-item').forEach((item) => {
                const name = item.dataset.name || '';
                item.classList.toggle('d-none', term !== '' && !name.includes(term));
            });
        });

        selectAllBtn?.addEventListener('click', function () {
            document.querySelectorAll('#cat-checkbox-list .cat-item:not(.d-none) input[type="checkbox"]').forEach((cb) => {
                cb.checked = true;
            });
            updateSummary();
        });

        selectNoneBtn?.addEventListener('click', function () {
            document.querySelectorAll('#cat-checkbox-list .cat-item:not(.d-none) input[type="checkbox"]').forEach((cb) => {
                cb.checked = false;
            });
            updateSummary();
        });

        document.querySelectorAll('.cat-group-btn').forEach((btn) => {
            btn.addEventListener('click', function () {
                const ids = new Set((this.dataset.ids || '').split(',').filter(Boolean));
                catCheckboxes.forEach((cb) => {
                    if (ids.has(cb.value)) cb.checked = true;
                });
                updateSummary();
            });
        });

        exportForm?.addEventListener('submit', function (e) {
            if (scopeSelected?.checked && !allCheckboxes.some((cb) => cb.checked)) {
                e.preventDefault();
                alert('Selecciona al menos una categoría para exportar, o elige "Todas las categorías".');
            }
        });

        syncScope();
        syncFormat();
    })();

    document.getElementById('copy-meta-feed-btn')?.addEventListener('click', async function () {
        const input = document.getElementById('meta-feed-url');
        if (!input) return;
        try {
            await navigator.clipboard.writeText(input.value);
            this.innerHTML = '<i class="bi bi-check2"></i> Copiado';
            setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard"></i> Copiar enlace'; }, 2000);
        } catch (_) {
            input.select();
            document.execCommand('copy');
        }
    });
</script>
@endpush
