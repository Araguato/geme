<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierProductAlias;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupplierInvoiceOcrAndAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->category = Category::create(['name' => 'Abarrotes', 'is_active' => true]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    private function supplier(string $name, ?string $rif = null, ?string $phone = null): Supplier
    {
        $party = Party::create([
            'type' => 'supplier',
            'name' => $name,
            'document_type' => $rif ? 'RIF' : null,
            'document_number' => $rif,
            'phone' => $phone,
            'is_active' => true,
        ]);

        return Supplier::create([
            'party_id' => $party->id,
        ]);
    }

    public function test_can_attach_private_pdf_and_restricts_access_by_role_and_invoice(): void
    {
        $admin = $this->user('admin');
        $contable = $this->user('contable');
        $cajero = $this->user('cajero');
        $supplier = $this->supplier('Coca-Cola FEMSA', 'J-30383621-6');

        $pdf = UploadedFile::fake()->create('31FP9642063.pdf', 64, 'application/pdf');

        $res = $this->actingAs($admin)->post(route('supplier-invoices.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => '31FP9642063',
            'control_number' => '00-04153169',
            'support_type' => 'factura',
            'date' => '2026-12-10',
            'due_date' => '2026-12-17',
            'currency' => 'USD',
            'amount_usd' => 31.34,
            'bcv_rate_at_issue' => 938.4037,
            'attachment' => $pdf,
            'items' => [
                ['description' => '102 COCA-COLA 1.25LT RGB', 'unit' => 'unidad', 'quantity' => 1, 'unit_cost' => 3.45, 'tax_rate' => 16],
            ],
        ]);

        $res->assertRedirect();
        $invoice = SupplierInvoice::firstOrFail();
        $attachment = $invoice->attachments()->first();

        $this->assertNotNull($attachment);
        $this->assertSame('31FP9642063.pdf', $attachment->filename);
        Storage::disk('local')->assertExists($attachment->path);

        // Admin y contable pueden ver el adjunto; cajero no
        $this->actingAs($admin)->get(route('supplier-invoices.attachments.show', [$invoice, $attachment]))->assertOk();
        $this->actingAs($contable)->get(route('supplier-invoices.attachments.show', [$invoice, $attachment]))->assertOk();
        $this->actingAs($cajero)->get(route('supplier-invoices.attachments.show', [$invoice, $attachment]))->assertForbidden();

        // No se puede abrir el adjunto de una factura usando el ID de otra factura
        $other = SupplierInvoice::create([
            'supplier_id' => $supplier->id,
            'invoice_number' => 'OTRA-001',
            'date' => '2026-12-11',
            'currency' => 'USD',
            'amount_usd' => 10,
            'status' => 'pendiente',
        ]);
        $this->actingAs($admin)->get(route('supplier-invoices.attachments.show', [$other, $attachment]))->assertNotFound();
    }

    public function test_blocks_duplicate_invoice_number_for_same_supplier_unless_confirmed(): void
    {
        $admin = $this->user('admin');
        $supplier = $this->supplier('Global Confite', null, '04126332170');

        $payload = [
            'supplier_id' => $supplier->id,
            'invoice_number' => '00051018',
            'support_type' => 'nota_entrega',
            'date' => '2026-12-10',
            'currency' => 'USD',
            'amount_usd' => 95.38,
            'bcv_rate_at_issue' => 938.4037,
            'items' => [
                ['description' => '01122 JABON BONI', 'unit' => 'unidad', 'quantity' => 12, 'unit_cost' => 0.55, 'tax_rate' => 0],
            ],
        ];

        $this->actingAs($admin)->post(route('supplier-invoices.store'), $payload)->assertRedirect();
        $first = SupplierInvoice::firstOrFail();

        // Segundo intento con el mismo número -> bloqueado
        $this->actingAs($admin)->post(route('supplier-invoices.store'), $payload)
            ->assertSessionHasErrors('invoice_number');
        $this->assertSame(1, SupplierInvoice::count());

        // Editar la misma factura manteniendo su número -> permitido
        $this->actingAs($admin)->put(route('supplier-invoices.update', $first), $payload)->assertRedirect();

        // Confirmación explícita de duplicado -> permitido
        $this->actingAs($admin)->post(route('supplier-invoices.store'), $payload + ['confirm_duplicate' => 1])
            ->assertRedirect();
        $this->assertSame(2, SupplierInvoice::count());
    }

    public function test_learns_supplier_product_aliases_and_matches_them_on_next_ocr_extract(): void
    {
        $admin = $this->user('admin');
        $supplier = $this->supplier('Global Confite', null, '04126332170');
        $cubito = Product::create([
            'category_id' => $this->category->id,
            'name' => 'CUBITO CALDO DE POLLO EL CRIOLLO 556,50GR',
            'sku' => '7702354953805',
            'price' => 0.13,
            'cost' => 0.11,
            'default_unit' => 'unidad',
            'is_active' => true,
            'is_stock_tracked' => true,
        ]);

        // 1. Primera factura: el usuario vincula manualmente "02548 CUBITOS EL CRIOLLITO 53UND" con factor 53
        $this->actingAs($admin)->post(route('supplier-invoices.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => '00051018',
            'support_type' => 'nota_entrega',
            'date' => '2026-12-10',
            'currency' => 'USD',
            'amount_usd' => 5.57,
            'bcv_rate_at_issue' => 938.4037,
            'items' => [
                [
                    'product_id' => $cubito->id,
                    'description' => '02548 CUBITOS EL CRIOLLITO 53UND',
                    'unit' => 'unidad',
                    'unit_factor' => 53,
                    'quantity' => 1,
                    'unit_cost' => 5.57,
                    'tax_rate' => 0,
                ],
            ],
        ])->assertRedirect();

        $alias = SupplierProductAlias::where('supplier_id', $supplier->id)->where('supplier_code', '02548')->first();
        $this->assertNotNull($alias);
        $this->assertSame($cubito->id, $alias->product_id);
        $this->assertEquals(53.0, $alias->unit_factor);

        // 2. Segunda lectura OCR: reconoce proveedor por teléfono, aplica el alias con factor 53 y genera token de adjunto
        config()->set('invoice_ocr.local_ocr.url', 'http://srv-captain--geme-ocr:8000');
        config()->set('invoice_ocr.local_ocr.token', 'secret-token');

        Http::fake([
            'http://srv-captain--geme-ocr:8000/extract' => Http::response([
                'driver' => 'local_ocr',
                'elapsed_ms' => 4200,
                'extracted' => [
                    'source_mode' => 'rapidocr_clahe',
                    'support_type' => 'nota_entrega',
                    'invoice_number' => '00052000',
                    'control_number' => null,
                    'date' => '2026-12-18',
                    'due_date' => '2026-12-24',
                    'currency' => 'USD',
                    'rifs_detected' => [],
                    'phones_detected' => ['04126332170'],
                    'total_iva_doc' => 0.0,
                    'total_neto_doc' => 5.57,
                    'totals_match' => true,
                    'items_count' => 1,
                    'items_math_ok' => 1,
                    'items' => [
                        [
                            'supplier_code' => '02548',
                            'description' => 'CUBITOS EL CRIOLLITO 53UND',
                            'quantity' => 1,
                            'unit_cost' => 5.57,
                            'line_total' => 5.57,
                            'tax_rate' => 0,
                            'pack_size_hint' => 53,
                            'math_ok' => true,
                            'warning' => null,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $photo = UploadedFile::fake()->createWithContent('global_nueva.jpg', "\xFF\xD8\xFF\xE0fake-jpeg-bytes");
        $extract = $this->actingAs($admin)->postJson(route('supplier-invoices.extract'), ['file' => $photo])
            ->assertOk();

        $this->assertSame($supplier->id, $extract->json('supplier_match.id'));
        $this->assertNull($extract->json('duplicate_invoice'));
        $this->assertSame($cubito->id, $extract->json('extracted.items.0.product_id'));
        $this->assertSame('green', $extract->json('extracted.items.0.match_status'));
        $this->assertSame('alias', $extract->json('extracted.items.0.match_source'));
        $this->assertEquals(53, $extract->json('extracted.items.0.suggested_unit_factor'));

        // 3. Al guardar usando temp_attachment_token, la foto se adjunta automáticamente sin volver a subirla
        $token = $extract->json('temp_attachment_token');
        $this->assertNotEmpty($token);

        $this->actingAs($admin)->post(route('supplier-invoices.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => '00052000',
            'support_type' => 'nota_entrega',
            'date' => '2026-12-18',
            'currency' => 'USD',
            'amount_usd' => 5.57,
            'bcv_rate_at_issue' => 940.77,
            'temp_attachment_token' => $token,
            'items' => [
                ['product_id' => $cubito->id, 'description' => '02548 CUBITOS EL CRIOLLITO 53UND', 'unit' => 'unidad', 'unit_factor' => 53, 'quantity' => 1, 'unit_cost' => 5.57, 'tax_rate' => 0],
            ],
        ])->assertRedirect();

        $saved = SupplierInvoice::where('invoice_number', '00052000')->firstOrFail();
        $att = $saved->attachments()->first();
        $this->assertNotNull($att);
        $this->assertSame('global_nueva.jpg', $att->filename);
        Storage::disk('local')->assertExists($att->path);
    }

    public function test_ocr_extract_flags_note_to_fiscal_invoice_upgrade_and_degrades_when_unconfigured(): void
    {
        $admin = $this->user('admin');
        $supplier = $this->supplier('COCA-COLA FEMSA DE VENEZUELA, S.A.', 'J-30383621-6');

        // Sin configurar OCR -> devuelve 503 amigable
        config()->set('invoice_ocr.local_ocr.url', '');
        $pdf = UploadedFile::fake()->createWithContent('femsa.pdf', '%PDF-1.4 fake-femsa-invoice');
        $this->actingAs($admin)->postJson(route('supplier-invoices.extract'), ['file' => $pdf])
            ->assertStatus(503)
            ->assertJsonStructure(['message']);

        // Existe nota de entrega previa; al subir PDF fiscal con mismo número detecta upgrade
        $existing = SupplierInvoice::create([
            'supplier_id' => $supplier->id,
            'invoice_number' => '31FP9642063',
            'support_type' => 'nota_entrega',
            'date' => '2026-12-10',
            'currency' => 'USD',
            'amount_usd' => 31.34,
            'total_amount' => 31.34,
            'status' => 'pendiente',
        ]);

        config()->set('invoice_ocr.local_ocr.url', 'http://srv-captain--geme-ocr:8000');
        Http::fake([
            'http://srv-captain--geme-ocr:8000/extract' => Http::response([
                'driver' => 'local_ocr',
                'elapsed_ms' => 170,
                'extracted' => [
                    'source_mode' => 'pdf_text_level0',
                    'support_type' => 'factura',
                    'invoice_number' => '31FP9642063',
                    'control_number' => '00-04153169',
                    'date' => '2026-12-10',
                    'due_date' => '2026-12-17',
                    'currency' => 'USD',
                    'rifs_detected' => ['J303836216'],
                    'phones_detected' => [],
                    'total_iva_doc' => 4.32,
                    'total_neto_doc' => 31.34,
                    'totals_match' => true,
                    'items_count' => 1,
                    'items_math_ok' => 1,
                    'items' => [
                        ['supplier_code' => '102', 'description' => 'COCA-COLA 1.25LT RGB', 'quantity' => 1, 'unit_cost' => 3.45, 'line_total' => 3.45, 'tax_rate' => 16, 'math_ok' => true, 'warning' => null],
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($admin)->postJson(route('supplier-invoices.extract'), ['file' => $pdf])->assertOk();
        $this->assertSame($supplier->id, $res->json('supplier_match.id'));
        $this->assertSame($existing->id, $res->json('duplicate_invoice.id'));
        $this->assertTrue($res->json('duplicate_invoice.is_note_upgrade'));
    }
}
