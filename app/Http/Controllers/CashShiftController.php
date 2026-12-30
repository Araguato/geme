<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CashShift;
use App\Models\Payment;
use App\Models\SalesLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CashShiftController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $activeShift = CashShift::activeFor($user);
        $salesLocations = SalesLocation::where('is_active', true)->orderBy('name')->get();

        $paymentSummary = [];
        $casheaInitial = 0;
        $casheaFinanced = 0;
        $totalReceived = 0;
        $cashBsTotal = 0;
        $expected = [
            'cash' => 0.0,
            'cash_bs' => 0.0,
            'punto' => 0.0,
            'pagomovil' => 0.0,
            'cashea' => 0.0,
            'other' => 0.0,
        ];

        if ($activeShift) {
            $payments = Payment::where('cash_shift_id', $activeShift->id)->get();
            foreach ($payments as $payment) {
                $method = $payment->method;
                $amount = (float) $payment->amount;
                $paymentSummary[$method] = ($paymentSummary[$method] ?? 0) + $amount;
                $totalReceived += $amount;
                if ($method === 'cash_bs') {
                    $cashBsTotal += (float) ($payment->amount_bs ?? 0);
                }
                if ($method === 'cashea') {
                    $casheaInitial += $amount;
                    $casheaFinanced += (float) ($payment->cashea_financed_amount ?? 0);
                }
            }
            $expected = self::expectedByMethod($activeShift);
        }

        $canManageAllShifts = $user?->hasAnyRole(['admin', 'supervisor']) ?? false;
        $openShifts = $canManageAllShifts
            ? CashShift::where('is_active', true)->with(['user', 'salesLocation'])->latest('opened_at')->get()
            : collect();
        $recentShifts = $canManageAllShifts
            ? CashShift::where('is_active', false)->with(['user', 'salesLocation'])->latest('closed_at')->limit(10)->get()
            : collect();

        return view('cash_shifts.index', compact(
            'activeShift', 'salesLocations', 'paymentSummary',
            'casheaInitial', 'casheaFinanced', 'totalReceived', 'cashBsTotal', 'expected',
            'canManageAllShifts', 'openShifts', 'recentShifts'
        ));
    }

    public function open(Request $request)
    {
        $data = $request->validate([
            'opening_amount' => 'required|numeric|min:0',
            'sales_location_id' => 'required|exists:sales_locations,id',
        ]);

        if (CashShift::activeFor(Auth::user())) {
            return redirect()->route('pos.index')->with('error', 'Ya tienes un turno de caja abierto.');
        }

        CashShift::create([
            'user_id' => Auth::id(),
            'sales_location_id' => $data['sales_location_id'],
            'opening_amount' => $data['opening_amount'],
            'is_active' => true,
        ]);

        return redirect()->route('pos.index')->with('success', 'Turno de caja abierto.');
    }

    public function close(Request $request)
    {
        $data = $request->validate([
            'closing_amount' => 'nullable|numeric|min:0',
            'counted_cash' => 'nullable|numeric|min:0',
            'counted_cash_bs' => 'nullable|numeric|min:0',
            'counted_punto' => 'nullable|numeric|min:0',
            'counted_pagomovil' => 'nullable|numeric|min:0',
            'counted_cashea' => 'nullable|numeric|min:0',
            'counted_other' => 'nullable|numeric|min:0',
        ]);

        $shift = CashShift::activeFor(Auth::user());
        if ($shift) {
            $expected = self::expectedByMethod($shift);
            $rate = (float) (\App\Services\ExchangeRateService::getRateForDate(now()) ?: 0);

            // Lo contado en USD: efectivo Bs se convierte con la tasa del día
            $countedUsd = (float) ($data['counted_cash'] ?? 0)
                + (float) ($data['counted_punto'] ?? 0)
                + (float) ($data['counted_pagomovil'] ?? 0)
                + (float) ($data['counted_cashea'] ?? 0)
                + (float) ($data['counted_other'] ?? 0)
                + ($rate > 0 ? round((float) ($data['counted_cash_bs'] ?? 0) / $rate, 2) : 0);

            $countedProvided = collect($data)->only([
                'counted_cash', 'counted_cash_bs', 'counted_punto',
                'counted_pagomovil', 'counted_cashea', 'counted_other',
            ])->filter(fn ($v) => $v !== null)->isNotEmpty();

            $expectedUsd = $expected['cash']
                + $expected['punto']
                + $expected['pagomovil']
                + $expected['cashea']
                + $expected['other']
                + ($rate > 0 ? round($expected['cash_bs'] / $rate, 2) : 0);

            $difference = $countedProvided ? round($countedUsd - $expectedUsd, 2) : null;

            $shift->update([
                'closed_at' => now(),
                'closing_amount' => $data['closing_amount'] ?? ($data['counted_cash'] ?? null),
                'counted_cash' => $data['counted_cash'] ?? null,
                'counted_cash_bs' => $data['counted_cash_bs'] ?? null,
                'counted_punto' => $data['counted_punto'] ?? null,
                'counted_pagomovil' => $data['counted_pagomovil'] ?? null,
                'counted_cashea' => $data['counted_cashea'] ?? null,
                'counted_other' => $data['counted_other'] ?? null,
                'difference' => $difference,
                'is_active' => false,
            ]);

            $message = 'Turno de caja cerrado.';
            if ($difference !== null) {
                $message .= abs($difference) <= 0.005
                    ? ' La caja cuadró.'
                    : ' Diferencia: $ ' . number_format($difference, 2) . ($difference > 0 ? ' (sobra)' : ' (falta)') . '.';
            }

            return redirect()->route('cash-shifts.index')->with('success', $message);
        }

        return redirect()->route('cash-shifts.index')->with('error', 'No tienes un turno de caja abierto.');
    }

    /**
     * Lo esperado por forma de pago según los pagos del turno, en la moneda de conteo:
     * efectivo Bs en bolívares, el resto en USD.
     */
    public static function expectedByMethod(CashShift $shift): array
    {
        $payments = \App\Models\Payment::where('cash_shift_id', $shift->id)->get();

        $expected = [
            'cash' => 0.0,
            'cash_bs' => 0.0,
            'punto' => 0.0,
            'pagomovil' => 0.0,
            'cashea' => 0.0,
            'other' => 0.0,
        ];

        foreach ($payments as $payment) {
            $method = $payment->method;
            $amount = (float) $payment->amount;

            $expected['cash'] += $amount;
            if ($method === 'cash_bs') {
                $expected['cash'] -= $amount;
                $expected['cash_bs'] += (float) ($payment->amount_bs ?? 0);
            } elseif (in_array($method, ['card', 'punto'], true)) {
                $expected['punto'] += $amount;
                $expected['cash'] -= $amount;
            } elseif (in_array($method, ['pagomovil', 'transfer'], true)) {
                $expected['pagomovil'] += $amount;
                $expected['cash'] -= $amount;
            } elseif ($method === 'cashea') {
                $expected['cashea'] += $amount;
                $expected['cash'] -= $amount;
            } else {
                $expected['other'] += $amount;
                $expected['cash'] -= $amount;
            }
        }

        return array_map(fn ($v) => round($v, 2), $expected);
    }
}
