<?php

namespace App\Services\InvoiceOcr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente HTTP hacia el microservicio interno stateless `geme-ocr` (RapidOCR + pypdf).
 * Nunca expone datos fuera de la red privada del servidor y degrada con mensajes claros.
 */
class LocalOcrInvoiceExtractor implements InvoiceExtractorInterface
{
    public function driverName(): string
    {
        return 'local_ocr';
    }

    public function isConfigured(): bool
    {
        return filled(config('invoice_ocr.local_ocr.url'));
    }

    public function extract(UploadedFile $file, ?string $tenantId = null): array
    {
        $baseUrl = rtrim((string) config('invoice_ocr.local_ocr.url', ''), '/');
        if ($baseUrl === '') {
            throw new InvoiceOcrException('El servicio local de lectura de facturas (OCR) no está configurado en esta tienda.');
        }

        $token = (string) config('invoice_ocr.local_ocr.token', '');
        $timeout = max(5, (int) config('invoice_ocr.local_ocr.timeout', 30));

        $bytes = (string) $file->get();
        if ($bytes === '') {
            throw new InvoiceOcrException('El archivo está vacío.');
        }

        try {
            $request = Http::acceptJson()
                ->timeout($timeout)
                ->withoutRedirecting();

            if ($token !== '') {
                $request = $request->withToken($token);
            }

            if ($tenantId !== null && $tenantId !== '') {
                $request = $request->withHeaders(['X-Tenant-Id' => $tenantId]);
            }

            $response = $request
                ->attach(
                    'file',
                    $bytes,
                    $file->getClientOriginalName() ?: 'factura.jpg',
                    ['Content-Type' => $file->getMimeType() ?: 'application/octet-stream']
                )
                ->post($baseUrl . '/extract');
        } catch (ConnectionException) {
            throw new InvoiceOcrException('No se pudo conectar con el servicio local de lectura de facturas (OCR). Puedes cargar la factura manualmente.');
        } catch (Throwable) {
            throw new InvoiceOcrException('Ocurrió un error al consultar el servicio local de lectura de facturas.');
        }

        if (!$response->successful()) {
            $detail = (string) data_get($response->json(), 'detail', '');
            $status = $response->status();
            $message = match (true) {
                in_array($status, [401, 403], true) => 'El servicio local de OCR rechazó el token de acceso interno.',
                $status === 413 => 'El archivo supera el tamaño máximo permitido por el servicio OCR.',
                $status === 422 && $detail !== '' => $detail,
                default => 'El servicio local de OCR no pudo leer el documento (HTTP ' . $status . ').',
            };

            throw new InvoiceOcrException($message);
        }

        $json = $response->json();
        if (!is_array($json) || !is_array($json['extracted'] ?? null)) {
            throw new InvoiceOcrException('Respuesta inesperada del servicio local de OCR.');
        }

        return [
            'driver' => (string) ($json['driver'] ?? $this->driverName()),
            'elapsed_ms' => (int) ($json['elapsed_ms'] ?? 0),
            'extracted' => $json['extracted'],
        ];
    }
}
