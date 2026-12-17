@extends('layouts.public')

@php
    $businessName = trim((string) \App\Models\Setting::get('business_name', config('app.name'))) ?: 'GEME';
@endphp

@section('title', 'Hacer pedido - ' . $businessName)

@section('meta')
    <meta property="og:type" content="website">
    <meta property="og:title" content="Hacer pedido en línea - {{ $businessName }}">
    <meta property="og:description" content="Arma tu pedido o presupuesto sin registrarte. Te confirmamos disponibilidad y pago por WhatsApp.">
    <meta property="og:url" content="{{ url()->full() }}">
@endsection

@section('content')
<section class="hero">
    <div class="container text-center">
        <h1 class="display-5 fw-bold mb-2">Haz tu pedido</h1>
        <p class="lead mb-0">
            No necesitas registrarte. Te confirmamos disponibilidad, precio y anticipo por WhatsApp.
            @if(($bcvRate ?? 0) > 0)
                <br><small class="text-white-50">Tasa referencial BCV: {{ number_format($bcvRate, 4, ',', '.') }} Bs / USD</small>
            @endif
        </p>
    </div>
</section>

<section class="py-5 bg-light flex-grow-1">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <form method="GET" action="{{ route('public.order.index') }}" class="d-flex flex-wrap gap-2 flex-grow-1" style="max-width: 680px;">
                <select name="category_id" class="form-select" style="max-width: 220px;" onchange="this.form.submit()" aria-label="Categoría">
                    <option value="">Todas las categorías</option>
                    @foreach($categories ?? [] as $category)
                        <option value="{{ $category->id }}" @selected((string) ($categoryId ?? '') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                <input type="search" name="search" class="form-control flex-fill" placeholder="Buscar producto, SKU o código…" value="{{ $search }}">
                <button type="submit" class="btn btn-primary">Buscar</button>
                @if(($categoryId ?? '') || $search !== '')
                    <a href="{{ route('public.order.index') }}" class="btn btn-outline-secondary" title="Limpiar"><i class="bi bi-x-lg"></i></a>
                @endif
            </form>
            <a href="{{ route('public.cart') }}" class="btn btn-outline-dark">
                <i class="bi bi-cart3"></i> Ver pedido
                @php $count = count(session('cart', [])); @endphp
                @if($count > 0)<span class="badge bg-danger ms-1">{{ $count }}</span>@endif
            </a>
        </div>

        <div class="row g-4">
            @forelse($products as $product)
                @php
                    $img = $product->mainImage ?? $product->parent?->mainImage;
                    $detailId = $product->parent_product_id ?: $product->id;
                    $onOrderOnly = !$product->is_stock_tracked;
                    $inStock = !$product->is_stock_tracked || $product->is_prepared || (float) $product->stockItems->sum('quantity') > 0;
                @endphp
                <div class="col-md-4 col-sm-6">
                    <div class="card h-100 product-card border-0 shadow-sm">
                        <a href="{{ route('catalog.show', $detailId) }}" class="position-relative d-block text-decoration-none">
                            @if($img)
                                <img src="{{ asset('storage/' . $img->path) }}" class="card-img-top" alt="{{ $product->name }}" style="height: 180px; object-fit: cover;">
                            @else
                                <div class="card-img-top bg-secondary-subtle d-flex align-items-center justify-content-center" style="height: 180px;">
                                    <i class="bi bi-image text-secondary fs-1"></i>
                                </div>
                            @endif
                            <span class="position-absolute top-0 end-0 m-2 badge {{ $onOrderOnly ? 'bg-info text-dark' : ($inStock ? 'bg-success' : 'bg-secondary') }}">
                                {{ $onOrderOnly ? 'Bajo pedido' : ($inStock ? 'Disponible' : 'Agotado') }}
                            </span>
                        </a>
                        <div class="card-body d-flex flex-column">
                            @if($product->category)
                                <div class="small text-muted mb-1">{{ $product->category->name }}</div>
                            @endif
                            <h5 class="card-title h6">
                                <a href="{{ route('catalog.show', $detailId) }}" class="text-dark text-decoration-none">{{ $product->name }}</a>
                            </h5>
                            <p class="card-text small text-muted">{{ Str::limit($product->description, 80) }}</p>
                            <div class="mb-3">
                                <div class="fw-bold text-success">
                                    $ {{ number_format($product->price, 2) }}
                                    @if((float) $product->tax_rate > 0)<small class="text-muted fw-normal">+ IVA</small>@endif
                                </div>
                                @if(($bcvRate ?? 0) > 0)
                                    <div class="small text-muted">Ref. Bs {{ number_format((float) $product->price * $bcvRate, 2, ',', '.') }}</div>
                                @endif
                            </div>

                            <form action="{{ route('public.cart.add') }}" method="POST" class="d-flex gap-2 mt-auto">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">
                                <input type="number" name="quantity" value="1" min="0.001" max="999" step="any" class="form-control form-control-sm" style="width:90px" required aria-label="Cantidad" @disabled(!$inStock)>
                                <button type="submit" class="btn btn-success btn-sm flex-fill" @disabled(!$inStock)>
                                    <i class="bi bi-plus-lg"></i> {{ $inStock ? 'Agregar' : 'Agotado' }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <p class="text-muted">No hay productos disponibles en este momento.</p>
                </div>
            @endforelse
        </div>

        <div class="mt-4">
            {{ $products->links('pagination::bootstrap-5') }}
        </div>
    </div>
</section>
@endsection
