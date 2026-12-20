<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FiscalLedger extends Model
{
    use HasFactory;

    protected $fillable = [
        'entry_type',
        'period',
        'company_tax_id',
        'company_name',
        'document_date',
        'document_type',
        'document_number',
        'control_number',
        'affected_document_number',
        'reference_number',
        'partner_name',
        'partner_tax_id',
        'related_id',
        'related_type',
        'currency',
        'exchange_rate',
        'taxable_amount',
        'exempt_amount',
        'exonerated_amount',
        'non_subject_amount',
        'tax_amount',
        'tax_rate',
        'total_amount',
        'withholding_amount',
        'metadata',
        'fiscal_hash',
        'previous_hash',
        'locked_at',
        'is_exported',
    ];

    protected $casts = [
        'document_date' => 'date',
        'exchange_rate' => 'float',
        'taxable_amount' => 'float',
        'exempt_amount' => 'float',
        'exonerated_amount' => 'float',
        'non_subject_amount' => 'float',
        'tax_amount' => 'float',
        'tax_rate' => 'float',
        'total_amount' => 'float',
        'withholding_amount' => 'float',
        'metadata' => 'array',
        'locked_at' => 'datetime',
        'is_exported' => 'boolean',
    ];

    public function related()
    {
        return $this->morphTo();
    }

    /** Las notas de crédito restan en los totales del libro de IVA. */
    public function isCreditNote(): bool
    {
        return strtoupper((string) $this->document_type) === 'NOTA_CREDITO';
    }

    /** Signo aritmético para sumar en libros y resúmenes fiscales (+1 factura/ND, -1 NC). */
    public function sign(): int
    {
        return $this->isCreditNote() ? -1 : 1;
    }

    /** Indica si el asiento ya está registrado en Bolívares. */
    public function isBolivares(): bool
    {
        return in_array(strtoupper(trim((string) $this->currency)), ['VES', 'BS', 'BS.', 'VEF'], true);
    }

    /** Indica si el asiento puede expresarse en Bolívares (ya es Bs o tiene tasa BCV > 0). */
    public function hasBsRate(): bool
    {
        return $this->isBolivares() || (float) ($this->exchange_rate ?? 0) > 0;
    }

    /** Monto en moneda original con signo fiscal (+1 o -1 para notas de crédito). */
    public function signedAmount(string $field): float
    {
        return round($this->sign() * (float) ($this->{$field} ?? 0), 2);
    }

    /**
     * Monto expresado en Bolívares (Bs.) a la tasa BCV histórica del asiento.
     * Si $signed es true, aplica signo negativo a las notas de crédito.
     */
    public function amountInBs(string $field, bool $signed = true): float
    {
        $raw = (float) ($this->{$field} ?? 0);
        if ($this->isBolivares()) {
            $bs = $raw;
        } elseif ((float) ($this->exchange_rate ?? 0) > 0) {
            $bs = $raw * (float) $this->exchange_rate;
        } else {
            $bs = 0.0;
        }

        return round(($signed ? $this->sign() : 1) * $bs, 2);
    }
}
