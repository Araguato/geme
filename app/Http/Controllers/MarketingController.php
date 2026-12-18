<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\Party;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CustomerInsightsService;
use App\Services\ExchangeRateService;
use App\Services\Marketing\ContactImporter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Marketing / CRM (admin y supervisor): segmentos de clientes, grupos, importación de contactos,
 * ficha de cliente y campañas de WhatsApp con productos del catálogo.
 * Las campañas y exportaciones solo incluyen clientes con consentimiento de marketing.
 */
class MarketingController extends Controller
{
    protected function filters(Request $request): array
    {
        return $request->validate([
            'segmento' => 'nullable|in:' . implode(',', array_keys(CustomerInsightsService::SEGMENTS)),
            'category_id' => 'nullable|integer|exists:categories,id',
            'group_id' => 'nullable|integer|exists:customer_groups,id',
            'q' => 'nullable|string|max:100',
            'con_consentimiento' => 'nullable|boolean',
            'mensaje' => 'nullable|string|max:2000',
        ]);
    }

    protected function filtered(CustomerInsightsService $insights, array $f, bool $forceOptIn = false): Collection
    {
        $rows = $insights->customers();

        if (!empty($f['segmento'])) {
            $rows = $rows->filter(fn ($r) => in_array($f['segmento'], $r['segments'], true));
        }
        if (!empty($f['group_id'])) {
            $gid = (int) $f['group_id'];
            $rows = $rows->filter(fn ($r) => in_array($gid, $r['group_ids'] ?? [], true));
        }
        if (!empty($f['category_id'])) {
            $ids = array_flip($insights->customerIdsForCategory((int) $f['category_id']));
            $rows = $rows->filter(fn ($r) => isset($ids[$r['id']]));
        }
        if (!empty($f['q'])) {
            $q = mb_strtolower(trim($f['q']));
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower($r['name'] . ' ' . $r['document'] . ' ' . $r['phone'] . ' ' . $r['email']), $q));
        }
        if ($forceOptIn || !empty($f['con_consentimiento'])) {
            $rows = $rows->filter(fn ($r) => $r['opt_in']);
        }

        return $rows->values();
    }

    public function index(Request $request, CustomerInsightsService $insights)
    {
        $f = $this->filters($request);
        $rows = $this->filtered($insights, $f);

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 50;
        $paginated = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $all = $insights->customers();
        $groups = CustomerGroup::withCount(['parties' => fn ($q) => $q->where('type', 'customer')])
            ->orderBy('name')
            ->get();

        $catalogProducts = Product::publicCatalog()
            ->whereNull('parent_product_id')
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'price', 'tax_rate', 'is_tax_inclusive', 'category_id'])
            ->map(function (Product $p) {
                $price = (float) $p->price;
                $taxRate = (float) $p->tax_rate;
                $finalPrice = (!$p->is_tax_inclusive && $taxRate > 0)
                    ? round($price * (1 + $taxRate / 100), 2)
                    : round($price, 2);

                return [
                    'id' => $p->id,
                    'sku' => (string) ($p->sku ?? ''),
                    'name' => $p->name,
                    'category_id' => $p->category_id,
                    'category' => $p->category?->name ?? 'Sin categoría',
                    'price' => round($price, 2),
                    'final_price' => $finalPrice,
                    'tax_rate' => $taxRate,
                    'is_tax_inclusive' => (bool) $p->is_tax_inclusive,
                    'url' => route('catalog.show', $p),
                ];
            })
            ->values()
            ->all();

        $bcvRate = (float) ExchangeRateService::getRateForDate(now());
        $businessName = trim((string) Setting::get('business_name', config('app.name', 'GEME'))) ?: 'GEME';

        return view('marketing.index', [
            'filters' => $f,
            'customers' => $paginated,
            'filteredCount' => $rows->count(),
            'filteredOptIn' => $rows->where('opt_in', true)->count(),
            'segments' => CustomerInsightsService::SEGMENTS,
            'segmentCounts' => $insights->segmentCounts(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'groups' => $groups,
            'groupColors' => CustomerGroup::COLORS,
            'catalogProducts' => $catalogProducts,
            'bcvRate' => $bcvRate,
            'catalogUrl' => route('catalog.index'),
            'businessName' => $businessName,
            'importReport' => session('marketing_import_report'),
            'totals' => [
                'customers' => $all->count(),
                'buyers' => $all->where('orders', '>', 0)->count(),
                'opt_in' => $all->where('opt_in', true)->count(),
            ],
            'identified' => $insights->identifiedShare(),
            'message' => $f['mensaje'] ?? '',
        ]);
    }

    public function show(Party $party, CustomerInsightsService $insights)
    {
        abort_unless($party->type === 'customer', 404);

        $stats = $insights->customers()->firstWhere('id', $party->id);

        $orders = Order::where('customer_party_id', $party->id)
            ->with('user:id,name')
            ->withCount('items')
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        $topProducts = DB::table('orders as o')
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->where('o.customer_party_id', $party->id)
            ->where('o.status', 'completed')
            ->groupBy('oi.product_id', 'oi.name')
            ->selectRaw('oi.name, SUM(oi.quantity) as qty, SUM(oi.total - oi.tax_amount) as net, COUNT(DISTINCT o.id) as times, MAX(o.created_at) as last_at')
            ->orderByDesc('net')
            ->limit(10)
            ->get();

        $monthly = DB::table('orders')
            ->where('customer_party_id', $party->id)
            ->where('status', 'completed')
            ->where('created_at', '>=', now()->subMonths(11)->startOfMonth())
            ->get(['created_at', 'subtotal'])
            ->groupBy(fn ($o) => substr((string) $o->created_at, 0, 7))
            ->map(fn ($g) => round($g->sum('subtotal'), 2));

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $key = now()->subMonthsNoOverflow($i)->format('Y-m');
            $months[$key] = (float) ($monthly[$key] ?? 0);
        }

        return view('marketing.show', [
            'party' => $party,
            'stats' => $stats,
            'orders' => $orders,
            'topProducts' => $topProducts,
            'months' => $months,
            'segments' => CustomerInsightsService::SEGMENTS,
            'whatsapp' => CustomerInsightsService::whatsappNumber($party->phone),
            'allGroups' => CustomerGroup::orderBy('name')->get(),
            'customerGroupIds' => $party->groups()->pluck('customer_groups.id')->all(),
        ]);
    }

    public function consent(Request $request, Party $party)
    {
        abort_unless($party->type === 'customer', 404);
        $data = $request->validate(['opt_in' => 'required|boolean']);

        $before = ['marketing_opt_in' => $party->marketing_opt_in];
        $party->setMarketingConsent((bool) $data['opt_in'], 'ficha');

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $data['opt_in'] ? 'marketing.consent.grant' : 'marketing.consent.revoke',
            'entity_type' => 'party',
            'entity_id' => $party->id,
            'description' => ($data['opt_in'] ? 'Registró' : 'Retiró') . ' el consentimiento de marketing del cliente',
            'data_before' => $before,
            'data_after' => ['marketing_opt_in' => (bool) $data['opt_in']],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return back()->with('success', $data['opt_in']
            ? 'Consentimiento registrado: el cliente podrá recibir promociones.'
            : 'Consentimiento retirado: el cliente ya no aparecerá en campañas ni exportaciones.');
    }

    public function storeGroup(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80|unique:customer_groups,name',
            'color' => 'nullable|in:' . implode(',', array_keys(CustomerGroup::COLORS)),
            'description' => 'nullable|string|max:255',
        ]);

        $group = CustomerGroup::create([
            'name' => trim($data['name']),
            'color' => $data['color'] ?? 'primary',
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'marketing.group.create',
            'entity_type' => 'customer_group',
            'entity_id' => $group->id,
            'description' => 'Creó el grupo de clientes: ' . $group->name,
            'data_after' => ['name' => $group->name, 'color' => $group->color],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return back()->with('success', "Grupo «{$group->name}» creado.");
    }

    public function destroyGroup(Request $request, CustomerGroup $group)
    {
        $name = $group->name;
        $id = $group->id;
        $group->delete();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'marketing.group.delete',
            'entity_type' => 'customer_group',
            'entity_id' => $id,
            'description' => 'Eliminó el grupo de clientes: ' . $name,
            'data_before' => ['name' => $name],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return back()->with('success', "Grupo «{$name}» eliminado (los clientes no fueron borrados).");
    }

    public function syncCustomerGroups(Request $request, Party $party)
    {
        abort_unless($party->type === 'customer', 404);
        $data = $request->validate([
            'group_ids' => 'nullable|array',
            'group_ids.*' => 'integer|exists:customer_groups,id',
        ]);

        $ids = array_map('intval', $data['group_ids'] ?? []);
        $before = $party->groups()->pluck('customer_groups.id')->all();
        $party->groups()->sync($ids);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'marketing.customer.groups',
            'entity_type' => 'party',
            'entity_id' => $party->id,
            'description' => 'Actualizó los grupos del cliente',
            'data_before' => ['group_ids' => $before],
            'data_after' => ['group_ids' => $ids],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return back()->with('success', 'Grupos del cliente actualizados.');
    }

    public function bulkAction(Request $request)
    {
        $data = $request->validate([
            'party_ids' => 'required|array|min:1',
            'party_ids.*' => 'integer|exists:parties,id',
            'action' => 'required|in:attach_group,detach_group,grant_opt_in,revoke_opt_in',
            'group_id' => 'required_if:action,attach_group,detach_group|nullable|integer|exists:customer_groups,id',
        ]);

        $parties = Party::customers()->whereIn('id', $data['party_ids'])->get();
        if ($parties->isEmpty()) {
            return back()->with('error', 'No se seleccionaron clientes válidos.');
        }

        $action = $data['action'];
        $group = !empty($data['group_id']) ? CustomerGroup::find($data['group_id']) : null;

        foreach ($parties as $party) {
            if ($action === 'attach_group' && $group) {
                $party->groups()->syncWithoutDetaching([$group->id]);
            } elseif ($action === 'detach_group' && $group) {
                $party->groups()->detach($group->id);
            } elseif ($action === 'grant_opt_in') {
                if (!$party->marketing_opt_in) {
                    $party->setMarketingConsent(true, 'lote');
                }
            } elseif ($action === 'revoke_opt_in') {
                if ($party->marketing_opt_in) {
                    $party->setMarketingConsent(false, 'lote');
                }
            }
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'marketing.bulk.' . $action,
            'entity_type' => 'marketing',
            'description' => sprintf('Acción masiva (%s) aplicada a %d clientes', $action, $parties->count()),
            'data_after' => [
                'action' => $action,
                'count' => $parties->count(),
                'group_id' => $group?->id,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        $msg = match ($action) {
            'attach_group' => sprintf('%d clientes añadidos al grupo «%s».', $parties->count(), $group->name),
            'detach_group' => sprintf('%d clientes quitados del grupo «%s».', $parties->count(), $group->name),
            'grant_opt_in' => sprintf('%d clientes marcados con consentimiento de promociones.', $parties->count()),
            'revoke_opt_in' => sprintf('Consentimiento retirado a %d clientes.', $parties->count()),
        };

        return back()->with('success', $msg);
    }

    public function importContacts(Request $request, ContactImporter $importer)
    {
        $data = $request->validate([
            'file' => ['nullable', 'file', 'max:5120', 'extensions:vcf,csv,txt'],
            'contacts_text' => ['nullable', 'string', 'max:200000'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['integer', 'exists:customer_groups,id'],
            'new_group_name' => ['nullable', 'string', 'max:80'],
            'opt_in' => ['nullable', 'boolean'],
        ]);

        $hasFile = $request->hasFile('file');
        $text = trim((string) ($data['contacts_text'] ?? ''));

        if (!$hasFile && $text === '') {
            return back()->withErrors(['file' => 'Sube un archivo (.vcf o .csv) o pega al menos un contacto en el cuadro de texto.']);
        }

        $groupIds = array_map('intval', $data['group_ids'] ?? []);
        $newGroupName = trim((string) ($data['new_group_name'] ?? ''));
        if ($newGroupName !== '') {
            $created = CustomerGroup::firstOrCreate(
                ['name' => $newGroupName],
                ['color' => 'success']
            );
            $groupIds[] = $created->id;
        }
        $groupIds = array_values(array_unique($groupIds));
        $optIn = $request->boolean('opt_in');

        if ($hasFile) {
            $file = $request->file('file');
            $report = $importer->importFromFile($file->getRealPath(), $file->getClientOriginalName(), $groupIds, $optIn);
            $source = $file->getClientOriginalName();
        } else {
            $report = $importer->importFromText($text, $groupIds, $optIn);
            $source = 'pegado rápido';
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'marketing.contacts.import',
            'entity_type' => 'marketing',
            'description' => sprintf(
                'Importó contactos (%s): %d nuevos, %d actualizados, %d omitidos',
                $source,
                $report['creados'],
                $report['actualizados'],
                $report['omitidos']
            ),
            'data_after' => [
                'source' => $source,
                'creados' => $report['creados'],
                'actualizados' => $report['actualizados'],
                'omitidos' => $report['omitidos'],
                'grupos_creados' => $report['grupos_creados'],
                'opt_in' => $optIn,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return redirect()->route('marketing.index')->with('marketing_import_report', $report);
    }

    public function export(Request $request, CustomerInsightsService $insights): StreamedResponse
    {
        $f = $this->filters($request);
        // Exportación: siempre solo clientes con consentimiento
        $rows = $this->filtered($insights, $f, true);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'marketing.export',
            'entity_type' => 'marketing',
            'description' => sprintf('Exportó %d clientes con consentimiento para campaña', $rows->count()),
            'data_after' => array_diff_key($f, ['mensaje' => true]) + ['count' => $rows->count()],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        $segmentLabels = array_map(fn ($s) => $s['label'], CustomerInsightsService::SEGMENTS);
        $filename = 'clientes_campana_' . ($f['segmento'] ?? 'todos') . '_' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($rows, $segmentLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nombre', 'Teléfono', 'WhatsApp', 'Correo', 'Grupos', 'Segmentos', 'Compras', 'Última compra', 'Categoría favorita', 'Consentimiento desde'], ';');
            foreach ($rows as $r) {
                fputcsv($out, array_map([$this, 'safeCsv'], [
                    $r['name'],
                    $r['phone'],
                    CustomerInsightsService::whatsappNumber($r['phone']),
                    $r['email'],
                    implode(', ', array_map(fn ($g) => $g['name'], $r['groups'] ?? [])),
                    implode(', ', array_map(fn ($s) => $segmentLabels[$s] ?? $s, $r['segments'])),
                    (string) $r['orders'],
                    $r['last_at']?->format('d/m/Y'),
                    $r['favorite_category'],
                    $r['opt_in_at']?->format('d/m/Y'),
                ]), ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita inyección de fórmulas al abrir el CSV en Excel. */
    public function safeCsv($v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }
}
