@extends('layouts.public')

@php
    $hasVariants = $product->variants->count() > 0;
    $displayPrice = $hasVariants ? (float) $product->variants->min('price') : (float) $product->price;
    $maxPrice = $hasVariants ? (float) $product->variants->max('price') : $displayPrice;
    $onOrderOnly = $hasVariants
        ? $product->variants->every(fn ($v) => !$v->is_stock_tracked)
        : !$product->is_stock_tracked;
    $inStock = $hasVariants
        ? $product->variants->contains(fn ($v) => !$v->is_stock_tracked || $v->is_prepared || (float) $v->stockItems->sum('quantity') > 0)
        : (!$product->is_stock_tracked || $product->is_prepared || (float) $product->stockItems->sum('quantity') > 0);

    $productUrl = route('catalog.show', $product);
    $rawLogo = trim((string) \App\Models\Setting::get('theme_logo_url', ''));
    $ogImage = $product->mainImage
        ? asset('storage/' . $product->mainImage->path)
        : ($product->images->first()
            ? asset('storage/' . $product->images->first()->path)
            : ($rawLogo !== '' ? (str_starts_with($rawLogo, 'http') ? $rawLogo : url($rawLogo)) : asset('logo-quorisk.jpg')));

    $priceLabel = ($hasVariants && $displayPrice !== $maxPrice)
        ? '$ ' . number_format($displayPrice, 2) . ' – $ ' . number_format($maxPrice, 2)
        : '$ ' . number_format($displayPrice, 2);
    $bsSnippet = ($bcvRate > 0 && $displayPrice > 0)
        ? ' (Ref. Bs ' . number_format($displayPrice * $bcvRate, 2, ',', '.') . ' BCV)'
        : '';
    $ogTitle = $product->name . ' · ' . $priceLabel . ' - ' . $businessName;
    $plainDesc = trim(preg_replace('/\s+/', ' ', strip_tags((string) $product->description)) ?? '');
    $ogDescription = ($plainDesc !== '' ? \Illuminate\Support\Str::limit($plainDesc, 160) : $product->name) . $bsSnippet;
@endphp

@section('title', $product->name . ' - ' . $businessName)

