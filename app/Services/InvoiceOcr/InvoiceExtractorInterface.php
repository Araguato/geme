<?php

namespace App\Services\InvoiceOcr;

use Illuminate\Http\UploadedFile;

interface InvoiceExtractorInterface
{
    /**
     * Extrae los datos estructurados de una factura o nota de entrega (foto o PDF).
     *
     * @return array{driver: string, elapsed_ms: int, extracted: array<string, mixed>}
     *
     * @throws InvoiceOcrException
     */
    public function extract(UploadedFile $file, ?string $tenantId = null): array;

    public function driverName(): string;

    public function isConfigured(): bool;
}
