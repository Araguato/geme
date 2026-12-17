<?php

namespace App\Services\PagoMovil;

use App\Models\PagoMovilReport;

class ManualPagoMovilVerifier implements PagoMovilVerifierInterface
{
    public function driver(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Validación manual por el personal (Fase 1)';
    }

    public function verify(PagoMovilReport $report, array $merchantConfig): PagoMovilVerificationResult
    {
        return PagoMovilVerificationResult::pendingManual(
            $this->driver(),
            'Reporte recibido. El personal verificará el ingreso en banco para aprobar tu abono.'
        );
    }
}
