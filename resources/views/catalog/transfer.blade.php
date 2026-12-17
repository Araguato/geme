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
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Exportar</div>
            <div class="card-body">
                <p>{{ $counts['categorias'] }} categorías y {{ $counts['productos'] }} productos.</p>
                <form method="GET" action="{{ route('catalog.export') }}">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="images" value="1" id="exp_images" checked>
                        <label class="form-check-label" for="exp_images">Incluir imágenes</label>
                    </div>
                    <button class="btn btn-primary" @disabled(!$zipOk)><i class="bi bi-download"></i> Descargar catálogo (.zip)</button>
                    @unless($zipOk)<div class="text-danger small mt-2">El servidor no tiene la extensión ZIP de PHP.</div>@endunless
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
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
