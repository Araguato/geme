<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\SupplierInvoice;
use App\Services\InvoiceOcr\InvoiceExtractorInterface;
use App\Services\InvoiceOcr\InvoiceOcrException;
use App\Services\InvoiceOcr\SupplierInvoiceMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierInvoiceOcrController extends Controller
{
    public const TEMP_PREFIX = 'supplier-invoices/tmp/';

    public function extract(Request $request, InvoiceExtractorInterface $extractor): JsonResponse
    {
        $maxKb = max(1024, (int) config('invoice_ocr.max_upload_kb', 10240));

        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:' . $maxKb],
        ], [
            'file.required' => 'Selecciona una foto o PDF de la factura.',
            'file.mimes' => 'Formato no soportado. Usa PDF, JPG, PNG o WEBP.',
            'file.max' => 'El archivo supera el tamaño máximo permitido.',
        ]);

        if (!$extractor->isConfigured()) {
            return response()->json([
                'message' => 'La lectura automática local (OCR) no está activada en este servidor. Puedes adjuntar el archivo y llenar los datos manualmente.',
            ], 503);
        }

        $file = $request->file('file');
        $tenantId = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: config('app.name', 'geme'));

        try {
            $result = $extractor->extract($file, $tenantId);
        } catch (InvoiceOcrException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        // Guardar copia temporal privada para adjuntarla automáticamente al guardar la factura
        $token = Str::uuid()->toString();
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $tempPath = self::TEMP_PREFIX . $token . '.' . $ext;
        Storage::disk('local')->put($tempPath, (string) file_get_contents($file->getRealPath()));

        Cache::put('invoice_ocr_tmp:' . $token, [
            'path' => $tempPath,
            'filename' => $file->getClientOriginalName() ?: ('factura.' . $ext),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => (int) $file->getSize(),
            'user_id' => $request->user()?->id,
        ], now()->addHours(2));

        $enriched = SupplierInvoiceMatcher::enrich($result['extracted']);

        return response()->json([
            'driver' => $result['driver'],
            'elapsed_ms' => $result['elapsed_ms'],
            'temp_attachment_token' => $token,
            'temp_attachment_name' => $file->getClientOriginalName(),
            'supplier_match' => $enriched['supplier_match'],
            'duplicate_invoice' => $enriched['duplicate_invoice'],
            'extracted' => $enriched['extracted'],
        ]);
    }

    public function showAttachment(SupplierInvoice $supplierInvoice, Attachment $attachment): StreamedResponse
    {
        if (
            $attachment->attachable_type !== SupplierInvoice::class
            || (int) $attachment->attachable_id !== (int) $supplierInvoice->id
        ) {
            abort(404);
        }

        if (!Storage::disk('local')->exists($attachment->path)) {
            abort(404);
        }

        return Storage::disk('local')->response($attachment->path, $attachment->filename, [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
