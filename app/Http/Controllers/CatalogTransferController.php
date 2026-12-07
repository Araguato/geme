<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\CatalogTransfer\CatalogExporter;
use App\Services\CatalogTransfer\CatalogImporter;
use Illuminate\Http\Request;

class CatalogTransferController extends Controller
{
    public function index(CatalogExporter $exporter)
    {
        return view('catalog.transfer', [
            'counts' => $exporter->counts(),
            'zipOk' => class_exists(\ZipArchive::class),
            'report' => session('catalog_report'),
        ]);
    }

    public function export(Request $request, CatalogExporter $exporter)
    {
        try {
            $path = $exporter->build($request->boolean('images', true));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->audit($request, 'catalog.export', 'Exportación de catálogo', []);

        return response()->download($path, 'catalogo_' . now()->format('Ymd_His') . '.zip')->deleteFileAfterSend(true);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:' . (200 * 1024), 'mimes:zip,csv,txt'],
        ]);

        $dry = $request->boolean('dry_run');
        $file = $request->file('file');

        try {
            $importer = new CatalogImporter($dry, $request->boolean('with_stock'), $request->user()->id);
            $report = $importer->importFile($file->getRealPath(), $file->getClientOriginalName());
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo importar: ' . $e->getMessage());
        }

        $report['simulacion'] = $dry;
        $this->audit($request, $dry ? 'catalog.import_dry_run' : 'catalog.import', 'Importación de catálogo: ' . $file->getClientOriginalName(),
            collect($report)->except(['errores', 'avisos'])->all());

        return redirect()->route('catalog.transfer')->with('catalog_report', $report);
    }

    private function audit(Request $request, string $action, string $description, array $data): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'catalog',
            'description' => $description,
            'data_after' => $data,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);
    }
}
