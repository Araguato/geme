@extends('layout')

@section('content')
<h1>Nueva categoría</h1>

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
<form action="{{ route('categories.store') }}" method="POST" class="mt-3" enctype="multipart/form-data">
    @csrf
    <div class="mb-3">
        <label class="form-label">Nombre</label>
        <input type="text" name="name" class="form-control" required>
    </div>
    <div class="mb-3">
        <label class="form-label">Descripción</label>
        <textarea name="description" class="form-control"></textarea>
    </div>
    <div class="mb-3">
        <label class="form-label">Área de preparación</label>
        <select name="prep_area" class="form-select">
            <option value="">Sin definir</option>
            <option value="cocina">Cocina</option>
            <option value="barra">Barra</option>
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label" for="warranty_months">Garantía por defecto (meses)</label>
        <input type="number" min="0" max="120" step="1" name="warranty_months" id="warranty_months" class="form-control" value="{{ old('warranty_months') }}" placeholder="Sin garantía">
        <div class="form-text">Se aplica a los productos de la categoría que no tengan una propia.</div>
    </div>
    <div class="mb-3">
        <label class="form-label">Imagen</label>
        <input type="file" name="image" class="form-control" accept="image/*">
        <div class="form-text">Opcional. Imagen para representar la categoría en el menú.</div>
    </div>
    <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" checked>
        <label class="form-check-label" for="is_active">Activa (disponible en TPV)</label>
    </div>
    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" name="show_in_catalog" id="show_in_catalog" value="1" checked>
        <label class="form-check-label" for="show_in_catalog">Visible en catálogo público, pedidos en línea y WhatsApp Business</label>
    </div>
    <button type="submit" class="btn btn-primary">Guardar</button>
    <a href="{{ route('categories.index') }}" class="btn btn-secondary">Cancelar</a>
</form>
@endsection
