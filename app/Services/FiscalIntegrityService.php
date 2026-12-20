<?php

namespace App\Services;

use App\Models\Order;
use App\Models\CreditNote;
use App\Models\FiscalLedger;

class FiscalIntegrityService
{
    /**
     * Encadena y firma una orden finalizada (snapshot inmutable de creación).
     */
    public static function signFinalOrder(Order $order): void
    {
        if (!$order->id || $order->hash_actual) {
            return;
        }

        $previousHash = Order::where('id', '<', $order->id)
            ->whereNotNull('hash_actual')
            ->orderByDesc('id')
            ->value('hash_actual');

        $hashActual = self::computeOrderHash($order, $previousHash);

        $order->forceFill([
            'hash_anterior' => $previousHash,
            'hash_actual' => $hashActual,
        ])->saveQuietly();
    }

    /**
     * Encadena y firma una nota de crédito emitida.
     */
    public static function signCreditNote(CreditNote $creditNote): void
    {
        if (!$creditNote->id || $creditNote->hash_actual) {
            return;
        }

        $previousHash = CreditNote::where('id', '<', $creditNote->id)
            ->whereNotNull('hash_actual')
            ->orderByDesc('id')
            ->value('hash_actual');

        $hashActual = self::computeCreditNoteHash($creditNote, $previousHash);

        $creditNote->forceFill([
            'hash_anterior' => $previousHash,
            'hash_actual' => $hashActual,
        ])->saveQuietly();
    }

    public static function recalculateLedgerChainFrom(?int $startId = null): void
    {
        $query = FiscalLedger::orderBy('id');

        if ($startId) {
            $query->where('id', '>=', $startId);
            $previousHash = FiscalLedger::where('id', '<', $startId)
                ->whereNotNull('fiscal_hash')
                ->orderByDesc('id')
                ->value('fiscal_hash');
        } else {
            $previousHash = null;
        }

        $entries = $query->get();

        foreach ($entries as $entry) {
            $hashActual = self::computeLedgerHash($entry, $previousHash);

            $entry->previous_hash = $previousHash;
            $entry->fiscal_hash = $hashActual;
            $entry->save();

            $previousHash = $hashActual;
        }
    }

    /**
     * Verifica la integridad de la cadena SHA-256 completa del Libro Electrónico.
     *
     * @return array{valid: bool, checked: int, broken_id: ?int}
     */
    public static function verifyLedgerChain(): array
    {
        $entries = FiscalLedger::orderBy('id')->get();
        $previousHash = null;
        $checked = 0;

        foreach ($entries as $entry) {
            $checked++;
            $expected = self::computeLedgerHash($entry, $previousHash);

            if ($entry->previous_hash !== $previousHash || $entry->fiscal_hash !== $expected) {
                return ['valid' => false, 'checked' => $checked, 'broken_id' => $entry->id];
            }

            $previousHash = $entry->fiscal_hash;
        }

        return ['valid' => true, 'checked' => $checked, 'broken_id' => null];
    }

    /**
     * Verifica la integridad de la cadena SHA-256 de órdenes firmadas.
     *
     * @return array{valid: bool, checked: int, broken_id: ?int}
     */
    public static function verifyOrdersChain(): array
    {
        $orders = Order::whereNotNull('hash_actual')->orderBy('id')->get();
        $previousHash = null;
        $checked = 0;

        foreach ($orders as $order) {
            $checked++;
            $expected = self::computeOrderHash($order, $previousHash);

            if ($order->hash_anterior !== $previousHash || $order->hash_actual !== $expected) {
                return ['valid' => false, 'checked' => $checked, 'broken_id' => $order->id];
            }

            $previousHash = $order->hash_actual;
        }

        return ['valid' => true, 'checked' => $checked, 'broken_id' => null];
    }

    /**
     * Verifica la integridad de la cadena SHA-256 de notas de crédito firmadas.
     *
     * @return array{valid: bool, checked: int, broken_id: ?int}
     */
    public static function verifyCreditNotesChain(): array
    {
        $notes = CreditNote::whereNotNull('hash_actual')->orderBy('id')->get();
        $previousHash = null;
        $checked = 0;

        foreach ($notes as $note) {
            $checked++;
            $expected = self::computeCreditNoteHash($note, $previousHash);

            if ($note->hash_anterior !== $previousHash || $note->hash_actual !== $expected) {
                return ['valid' => false, 'checked' => $checked, 'broken_id' => $note->id];
            }

            $previousHash = $note->hash_actual;
        }

        return ['valid' => true, 'checked' => $checked, 'broken_id' => null];
    }

    private static function computeOrderHash(Order $order, ?string $previousHash): string
    {
        $payload = [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'subtotal' => round((float) ($order->subtotal ?? 0), 2),
            'tax' => round((float) ($order->tax ?? 0), 2),
            'total' => round((float) ($order->total ?? 0), 2),
            'exchange_rate' => $order->exchange_rate !== null ? round((float) $order->exchange_rate, 6) : null,
            'created_at' => optional($order->created_at)->toIso8601String(),
        ];

        $hashBase = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', ($previousHash ?? '') . '|' . $hashBase);
    }

    private static function computeCreditNoteHash(CreditNote $creditNote, ?string $previousHash): string
    {
        $payload = [
            'id' => $creditNote->id,
            'number' => $creditNote->number,
            'order_id' => $creditNote->order_id,
            'amount' => round((float) ($creditNote->amount ?? 0), 2),
            'affected_document_number' => $creditNote->affected_document_number,
            'reason' => $creditNote->reason,
            'created_at' => optional($creditNote->created_at)->toIso8601String(),
        ];

        $hashBase = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', ($previousHash ?? '') . '|' . $hashBase);
    }

    private static function computeLedgerHash(FiscalLedger $entry, ?string $previousHash): string
    {
        $payload = [
            'id' => $entry->id,
            'entry_type' => $entry->entry_type,
            'document_date' => optional($entry->document_date)->toDateString(),
            'document_number' => $entry->document_number,
            'control_number' => $entry->control_number,
            'partner_tax_id' => $entry->partner_tax_id,
            'taxable_amount' => (float) ($entry->taxable_amount ?? 0),
            'exempt_amount' => (float) ($entry->exempt_amount ?? 0),
            'tax_amount' => (float) ($entry->tax_amount ?? 0),
            'total_amount' => (float) ($entry->total_amount ?? 0),
            'withholding_amount' => (float) ($entry->withholding_amount ?? 0),
            'created_at' => optional($entry->created_at)->toIso8601String(),
        ];

        $hashBase = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', ($previousHash ?? '') . '|' . $hashBase);
    }
}
