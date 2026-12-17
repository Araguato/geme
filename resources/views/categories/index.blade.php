@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3" id="categoriesHeader">
    <h1 id="categoriesTitle">Categorías</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('catalog.index') }}" target="_blank" rel="noopener" class="btn btn-outline-success">
            <i class="bi bi-shop"></i> Ver catálogo público
        </a>
        <a href="{{ route('categories.create') }}" class="btn btn-primary" id="categoriesCreateBtn">Nueva categoría</a>
    </div>
</div>
@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
<table class="table table-striped align-middle" id="categoriesTable">
    <thead>
    <tr>
        <th>Imagen</th>
        <th>Nombre</th>
        <th>Descripción</th>
        <th>Activa (TPV)</th>
        <th>En catálogo web</th>
        <th>Acciones</th>
    </tr>
    </thead>
    <tbody>
    @foreach($categories as $category)
        <tr>
            <td>
                @if($category->image_path)
                    <img src="{{ asset('storage/' . $category->image_path) }}" alt="{{ $category->image_path }}" style="max-height: 50px;">
                @else
                    -
                @endif
            </td>
            <td>{{ $category->name }}</td>
            <td>{{ $category->description }}</td>
            <td>{{ $category->is_active ? 'Sí' : 'No' }}</td>
            <td>
                <form action="{{ route('categories.toggle-catalog', $category) }}" method="POST" class="d-inline">
                    @csrf
                    @method('PATCH')
                    @if($category->is_active && ($category->show_in_catalog ?? true))
                        <button type="submit" class="btn btn-sm btn-success" title="Clic para ocultar esta categoría y sus productos del catálogo público">
                            <i class="bi bi-eye"></i> Visible
                        </button>
                    @else
                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Clic para mostrar esta categoría en el catálogo público" @disabled(!$category->is_active)>
                            <i class="bi bi-eye-slash"></i> {{ $category->is_active ? 'Oculta' : 'Inactiva' }}
                        </button>
                    @endif
                </form>
            </td>
            <td>
                <a href="{{ route('categories.edit', $category) }}" class="btn btn-sm btn-secondary">Editar</a>
                <form action="{{ route('categories.destroy', $category) }}" method="POST" style="display:inline-block" onsubmit="return confirm('¿Eliminar categoría?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-sm btn-danger" type="submit">Eliminar</button>
                </form>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>

<script>
    window.GEME_TOUR_STEPS = [
        {
            intro: 'Aquí administras las categorías del catálogo.'
        },
        {
            element: '#categoriesCreateBtn',
            intro: 'Crea una nueva categoría para organizar tus productos.'
        },
        {
            element: '#categoriesTable',
            intro: 'Listado de categorías. Desde aquí puedes editar o eliminar.'
        }
    ];
</script>
@endsection
