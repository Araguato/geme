<?php

/*
| Lectura local y privada de facturas de proveedores (OCR / PDF).
|
| Desactivada si INVOICE_OCR_URL está vacía. En CapRover apunta al contenedor
| interno stateless `http://srv-captain--geme-ocr:8000` (nunca expuesto a Internet).
*/

return [
    'driver' => env('INVOICE_OCR_DRIVER', 'local_ocr'),

    'local_ocr' => [
        'url' => env('INVOICE_OCR_URL', ''),
        'token' => env('INVOICE_OCR_TOKEN', ''),
        'timeout' => (int) env('INVOICE_OCR_TIMEOUT', 30),
    ],

    // Tamaño máximo de foto o PDF de factura (en KB)
    'max_upload_kb' => (int) env('INVOICE_OCR_MAX_UPLOAD_KB', 10240),
];