@section('meta')
    <meta name="description" content="{{ $ogDescription }}">
    <meta property="og:type" content="product">
    <meta property="og:site_name" content="{{ $businessName }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    <meta property="og:url" content="{{ $productUrl }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="product:price:amount" content="{{ number_format($displayPrice, 2, '.', '') }}">
    <meta property="product:price:currency" content="USD">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $ogDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
@endsection

@section('content')
<div class="bg-light py-4 flex-grow-1">
    <div class="container">
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('catalog.index') }}">Catálogo</a></li>
                @if($product->category)
                    <li class="breadcrumb-item">
                        <a href="{{ route('catalog.index', ['category_id' => $product->category->id]) }}">{{ $product->category->name }}</a>
                    </li>
                @endif
                <li class="breadcrumb-item active" aria-current="page">{{ $product->name }}</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-lg-9">
                <div class="card border-0 shadow-sm">
                    @if($product->mainImage || $product->images->isNotEmpty())
                        @php
                            $initialImg = $product->mainImage ? $product->mainImage->path : $product->images->first()->path;
                        @endphp
                        <img id="main-product-image" src="{{ asset('storage/' . $initialImg) }}" class="card-img-top bg-white" alt="{{ $product->name }}" style="max-height: 380px; object-fit: contain;">
                    @endif
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <h1 class="h3 card-title mb-1">{{ $product->name }}</h1>
                                @if($product->sku || $product->barcodes->first())
                                    <div class="small text-muted">
                                        @if($product->sku)
                                            SKU: {{ $product->sku }}
                                        @endif
                                        @if($product->sku && $product->barcodes->first() && $product->barcodes->first()->barcode !== $product->sku)
                                            ·
                                        @endif
                                        @if($product->barcodes->first() && $product->barcodes->first()->barcode !== $product->sku)
                                            Barcode: <span class="font-monospace">{{ $product->barcodes->first()->barcode }}</span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            <span class="badge fs-6 {{ $onOrderOnly ? 'bg-info text-dark' : ($inStock ? 'bg-success' : 'bg-secondary') }}">
                                {{ $onOrderOnly ? 'Disponible bajo pedido' : ($inStock ? 'Disponible' : 'Agotado') }}
                            </span>
                        </div>

                        <div class="mb-3">
                            <div class="h3 text-success mb-0">
                                {{ $priceLabel }}
                                @if(!$hasVariants && (float) $product->tax_rate > 0)
                                    <small class="fs-6 text-muted fw-normal">+ IVA</small>
                                @endif
                            </div>
                            @if($bcvRate > 0 && $displayPrice > 0)
                                <div class="text-muted small">
                                    Ref. <strong>Bs {{ number_format($displayPrice * $bcvRate, 2, ',', '.') }}</strong>
                                    @if($hasVariants && $displayPrice !== $maxPrice)
                                        – <strong>Bs {{ number_format($maxPrice * $bcvRate, 2, ',', '.') }}</strong>
                                    @endif
                                    (tasa BCV {{ number_format($bcvRate, 4, ',', '.') }})
                                </div>
                            @endif
                        </div>

                        <div class="d-flex flex-wrap gap-2 mb-3">
                            @if(!$hasVariants && (float) $product->price > 0 && $inStock)
                                <form action="{{ route('public.cart.add') }}" method="POST" class="d-flex gap-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                                    <input type="number" name="quantity" value="1" min="0.001" max="999" step="any" class="form-control" style="width:90px" aria-label="Cantidad">
                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-cart-plus"></i> Agregar al pedido
                                    </button>
                                </form>
                            @endif
                            @if($whatsapp)
                                <a class="btn btn-outline-success" target="_blank" rel="noopener"
                                   href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Hola, me interesa ' . $product->name . ' (' . $priceLabel . '): ' . $productUrl) }}">
                                    <i class="bi bi-whatsapp"></i> Preguntar por WhatsApp
                                </a>
                            @endif
                            <button type="button" class="btn btn-outline-secondary" id="copy-product-link">
                                <i class="bi bi-share"></i> Copiar enlace
                            </button>
                        </div>

                        @if($product->description)
                            <p class="card-text">{{ $product->description }}</p>
                        @endif
                        @if($product->description_zh)
                            <div class="border-start border-3 ps-3 mt-3">
                                <p class="text-body-secondary mb-1">Descripción en chino:</p>
                                <p class="card-text">{{ $product->description_zh }}</p>
                            </div>
                        @endif

                        @if($hasVariants)
                            <div class="mt-4">
                                <h2 class="h5">Variantes disponibles</h2>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle">
                                        <thead>
                                            <tr>
                                                <th>Variante</th>
                                                <th>SKU</th>
                                                <th>Disponibilidad</th>
                                                <th>Precio</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($product->variants as $variant)
                                                @php
                                                    $vOnOrder = !$variant->is_stock_tracked;
                                                    $vInStock = !$variant->is_stock_tracked || $variant->is_prepared || (float) $variant->stockItems->sum('quantity') > 0;
                                                @endphp
                                                <tr>
                                                    <td>
                                                        @forelse($variant->variant_attributes ?? [] as $attr => $val)
                                                            <span class="badge bg-secondary me-1">{{ $attr }}: {{ $val }}</span>
                                                        @empty
                                                            {{ $variant->name }}
                                                        @endforelse
                                                    </td>
                                                    <td class="small text-muted">{{ $variant->sku ?? '-' }}</td>
                                                    <td>
                                                        <span class="badge {{ $vOnOrder ? 'bg-info text-dark' : ($vInStock ? 'bg-success' : 'bg-secondary') }}">
                                                            {{ $vOnOrder ? 'Bajo pedido' : ($vInStock ? 'Disponible' : 'Agotado') }}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <div class="fw-semibold">$ {{ number_format($variant->price, 2) }}</div>
                                                        @if($bcvRate > 0 && (float) $variant->price > 0)
                                                            <div class="small text-muted">Bs {{ number_format((float) $variant->price * $bcvRate, 2, ',', '.') }}</div>
                                                        @endif
                                                    </td>
                                                    <td class="text-end">
                                                        @if((float) $variant->price > 0 && $vInStock)
                                                            <form action="{{ route('public.cart.add') }}" method="POST">
                                                                @csrf
                                                                <input type="hidden" name="product_id" value="{{ $variant->id }}">
                                                                <input type="hidden" name="quantity" value="1">
                                                                <button type="submit" class="btn btn-sm btn-success">Agregar</button>
                                                            </form>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif

                        @if($product->images->count() > 1)
                            <div class="row g-2 mt-3">
                                @foreach($product->images as $image)
                                    <div class="col-4 col-md-2">
                                        <img src="{{ asset('storage/' . $image->path) }}"
                                             class="img-thumbnail w-100 js-product-thumb"
                                             style="height: 80px; object-fit: cover; cursor: pointer;"
                                             alt="{{ $product->name }}">
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <hr class="my-4">

                        <div class="d-flex flex-column align-items-center">
                            <div id="qrcode" class="mb-2"></div>
                            <p class="text-center text-body-secondary small mb-3">Escanea este QR para compartir el producto</p>
                            <a href="{{ route('catalog.index') }}" class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left"></i> Volver al catálogo
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    new QRCode(document.getElementById('qrcode'), {
        text: @json($productUrl),
        width: 170,
        height: 170,
    });

    document.querySelectorAll('.js-product-thumb').forEach((thumb) => {
        thumb.addEventListener('click', () => {
            const main = document.getElementById('main-product-image');
            if (main) main.src = thumb.src;
        });
    });

    document.getElementById('copy-product-link')?.addEventListener('click', async function () {
        const url = @json($productUrl);
        try {
            await navigator.clipboard.writeText(url);
            this.innerHTML = '<i class="bi bi-check2"></i> Enlace copiado';
            setTimeout(() => { this.innerHTML = '<i class="bi bi-share"></i> Copiar enlace'; }, 2000);
        } catch (_) {
            window.prompt('Copia este enlace:', url);
        }
    });
</script>
@endpush
