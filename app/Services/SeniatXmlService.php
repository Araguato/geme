<?php

namespace App\Services;

use App\Models\FiscalLedger;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;
use SimpleXMLElement;

class SeniatXmlService
{
    /**
     * Genera el XML del Libro de Compras o Ventas expresado en Bolívares (VES)
     * a la tasa BCV histórica de cada documento, restando las notas de crédito.
     */
    public static function generate(string $entryType, string $period): string
    {
        $entries = FiscalLedger::where('entry_type', $entryType)
            ->where('period', $period)
            ->orderBy('document_date')
            ->orderBy('id')
            ->get();

        $companyTaxId = Setting::get('company_tax_id', 'J000000000');
        $companyName = Setting::get('company_name', 'EMPRESA SIN NOMBRE');
        $fiscalRegime = Setting::get('fiscal_regime', 'ORDINARIO');

        $total = round($entries->sum(fn (FiscalLedger $e) => $e->amountInBs('total_amount', true)), 2);
        $taxable = round($entries->sum(fn (FiscalLedger $e) => $e->amountInBs('taxable_amount', true)), 2);
        $tax = round($entries->sum(fn (FiscalLedger $e) => $e->amountInBs('tax_amount', true)), 2);
        $exempt = round($entries->sum(fn (FiscalLedger $e) => $e->amountInBs('exempt_amount', true)), 2);
        $exonerated = round($entries->sum(fn (FiscalLedger $e) => $e->amountInBs('exonerated_amount', true)), 2);
        $nonSubject = round($entries->sum(fn (FiscalLedger $e) => $e->amountInBs('non_subject_amount', true)), 2);
        $withheld = round($entries->sum(fn (FiscalLedger $e) => $e->amountInBs('withholding_amount', true)), 2);

        $rootName = $entryType === 'entrada' ? 'LibroCompras' : 'LibroVentas';

        $xml = new SimpleXMLElement("<?xml version=\"1.0\" encoding=\"UTF-8\"?><{$rootName} xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\"></{$rootName}>");

        $xml->addChild('Rif', static::escape($companyTaxId));
        $xml->addChild('Nombre', static::escape($companyName));
        $xml->addChild('Periodo', $period);
        $xml->addChild('Regimen', static::escape($fiscalRegime));
        $xml->addChild('Moneda', 'VES');
        $xml->addChild('NumeroOperaciones', (string) $entries->count());
        $xml->addChild('TotalMonto', number_format($total, 2, '.', ''));
        $xml->addChild('TotalBaseImponible', number_format($taxable, 2, '.', ''));
        $xml->addChild('TotalIva', number_format($tax, 2, '.', ''));
        $xml->addChild('TotalExento', number_format($exempt, 2, '.', ''));
        $xml->addChild('TotalExonerado', number_format($exonerated, 2, '.', ''));
        $xml->addChild('TotalNoSujeto', number_format($nonSubject, 2, '.', ''));
        $xml->addChild('TotalIvaRetenido', number_format($withheld, 2, '.', ''));

        $detail = $xml->addChild('Detalle');

        foreach ($entries as $index => $entry) {
            $row = $detail->addChild('Operacion');
            $row->addChild('Numero', (string) ($index + 1));
            $row->addChild('FechaDocumento', $entry->document_date?->format('d/m/Y') ?? '');
            $row->addChild('RifAgente', static::escape($entry->partner_tax_id ?? 'V000000000'));
            $row->addChild('NombreAgente', static::escape($entry->partner_name ?? 'CONSUMIDOR FINAL'));
            $row->addChild('TipoDocumento', static::escape($entry->document_type ?? 'FACTURA'));
            $row->addChild('NumeroDocumento', static::escape($entry->document_number ?? ''));
            $row->addChild('NumeroControl', static::escape($entry->control_number ?? ''));
            $row->addChild('DocumentoAfectado', static::escape($entry->affected_document_number ?? ''));
            $row->addChild('MonedaOrigen', static::escape($entry->currency ?: 'USD'));
            $row->addChild('TasaCambio', number_format((float) ($entry->exchange_rate ?? 0), 6, '.', ''));
            $row->addChild('MontoTotal', number_format($entry->amountInBs('total_amount', true), 2, '.', ''));
            $row->addChild('MontoExento', number_format($entry->amountInBs('exempt_amount', true), 2, '.', ''));
            $row->addChild('MontoExonerado', number_format($entry->amountInBs('exonerated_amount', true), 2, '.', ''));
            $row->addChild('MontoNoSujeto', number_format($entry->amountInBs('non_subject_amount', true), 2, '.', ''));
            $row->addChild('BaseImponible', number_format($entry->amountInBs('taxable_amount', true), 2, '.', ''));
            $row->addChild('Alicuota', number_format((float) ($entry->tax_rate ?? 0), 2, '.', ''));
            $row->addChild('MontoIva', number_format($entry->amountInBs('tax_amount', true), 2, '.', ''));
            $row->addChild('IvaRetenido', number_format($entry->amountInBs('withholding_amount', true), 2, '.', ''));
            $row->addChild('FiscalHash', $entry->fiscal_hash ?? '');
        }

        $dom = dom_import_simplexml($xml)->ownerDocument;
        $dom->formatOutput = true;

        return $dom->saveXML();
    }

    public static function fileName(string $entryType, string $period, string $companyTaxId): string
    {
        $bookName = $entryType === 'entrada' ? 'LibroCompras' : 'LibroVentas';
        return $bookName . '_' . $period . '_' . str_replace(['-', ' '], ['', '_'], $companyTaxId) . '.xml';
    }

    private static function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
