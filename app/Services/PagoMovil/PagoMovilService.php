<?php

namespace App\Services\PagoMovil;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PagoMovilReport;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\CustomerIdentity;
use App\Services\ExchangeRateService;
use App\Services\PreorderService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PagoMovilService
{
    public const SETTING_BANK = 'pagomovil_bank';
    public const SETTING_DOCUMENT = 'pagomovil_document';
    public const SETTING_PHONE = 'pagomovil_phone';
    public const SETTING_HOLDER = 'pagomovil_holder';
    public const SETTING_DRIVER = 'pagomovil_driver';

    /** @var array<string, class-string<PagoMovilVerifierInterface>> */
    public const VERIFIERS = [
        'manual' => ManualPagoMovilVerifier::class,
    ];

    /** @return array<string, string> */
    public static function availableDrivers(): array
    {
        $out = [];
        foreach (self::VERIFIERS as $key => $class) {
            /** @var PagoMovilVerifierInterface $instance */
            $instance = app($class);
            $out[$key] = $instance->label();
        }

        return $out;
    }

    public static function resolveVerifier(?string $driver = null): PagoMovilVerifierInterface
    {
        $driver = $driver ?: (string) Setting::get(self::SETTING_DRIVER, 'manual');
        $class = self::VERIFIERS[$driver] ?? ManualPagoMovilVerifier::class;

        return app($class);
    }

    /** @return array{bank: string, bank_name: string, document: string, phone: string, holder: string, driver: string} */
    public static function merchantConfig(): array
    {
        $bank = trim((string) Setting::get(self::SETTING_BANK, ''));
        $document = trim((string) Setting::get(self::SETTING_DOCUMENT, ''));
        $phone = trim((string) Setting::get(self::SETTING_PHONE, ''));
        $holder = trim((string) Setting::get(self::SETTING_HOLDER, ''));
        if ($holder === '') {
            $holder = trim((string) Setting::get('company_name', Setting::get('business_name', config('app.name', 'GEME'))));
        }

        return [
            'bank' => $bank,
            'bank_name' => PreorderService::BANKS[$bank] ?? $bank,
            'document' => $document,
            'phone' => $phone,
            'holder' => $holder,
            'driver' => (string) Setting::get(self::SETTING_DRIVER, 'manual') ?: 'manual',
        ];
    }

    public static function isConfigured(): bool
    {
        $cfg = self::merchantConfig();

        return $cfg['bank'] !== '' && $cfg['document'] !== '' && $cfg['phone'] !== '';
    }

    /**
     * Registra un reporte de Pago Móvil enviado por un cliente desde el portal público (/pagar).
     *
     * @param array<string, mixed> $data payer_bank, payer_document, payer_phone, reference, payment_date, amount_bs, notes
     */
    public static function submitReport(Order $order, array $data, ?string $ipAddress = null): PagoMovilReport
    {
        if (!$order->isPreorder() || $order->status !== 'pending') {
            throw ValidationException::withMessages([
                'order' => 'Este pedido ya no admite reportes de pago.',
            ]);
        }

        if ($order->is_presupuesto) {
            throw ValidationException::withMessages([
                'order' => 'Este documento es un presupuesto. Primero debe convertirse en pedido para recibir pagos.',
            ]);
        }

        $paid = round((float) $order->payments()->sum('amount'), 2);
        $balance = round((float) $order->total - $paid, 2);
        if ($balance <= 0.005) {
            throw ValidationException::withMessages([
                'order' => 'Este pedido ya se encuentra pagado por completo.',
            ]);
        }

        $errors = [];
        $bank = (string) ($data['payer_bank'] ?? '');
        if (!isset(PreorderService::BANKS[$bank])) {
            $errors['payer_bank'] = 'Elige el banco desde el cual realizaste el Pago Móvil.';
        }

        $document = CustomerIdentity::document($data['payer_document'] ?? null);
        if (!$document) {
            $errors['payer_document'] = 'Escribe una cédula o RIF válido, por ejemplo V12345678.';
        }

        $phone = CustomerIdentity::phone($data['payer_phone'] ?? null);
        if (!$phone) {
            $errors['payer_phone'] = 'Escribe el teléfono completo desde donde pagaste, por ejemplo 0414 1234567.';
        }

        $digits = preg_replace('/\D+/', '', (string) ($data['reference'] ?? ''));
        if (strlen((string) $digits) < 6) {
            $errors['reference'] = 'Escribe la referencia bancaria (al menos los últimos 6 dígitos).';
        }

        $amountBs = round((float) ($data['amount_bs'] ?? 0), 2);
        if ($amountBs <= 0) {
            $errors['amount_bs'] = 'El monto en bolívares debe ser mayor que cero.';
        }

        $paymentDate = !empty($data['payment_date'])
            ? Carbon::parse($data['payment_date'])->toDateString()
            : now()->toDateString();

        if ($paymentDate > now()->toDateString()) {
            $errors['payment_date'] = 'La fecha del pago no puede ser futura.';
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($order, $bank, $document, $phone, $digits, $paymentDate, $amountBs, $data, $ipAddress) {
            // 1. Verificar que la referencia no exista en cobros ya aplicados ni en otros reportes activos
            PreorderService::assertReferenceUnused($digits, $bank);
            self::assertReferenceNotReported($digits, $bank);

            $rate = ExchangeRateService::getRateForDate($paymentDate);
            $amountUsd = $rate > 0 ? round($amountBs / $rate, 2) : null;

            $verifier = self::resolveVerifier();
            $merchantConfig = self::merchantConfig();

            $report = PagoMovilReport::create([
                'order_id' => $order->id,
                'status' => PagoMovilReport::STATUS_PENDING,
                'verifier_driver' => $verifier->driver(),
                'payer_bank' => $bank,
                'payer_document' => $document,
                'payer_phone' => $phone,
                'reference' => $digits,
                'payment_date' => $paymentDate,
                'amount_bs' => $amountBs,
                'exchange_rate' => $rate > 0 ? $rate : null,
                'amount_usd' => $amountUsd,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'ip_address' => $ipAddress,
            ]);

            // Ejecutar el verificador configurado (en Fase 1: ManualPagoMovilVerifier -> pending_manual)
            $result = $verifier->verify($report, $merchantConfig);

            $report->update([
                'verifier_driver' => $result->driver,
                'verifier_message' => $result->message,
                'verifier_payload' => !empty($result->payload) ? $result->payload : null,
                'status' => match ($result->status) {
                    PagoMovilVerificationResult::STATUS_VERIFIED => PagoMovilReport::STATUS_VERIFIED,
                    PagoMovilVerificationResult::STATUS_REJECTED => PagoMovilReport::STATUS_REJECTED,
                    default => PagoMovilReport::STATUS_PENDING,
                },
            ]);

            return $report->fresh();
        });
    }

    /**
     * Aprueba un reporte pendiente y registra el abono real en la caja activa del personal.
     */
    public static function approveReport(PagoMovilReport $report, User $user): Payment
    {
        return DB::transaction(function () use ($report, $user) {
            /** @var PagoMovilReport $locked */
            $locked = PagoMovilReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if (!$locked->isPending()) {
                throw ValidationException::withMessages([
                    'report' => 'Este reporte de Pago Móvil ya fue revisado.',
                ]);
            }

            $order = $locked->order()->firstOrFail();

            $payment = PreorderService::registerPayment($order, $user, [
                'method' => 'pagomovil',
                'currency' => 'bs',
                'amount' => $locked->amount_bs,
                'reference' => $locked->reference,
                'payer_bank' => $locked->payer_bank,
                'payer_document' => $locked->payer_document,
                'payer_phone' => $locked->payer_phone,
                'verified' => true,
            ]);

            $locked->update([
                'status' => PagoMovilReport::STATUS_VERIFIED,
                'payment_id' => $payment->id,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'verifier_message' => 'Confirmado por ' . $user->name . ' y abonado en caja.',
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'pagomovil_report_approved',
                'entity_type' => 'order',
                'entity_id' => $order->id,
                'description' => sprintf(
                    'Aprobó reporte de Pago Móvil ref. %s (Bs %s) en pedido %s.',
                    $locked->reference,
                    number_format((float) $locked->amount_bs, 2, ',', '.'),
                    $order->order_number
                ),
            ]);

            return $payment;
        });
    }

    /**
     * Rechaza un reporte pendiente (por ejemplo referencia no encontrada o monto incorrecto),
     * liberando la referencia en caso de error de tipeo.
     */
    public static function rejectReport(PagoMovilReport $report, User $user, string $reason): PagoMovilReport
    {
        return DB::transaction(function () use ($report, $user, $reason) {
            /** @var PagoMovilReport $locked */
            $locked = PagoMovilReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if (!$locked->isPending()) {
                throw ValidationException::withMessages([
                    'report' => 'Este reporte de Pago Móvil ya fue revisado.',
                ]);
            }

            $reason = trim($reason);
            $locked->update([
                'status' => PagoMovilReport::STATUS_REJECTED,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'verifier_message' => $reason,
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'pagomovil_report_rejected',
                'entity_type' => 'order',
                'entity_id' => $locked->order_id,
                'description' => sprintf(
                    'Rechazó reporte de Pago Móvil ref. %s: %s',
                    $locked->reference,
                    $reason
                ),
            ]);

            return $locked->fresh();
        });
    }

    private static function assertReferenceNotReported(string $digits, string $bank): void
    {
        $suffix = substr($digits, -6);

        $existing = PagoMovilReport::with('order:id,order_number')
            ->whereIn('status', [PagoMovilReport::STATUS_PENDING, PagoMovilReport::STATUS_VERIFIED])
            ->where('payer_bank', $bank)
            ->where('reference', 'like', '%' . $suffix)
            ->lockForUpdate()
            ->get();

        foreach ($existing as $row) {
            $other = (string) $row->reference;
            if (str_ends_with($other, $digits) || str_ends_with($digits, $other)) {
                $num = $row->order?->order_number ?? '#' . $row->order_id;
                throw ValidationException::withMessages([
                    'reference' => "Esa referencia ya fue reportada en el pedido {$num}.",
                ]);
            }
        }
    }
}
