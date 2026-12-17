<?php

namespace App\Services\PagoMovil;

use App\Models\PagoMovilReport;

/**
 * Contrato común para conectores de comprobación de Pago Móvil.
 *
 * Fase 1: ManualPagoMovilVerifier (el personal confirma en su banco y aprueba con 1 clic).
 * Fase 2: Conectores bancarios directos (BDV, Mercantil, Banesco, Bancamiga, BNC, R4, pasarelas).
 */
interface PagoMovilVerifierInterface
{
    public function driver(): string;

    public function label(): string;

    /**
     * Evalúa un reporte de Pago Móvil enviado por un cliente.
     *
     * @param array<string, mixed> $merchantConfig Datos del comercio receptor (bank, document, phone, holder).
     */
    public function verify(PagoMovilReport $report, array $merchantConfig): PagoMovilVerificationResult;
}
