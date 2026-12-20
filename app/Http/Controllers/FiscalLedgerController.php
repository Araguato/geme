<?php

namespace App\Http\Controllers;

use App\Models\FiscalLedger;
use App\Models\Setting;
use App\Services\FiscalIntegrityService;
use App\Services\SeniatXmlService;
use Illuminate\Http\Request;

class FiscalLedgerController extends Controller
{
    public function index(Request $request)
    {
        $entryType = $request->query('entry_type', 'entrada');
        $period = $request->query('period', now()->format('Y-m'));
        $search = $request->query('search');

        $query = FiscalLedger::where('entry_type', $entryType)
            ->where('period', $period)
            ->orderBy('document_date')
            ->orderBy('id');

        if ($search) {
            $like = '%' . trim($search) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('partner_name', 'like', $like)
                    ->orWhere('partner_tax_id', 'like', $like)
                    ->orWhere('document_number', 'like', $like)
                    ->orWhere('control_number', 'like', $like);
            });
        }

        // Totales netos del período filtrado expresados en Bolívares (restando notas de crédito)
        $allFiltered = (clone $query)->get();
        $totalsBs = [
            'total' => round($allFiltered->sum(fn (FiscalLedger $e) => $e->amountInBs('total_amount', true)), 2),
            'exempt' => round($allFiltered->sum(fn (FiscalLedger $e) => $e->amountInBs('exempt_amount', true)), 2),
            'taxable' => round($allFiltered->sum(fn (FiscalLedger $e) => $e->amountInBs('taxable_amount', true)), 2),
            'tax' => round($allFiltered->sum(fn (FiscalLedger $e) => $e->amountInBs('tax_amount', true)), 2),
            'withholding' => round($allFiltered->sum(fn (FiscalLedger $e) => $e->amountInBs('withholding_amount', true)), 2),
        ];
        $missingRateCount = $allFiltered->filter(fn (FiscalLedger $e) => !$e->hasBsRate())->count();

        $entries = $query->paginate(50)->withQueryString();

        $periods = FiscalLedger::select('period')
            ->distinct()
            ->orderByDesc('period')
            ->pluck('period');

        $companyTaxId = Setting::get('company_tax_id', 'J000000000');
        $companyName = Setting::get('company_name', 'EMPRESA SIN NOMBRE');
        $integrity = FiscalIntegrityService::verifyLedgerChain();

        return view('fiscal_ledger.index', compact(
            'entries',
            'entryType',
            'period',
            'search',
            'periods',
            'companyTaxId',
            'companyName',
            'totalsBs',
            'missingRateCount',
            'integrity'
        ));
    }

    public function taxReport(Request $request)
    {
        $year = (string) $request->query('year', now()->year);

        $rows = FiscalLedger::query()
            ->where('period', 'like', $year . '-%')
            ->orderBy('period')
            ->orderBy('entry_type')
            ->orderBy('id')
            ->get();

        $missingRateCount = $rows->filter(fn (FiscalLedger $e) => !$e->hasBsRate())->count();

        $periods = collect();
        foreach ($rows->groupBy('period') as $period => $periodRows) {
            $entryData = [];
            foreach (['entrada', 'salida'] as $type) {
                $subset = $periodRows->where('entry_type', $type);
                if ($subset->isEmpty()) {
                    $entryData[$type] = null;
                    continue;
                }

                $entryData[$type] = (object) [
                    'operations' => $subset->count(),
                    'total' => round($subset->sum(fn (FiscalLedger $e) => $e->amountInBs('total_amount', true)), 2),
                    'exempt' => round($subset->sum(fn (FiscalLedger $e) => $e->amountInBs('exempt_amount', true)), 2),
                    'exonerated' => round($subset->sum(fn (FiscalLedger $e) => $e->amountInBs('exonerated_amount', true)), 2),
                    'non_subject' => round($subset->sum(fn (FiscalLedger $e) => $e->amountInBs('non_subject_amount', true)), 2),
                    'taxable' => round($subset->sum(fn (FiscalLedger $e) => $e->amountInBs('taxable_amount', true)), 2),
                    'tax' => round($subset->sum(fn (FiscalLedger $e) => $e->amountInBs('tax_amount', true)), 2),
                    'withholding' => round($subset->sum(fn (FiscalLedger $e) => $e->amountInBs('withholding_amount', true)), 2),
                ];
            }
            $periods->put($period, $entryData);
        }

        $years = FiscalLedger::select('period')
            ->whereNotNull('period')
            ->distinct()
            ->pluck('period')
            ->map(fn (string $p) => substr($p, 0, 4))
            ->unique()
            ->sortDesc()
            ->values();

        $companyTaxId = Setting::get('company_tax_id', 'J000000000');
        $companyName = Setting::get('company_name', 'EMPRESA SIN NOMBRE');

        return view('fiscal_ledger.tax_report', compact(
            'periods',
            'year',
            'years',
            'companyTaxId',
            'companyName',
            'missingRateCount'
        ));
    }

    public function exportXml(Request $request)
    {
        $entryType = $request->query('entry_type', 'entrada');
        $period = $request->query('period', now()->format('Y-m'));

        $companyTaxId = Setting::get('company_tax_id', 'J000000000');

        $xml = SeniatXmlService::generate($entryType, $period);
        $fileName = SeniatXmlService::fileName($entryType, $period, $companyTaxId);

        FiscalLedger::where('entry_type', $entryType)
            ->where('period', $period)
            ->where('is_exported', false)
            ->update(['is_exported' => true]);

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }
}
