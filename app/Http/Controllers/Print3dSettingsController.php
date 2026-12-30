<?php

namespace App\Http\Controllers;

use App\Models\Print3dPrinter;
use App\Services\Print3dService;
use Illuminate\Http\Request;

class Print3dSettingsController extends Controller
{
    public function edit(Print3dService $print3d)
    {
        $config = $print3d->getConfig();
        $printers = Print3dPrinter::orderByDesc('is_active')->orderBy('name')->get();

        return view('settings.print3d', [
            'config' => $config,
            'printers' => $printers,
            'calculatorUrl' => route('print3d.calculator'),
        ]);
    }

    public function update(Request $request, Print3dService $print3d)
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'electricity_mode' => ['required', 'in:monthly,kwh,none'],
            'monthly_electricity_usd' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'monthly_print_hours' => ['nullable', 'numeric', 'min:1', 'max:10000'],
            'kwh_price_usd' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'prep_hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'post_hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'default_failure_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'default_markup_percent' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'default_packaging_usd' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'whatsapp_header' => ['nullable', 'string', 'max:120'],
        ]);

        $validated['enabled'] = $request->boolean('enabled');
        $print3d->saveConfig($validated);

        return redirect()
            ->route('settings.print3d.edit')
            ->with('success', 'Configuración de Impresión 3D guardada.');
    }

    public function storePrinter(Request $request)
    {
        $data = $this->validatePrinter($request);
        Print3dPrinter::create($data);

        return redirect()
            ->route('settings.print3d.edit')
            ->with('success', 'Impresora 3D agregada.');
    }

    public function updatePrinter(Request $request, Print3dPrinter $printer)
    {
        $data = $this->validatePrinter($request);
        $printer->update($data);

        return redirect()
            ->route('settings.print3d.edit')
            ->with('success', 'Impresora 3D actualizada.');
    }

    public function destroyPrinter(Print3dPrinter $printer)
    {
        $printer->delete();

        return redirect()
            ->route('settings.print3d.edit')
            ->with('success', 'Impresora 3D eliminada.');
    }

    private function validatePrinter(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'technology' => ['required', 'in:fdm,resin'],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'amortization_months' => ['required', 'integer', 'min:1', 'max:240'],
            'daily_usage_hours' => ['required', 'numeric', 'min:0.5', 'max:24'],
            'power_watts' => ['required', 'integer', 'min:0', 'max:10000'],
            'monthly_maintenance' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'default_failure_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $data['monthly_maintenance'] = (float) ($data['monthly_maintenance'] ?? 0);
        $data['default_failure_percent'] = (float) ($data['default_failure_percent'] ?? 12);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
