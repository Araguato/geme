<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SupplierProductAlias extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id',
        'supplier_code',
        'supplier_description_norm',
        'product_id',
        'unit',
        'unit_factor',
        'times_used',
    ];

    protected $casts = [
        'unit_factor' => 'float',
        'times_used' => 'integer',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Extrae código de proveedor al inicio de una descripción (p. ej. "02548 CUBITOS...")
     * y devuelve [codigo|null, descripcion_normalizada].
     *
     * @return array{0: string|null, 1: string}
     */
    public static function splitCodeAndNormalize(?string $rawDescription, ?string $explicitCode = null): array
    {
        $text = trim((string) $rawDescription);
        $code = $explicitCode !== null && trim($explicitCode) !== '' ? strtoupper(trim($explicitCode)) : null;

        if ($code === null && preg_match('/^([0-9A-Z\-]{2,14})\s+(.+)$/iu', $text, $m) && preg_match('/\d/', $m[1])) {
            $code = strtoupper(trim($m[1]));
            $text = trim($m[2]);
        } elseif ($code !== null && str_starts_with(strtoupper($text), $code . ' ')) {
            $text = trim(substr($text, strlen($code)));
        }

        return [$code, self::normalizeDescription($text)];
    }

    public static function normalizeDescription(?string $description): string
    {
        $ascii = Str::ascii(mb_strtolower(trim((string) $description)));
        // Quitar marcador fiscal "(e)" / "exento" para que el alias coincida aunque cambie la notación
        $ascii = preg_replace('/\(\s*e\s*\)/i', ' ', $ascii) ?? $ascii;
        $ascii = preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? $ascii;

        return trim(mb_substr(preg_replace('/\s+/', ' ', $ascii) ?? $ascii, 0, 255));
    }
}
