<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InventoryBookClosure;
use App\Models\Setting;
use App\Services\InventoryBook\InventoryBookService;
use App\Services\InventoryBook\MovementClassifier;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Libro de entradas y salidas de inventario (art. 177 Reglamento LISR). */
class InventoryBookController extends Controller
{
    public const CLOSE_ROLES = ['admin', 'supervisor', 'contable'];

    private function periodFrom(Request $request): string
    {
        $period = (string) $request->query('period', now()->subMonthNoOverflow()->format('Y-m'));
        InventoryBookService::period($period); // valida

        return $period;
    }

    /** Libro del mes: el cierre congelado si existe, si no el cálculo en vivo. */
    private function bookFor(string $period): array
    {
        $closure = InventoryBookClosure::activeFor($period);
        if ($closure) {
            $book = json_decode($closure->snapshot, true);
            $book['warnings'] = [];
            [$from, $to] = InventoryBookService::period($period);
            $book['from'] = $from->toDateString();
            $book['to'] = $to->toDateString();

            return [$book, $closure];
        }

        return [InventoryBookService::build($period), null];
    }

    public function index(Request $request)
    {
        $period = $this->periodFrom($request);
        [$book, $closure] = $this->bookFor($period);
        $verification = $closure ? InventoryBookService::verify($closure) : null;

        return view('inventory-book.index', [
            'period' => $period,
            'book' => $book,
            'closure' => $closure,
            'verification' => $verification,
            'history' => InventoryBookClosure::with(['closedBy:id,name', 'reopenedBy:id,name'])->where('period', $period)->orderByDesc('id')->get(),
            'canClose' => $request->user()->hasAnyRole(self::CLOSE_ROLES),
            'canReopen' => $request->user()->hasRole('admin'),
            'company' => $this->company(),
        ]);
    }

    public function print(Request $request)
    {
        $period = $this->periodFrom($request);
        [$book, $closure] = $this->bookFor($period);

        return view('inventory-book.print', [
            'period' => $period,
            'book' => $book,
            'closure' => $closure,
            'detail' => $request->boolean('detalle') ? InventoryBookService::detail($period) : null,
            'company' => $this->company(),
            'startFolio' => max(1, (int) $request->query('folio', 1)),
        ]);
    }

    public function csv(Request $request)
    {
        $period = $this->periodFrom($request);
        [$book] = $this->bookFor($period);
        $n = fn ($v, $d = 2) => number_format((float) $v, $d, ',', '');

        $header = ['Código', 'Producto', 'Unidad',
            'Inicial cant.', 'Inicial USD', 'Inicial Bs',
            'Entradas cant.', 'Entradas USD', 'Entradas Bs',
            'Salidas cant.', 'Salidas USD', 'Salidas Bs',
            'Retiros cant.', 'Retiros USD', 'Retiros Bs',
            'Autoconsumo cant.', 'Autoconsumo USD', 'Autoconsumo Bs',
            'Final cant.', 'Final USD', 'Final Bs (histórico)', 'Costo unit. USD', 'Final Bs a tasa de cierre'];
        $rows = [];
        foreach ($book['rows'] as $r) {
            $line = [$r['code'], $r['name'], $r['unit']];
            foreach (['initial', 'entrada', 'salida', 'retiro', 'autoconsumo'] as $c) {
                array_push($line, $n($r[$c]['qty'], 3), $n($r[$c]['usd']), $n($r[$c]['bs']));
            }
            array_push($line, $n($r['final']['qty'], 3), $n($r['final']['usd']), $n($r['final']['bs']), $n($r['unit_cost_usd'], 4), $n($r['final_bs_closing']));
            $rows[] = $line;
        }
        $t = $book['totals'];
        $total = ['', 'TOTALES', ''];
        foreach (['initial', 'entrada', 'salida', 'retiro', 'autoconsumo'] as $c) {
            array_push($total, '', $n($t[$c]['usd']), $n($t[$c]['bs']));
        }
        array_push($total, '', $n($t['final']['usd']), $n($t['final']['bs']), '', $n($t['final_bs_closing']));
        $rows[] = $total;

        return $this->stream("libro-inventario-{$period}.csv", $header, $rows, $period, $book['closing_rate']);
    }

