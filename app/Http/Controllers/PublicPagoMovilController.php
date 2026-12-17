<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Setting;
use App\Services\CustomerIdentity;
use App\Services\ExchangeRateService;
use App\Services\PagoMovil\PagoMovilService;
use App\Services\PreorderService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Portal público de comprobación/reporte de Pago Móvil (estilo pasarela de reportes de pago).
 * El cliente consulta su pedido con N° de pedido + Cédula/RIF, copia los datos bancarios del negocio
 * y reporta la referencia de su Pago Móvil sin necesidad de crear cuenta.
 */
class PublicPagoMovilController extends Controller
{
    public function lookup(Request $request)
    {
        return view('public_payment.lookup', [
            'prefillOrder' => strtoupper(trim((string) $request->query('pedido', ''))),
            'configured' => PagoMovilService::isConfigured(),
            'merchant' => PagoMovilService::merchantConfig(),
            'businessName' => trim((string) Setting::get('business_name', config('app.name', 'GEME'))) ?: 'GEME',
        ]);
    }

    public function find(Request $request)
    {
        if (filled($request->input('website'))) {
            return redirect()->route('public.pagomovil.lookup');
        }

        $data = $request->validate([
            'order_number' => 'required|string|max:40',
            'customer_document' => 'required|string|max:20',
        ], [
            'order_number.required' => 'Escribe el número de pedido (ej. WEB-XXXXXXXX).',
            'customer_document.required' => 'Escribe tu cédula o RIF para verificar que el pedido te pertenece.',
        ]);

        $orderNumber = strtoupper(trim($data['order_number']));
        $document = CustomerIdentity::document($data['customer_document']);

        if (!$document) {
            throw ValidationException::withMessages([
                'customer_document' => 'Escribe una cédula o RIF válido, por ejemplo V12345678.',
            ]);
        }

        $order = Order::preorders()
            ->where('order_number', $orderNumber)
            ->first();

        if (!$order || CustomerIdentity::document($order->customer_document) !== $document) {
            throw ValidationException::withMessages([
                'order_number' => 'No encontramos un pedido con ese número y esa cédula/RIF. Revisa los datos e intenta de nuevo.',
            ]);
        }

        $this->authorizeOrderInSession($order);

        return redirect()->route('public.pagomovil.show', ['orderNumber' => $order->order_number]);
    }

    public function show(Request $request, string $orderNumber)
    {
        $order = Order::preorders()
            ->where('order_number', strtoupper(trim($orderNumber)))
            ->with(['payments', 'pagoMovilReports'])
            ->firstOrFail();

        if (!$this->isOrderAuthorizedInSession($order)) {
            return redirect()
                ->route('public.pagomovil.lookup', ['pedido' => $order->order_number])
                ->with('error', 'Por seguridad, confirma tu cédula o RIF para ver y reportar pagos de este pedido.');
        }

        $paid = round((float) $order->payments->sum('amount'), 2);
        $balance = max(0.0, round((float) $order->total - $paid, 2));
        $bcvRate = ExchangeRateService::getRateForDate(now());
        $balanceBs = $bcvRate > 0 ? round($balance * $bcvRate, 2) : 0.0;
        $merchant = PagoMovilService::merchantConfig();
        $whatsapp = trim((string) Setting::get('business_whatsapp', ''));

        $whatsappUrl = $whatsapp
            ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode(
                "Hola, reporté un Pago Móvil para el pedido {$order->order_number}."
            )
            : null;

        return view('public_payment.show', [
            'order' => $order,
            'paid' => $paid,
            'balance' => $balance,
            'bcvRate' => $bcvRate,
            'balanceBs' => $balanceBs,
            'merchant' => $merchant,
            'configured' => PagoMovilService::isConfigured(),
            'banks' => PreorderService::BANKS,
            'whatsappUrl' => $whatsappUrl,
        ]);
    }

    public function store(Request $request, string $orderNumber)
    {
        if (filled($request->input('website'))) {
            return redirect()->route('public.pagomovil.lookup');
        }

        $order = Order::preorders()
            ->where('order_number', strtoupper(trim($orderNumber)))
            ->firstOrFail();

        if (!$this->isOrderAuthorizedInSession($order)) {
            return redirect()
                ->route('public.pagomovil.lookup', ['pedido' => $order->order_number])
                ->with('error', 'Tu sesión de verificación venció. Ingresa de nuevo tu cédula o RIF.');
        }

        $data = $request->validate([
            'payer_bank' => 'required|string|max:4',
            'payer_document' => 'required|string|max:20',
            'payer_phone' => 'required|string|max:30',
            'reference' => 'required|string|max:40',
            'payment_date' => 'required|date',
            'amount_bs' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:500',
        ]);

        $report = PagoMovilService::submitReport($order, $data, $request->ip());

        $message = $report->status === 'verified'
            ? "Pago Móvil ref. {$report->reference} verificado automáticamente."
            : "Reporte enviado (ref. {$report->reference}). {$report->verifier_message}";

        return redirect()
            ->route('public.pagomovil.show', ['orderNumber' => $order->order_number])
            ->with('success', $message);
    }

    private function authorizeOrderInSession(Order $order): void
    {
        $allowed = (array) session('pagomovil_authorized_orders', []);
        $allowed[$order->order_number] = true;
        session(['pagomovil_authorized_orders' => $allowed]);
    }

    private function isOrderAuthorizedInSession(Order $order): bool
    {
        $allowed = (array) session('pagomovil_authorized_orders', []);
        if (!empty($allowed[$order->order_number])) {
            return true;
        }

        // También permitir acceso inmediato al pedido recién creado en esta misma sesión
        $lastOrder = session('last_order');
        if (is_array($lastOrder) && ($lastOrder['number'] ?? null) === $order->order_number) {
            return true;
        }

        return false;
    }
}
