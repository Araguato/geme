<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::orderBy('name')->get();
        return view('categories.index', compact('categories'));
    }

    public function create()
    {
        return view('categories.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'prep_area' => 'nullable|in:cocina,barra',
            'warranty_months' => 'nullable|integer|min:0|max:120',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $data['is_active'] = $request->boolean('is_active');
        $data['show_in_catalog'] = $request->boolean('show_in_catalog', true);
        $data['prep_area'] = $request->input('prep_area') ?: 'cocina';

        $category = new Category();
        $category->name = $data['name'];
        $category->description = $data['description'] ?? null;
        $category->prep_area = $data['prep_area'];
        $category->is_active = $data['is_active'];
        $category->show_in_catalog = $data['show_in_catalog'];
        $category->warranty_months = $data['warranty_months'] ?? null;

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('categories', 'public');
            $category->image_path = $path;
        }

        $category->save();

        return redirect()->route('categories.index');
    }

    public function edit(Category $category)
    {
        return view('categories.edit', compact('category'));
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'prep_area' => 'nullable|in:cocina,barra',
            'warranty_months' => 'nullable|integer|min:0|max:120',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $category->name = $data['name'];
        $category->description = $data['description'] ?? null;
        $category->prep_area = $request->input('prep_area') ?: 'cocina';
        $category->is_active = $request->boolean('is_active');
        $category->show_in_catalog = $request->boolean('show_in_catalog');
        $category->warranty_months = $data['warranty_months'] ?? null;

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('categories', 'public');
            $category->image_path = $path;
        }

        $category->save();

        return redirect()->route('categories.index');
    }

    public function toggleCatalog(Category $category)
    {
        $category->show_in_catalog = !($category->show_in_catalog ?? true);
        $category->save();

        $state = $category->show_in_catalog
            ? 'visible en el catálogo público y WhatsApp Business'
            : 'oculta del catálogo público (sigue disponible en TPV si está activa)';

        return back()->with('success', "Categoría \"{$category->name}\" ahora está {$state}.");
    }

    public function destroy(Category $category)
    {
        $category->delete();

        return redirect()->route('categories.index');
    }
}
