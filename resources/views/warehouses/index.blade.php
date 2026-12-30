@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h1>Sitios / Depósitos</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('locations.index') }}" class="btn btn-outline-secondary">Todas las ubicaciones</a>
        <a href="{{ route('warehouses.create') }}" class="btn btn-primary">Nuevo depósito</a>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<table class="table table-striped align-middle">
    <thead>
        <tr>
            <th>Código</th>
            <th>Nombre</th>
            <th>Dirección</th>
            <th>Ubicaciones / Sitios internos</th>
            <th>Activo</th>
            <th>Acciones</th>
        </tr>
    </thead>
    <tbody>
        @foreach($warehouses as $warehouse)
            <tr>
                <td>{{ $warehouse->code }}</td>
                <td>{{ $warehouse->name }}</td>
                <td>{{ $warehouse->address ?? '-' }}</td>
                <td>
                    @if($warehouse->locations->isEmpty())
                        <span class="text-muted small">Sin ubicaciones</span>
                    @else
                        <ul class="list-unstyled mb-1 small">
                            @foreach($warehouse->locations as $location)
                                <li class="d-flex align-items-center justify-content-between gap-2 py-1 border-bottom">
                                    <span>
                                        <code>{{ $location->code }}</code>
                                        {{ $location->name }}
                                        @if(!$location->is_active)
                                            <span class="badge bg-secondary">Inactiva</span>
                                        @endif
                                    </span>
                                    <span class="text-nowrap">
                                        <a href="{{ route('locations.edit', $location) }}" class="btn btn-sm btn-outline-secondary py-0 px-2">Editar</a>
                                        <form action="{{ route('locations.destroy', $location) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar ubicación?')">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="redirect_to" value="warehouses">
                                            <button class="btn btn-sm btn-outline-danger py-0 px-2" type="submit">Eliminar</button>
                                        </form>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <a href="{{ route('locations.create', ['warehouse_id' => $warehouse->id]) }}" class="btn btn-sm btn-outline-primary py-0 px-2 mt-1">+ Nueva ubicación</a>
                </td>
                <td>{{ $warehouse->is_active ? 'Sí' : 'No' }}</td>
                <td class="text-nowrap">
                    <a href="{{ route('warehouses.edit', $warehouse) }}" class="btn btn-sm btn-secondary">Editar</a>
                    <form action="{{ route('warehouses.destroy', $warehouse) }}" method="POST" style="display:inline-block" onsubmit="return confirm('¿Eliminar depósito?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-danger" type="submit">Eliminar</button>
                    </form>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
@endsection