    public function csvDetail(Request $request)
    {
        $period = $this->periodFrom($request);
        $n = fn ($v, $d = 2) => number_format((float) $v, $d, ',', '');
        $header = ['Fecha', 'Código', 'Producto', 'Tipo', 'Columna', 'Motivo', 'Observación', 'Documento', 'Depósito', 'Cantidad', 'Costo unit. USD', 'Total USD', 'Tasa BCV', 'Total Bs', 'Usuario'];
        $rows = InventoryBookService::detail($period)->map(fn ($d) => [
            $d['date'], $d['code'], $d['product'], $d['category'], ucfirst($d['column']), $d['reason'], $d['notes'], $d['document'], $d['warehouse'],
            $n($d['qty'], 3), $n($d['unit_cost_usd'], 4), $n($d['total_usd']), $n($d['rate'], 4), $n($d['total_bs']), $d['user'],
        ])->all();

        return $this->stream("libro-inventario-{$period}-detalle.csv", $header, $rows, $period, null);
    }

    public function close(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(self::CLOSE_ROLES), 403);
        $data = $request->validate(['period' => ['required', 'string']]);
        $book = InventoryBookService::build($data['period']);
        $blocking = array_filter($book['warnings'], fn ($w) => $w['level'] === 'danger');
        if ($blocking && !$request->boolean('confirm_warnings')) {
            throw ValidationException::withMessages(['period' => 'Hay avisos graves (tasas BCV faltantes). Corrígelos o confirma el cierre de todos modos.']);
        }

        $closure = InventoryBookService::close($data['period'], $request->user());
        $this->audit($request, 'inventory_book_closed', $closure, "Cierre del libro de inventario {$closure->period}", null, ['hash' => $closure->hash]);

        return redirect()->route('inventory-book.index', ['period' => $closure->period])
            ->with('success', "Libro de {$closure->period} cerrado. Huella: " . substr($closure->hash, 0, 16) . '…');
    }

    public function reopen(Request $request, InventoryBookClosure $closure)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['reopen_reason' => ['required', 'string', 'min:10', 'max:500']]);
        if ($closure->reopened_at) {
            return back()->with('error', 'Ese cierre ya fue reabierto.');
        }

        $closure->update([
            'reopened_by' => $request->user()->id,
            'reopened_at' => now(),
            'reopen_reason' => $data['reopen_reason'],
        ]);
        $this->audit($request, 'inventory_book_reopened', $closure, "Reapertura del libro de inventario {$closure->period}: {$data['reopen_reason']}", ['hash' => $closure->hash], null);

        return redirect()->route('inventory-book.index', ['period' => $closure->period])
            ->with('success', "Libro de {$closure->period} reabierto. El cierre anterior queda en el historial.");
    }

    private function stream(string $filename, array $header, array $rows, string $period, $closingRate)
    {
        $company = $this->company();

        return response()->streamDownload(function () use ($header, $rows, $company, $period, $closingRate) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $put = fn ($line) => fputcsv($out, array_map([$this, 'safeCsv'], $line), ';');
            $put(['Registro de entradas y salidas de inventario']);
            $put([$company['name'], 'RIF ' . $company['rif']]);
            $put(['Período', $period, 'Tasa BCV al cierre', $closingRate !== null ? number_format((float) $closingRate, 4, ',', '') : '']);
            $put([]);
            $put($header);
            foreach ($rows as $row) {
                $put($row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita inyección de fórmulas al abrir el CSV en Excel. */
    public function safeCsv($v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) && !is_numeric(str_replace(',', '.', $v)) ? "'" . $v : $v;
    }

    private function company(): array
    {
        return [
            'name' => Setting::get('business_name') ?: Setting::get('company_name', config('app.name')),
            'rif' => Setting::get('company_tax_id', ''),
            'address' => Setting::get('company_address', ''),
        ];
    }

    private function audit(Request $request, string $action, InventoryBookClosure $closure, string $description, ?array $before, ?array $after): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'InventoryBookClosure',
            'entity_id' => $closure->id,
            'description' => $description,
            'data_before' => $before,
            'data_after' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
