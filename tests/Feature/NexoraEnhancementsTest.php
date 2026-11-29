<?php

namespace Tests\Feature;

use App\Livewire\Crm\BusinessAgentSettingsManager;
use App\Livewire\Crm\WhatsAppInbox;
use App\Livewire\Inventory\InventoryMovementsManager;
use App\Livewire\Pos\PosTerminal;
use App\Livewire\Purchases\PurchaseManager;
use App\Livewire\Reports\ProfitabilityReport;
use App\Livewire\Sales\InvoicesManager;
use App\Livewire\Settings\SettingsManager;
use App\Models\BusinessAgentSetting;
use App\Models\CashRegister;
use App\Models\Combo;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Message;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RawMaterial;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\WhatsAppOrder;
use App\Services\CashService;
use App\Services\PosCheckoutService;
use App\Services\ProductionService;
use App\Services\PurchaseService;
use App\Services\SaleManagementService;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class NexoraEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_bulk_csv_purchase_creates_new_products_and_raw_materials_on_the_fly(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $csvPaste = "tipo;nombre;sku;unidad;cantidad;costo_unitario;precio_venta_usd\n"
            ."raw_material;Azúcar Morena Especial;MP-AZUCAR-M;kg;10;1.20;\n"
            ."product;Jugo Natural 350ml;BEB-JUGO350;und;12;0.60;1.25";

        Livewire::test(PurchaseManager::class)
            ->call('setEntryMode', 'csv')
            ->set('csvPaste', $csvPaste)
            ->call('parseBulkCsv')
            ->set('invoice_number', 'FAC-BULK-100')
            ->call('savePurchase')
            ->assertHasNoErrors();

        $newRm = RawMaterial::query()->where('sku', 'MP-AZUCAR-M')->first();
        $newProd = Product::query()->where('sku', 'BEB-JUGO350')->first();

        $this->assertNotNull($newRm);
        $this->assertEquals(10000.0, (float) $newRm->stock_qty);
        $this->assertNotNull($newProd);
        $this->assertEquals(12.0, (float) $newProd->stock_qty);
        $this->assertEquals(1.25, (float) $newProd->sale_price_usd);
    }

    public function test_ai_ocr_invoice_upload_parses_items_and_supplier(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        BusinessAgentSetting::query()->updateOrCreate(
            ['branch_code' => 'main'],
            [
                'business_name' => 'Nexora Test',
                'gratitude_greeting' => 'Hola',
                'llm_provider' => 'openai',
                'llm_api_key' => 'test-key-123',
                'llm_model' => 'gpt-4o-mini',
                'is_active' => true,
            ]
        );

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'supplier_name' => 'Distribuidora Los Andes',
                            'invoice_number' => 'FAC-OCR-777',
                            'currency' => 'USD',
                            'items' => [
                                [
                                    'name' => 'Refresco Cola 1.5L',
                                    'sku' => 'BEB-COLA15',
                                    'suggested_type' => 'product',
                                    'unit_symbol' => 'und',
                                    'qty' => 6,
                                    'unit_cost' => 1.10,
                                ],
                            ],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $fakeImage = UploadedFile::fake()->image('factura.jpg', 400, 400);

        Livewire::test(PurchaseManager::class)
            ->call('setEntryMode', 'ocr')
            ->set('invoiceFile', $fakeImage)
            ->call('analyzeInvoiceWithAi')
            ->assertSet('invoice_number', 'FAC-OCR-777')
            ->assertSet('supplier_name_override', 'Distribuidora Los Andes')
            ->call('savePurchase')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', ['invoice_number' => 'FAC-OCR-777']);
        $this->assertDatabaseHas('products', ['sku' => 'BEB-COLA15', 'stock_qty' => 6]);
    }

    public function test_admin_can_edit_and_delete_purchase_invoice_reverting_stock_and_cost(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $carne = RawMaterial::query()->where('sku', 'MP-CARNE')->firstOrFail();
        $kg = Unit::query()->where('symbol', 'kg')->firstOrFail();
        $initialStock = (float) $carne->stock_qty;

        /** @var PurchaseService $purchaseService */
        $purchaseService = app(PurchaseService::class);
        $purchase = $purchaseService->createPurchase([
            'invoice_number' => 'FAC-EDIT-1',
            'currency' => 'USD',
            'exchange_rate_bs' => 45.5,
        ], [[
            'purchasable_type' => 'raw_material',
            'purchasable_id' => $carne->id,
            'unit_id' => $kg->id,
            'qty_purchased' => 5,
            'unit_cost_original' => 8.00,
        ]], $admin->id);

        $carne->refresh();
        $this->assertEquals($initialStock + 5000.0, (float) $carne->stock_qty);

        $this->actingAs($admin);
        Livewire::test(PurchaseManager::class)
            ->call('openEditPurchase', $purchase->id)
            ->set('edit_invoice_number', 'FAC-EDIT-1-MOD')
            ->set('editItems.0.qty_purchased', '2')
            ->call('saveEditedPurchase')
            ->assertHasNoErrors();

        $carne->refresh();
        $this->assertEquals($initialStock + 2000.0, (float) $carne->stock_qty);
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id, 'invoice_number' => 'FAC-EDIT-1-MOD']);

        Livewire::test(PurchaseManager::class)
            ->call('deletePurchase', $purchase->id);

        $carne->refresh();
        $this->assertEquals($initialStock, (float) $carne->stock_qty);
        $this->assertDatabaseMissing('purchases', ['id' => $purchase->id]);
    }

    public function test_sale_can_be_reversed_only_while_cash_session_is_open(): void
    {
        $cashier = User::query()->where('role', 'cashier')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();
        $pastel = Product::query()->where('sku', 'PAS-CARNE')->firstOrFail();
        $usdCash = PaymentMethod::query()->where('code', 'usd_cash')->firstOrFail();
        $customer = Customer::query()->create(['name' => 'Cliente Test', 'phone' => '584141112233']);

        $initialStock = (float) $pastel->stock_qty;

        /** @var CashService $cashService */
        $cashService = app(CashService::class);
        $session = $cashService->openSession($register->id, $cashier->id, 100, 10);

        /** @var PosCheckoutService $posService */
        $posService = app(PosCheckoutService::class);
        $sale = $posService->checkout(
            $session,
            $cashier->id,
            [['item_type' => 'product', 'product_id' => $pastel->id, 'quantity' => 3]],
            [['payment_method_id' => $usdCash->id, 'amount_original' => (float) $pastel->sale_price_usd * 3]],
            0,
            0,
            0,
            null,
            $customer->id
        );

        $pastel->refresh();
        $session->refresh();
        $customer->refresh();
        $this->assertEquals($initialStock - 3, (float) $pastel->stock_qty);
        $this->assertEquals(1, $customer->total_orders);

        $this->actingAs($cashier);
        Livewire::test(PosTerminal::class)
            ->call('startReverseSale', $sale->id)
            ->set('reversalReason', 'Cliente desistió de la compra')
            ->call('confirmReverseSale')
            ->assertHasNoErrors();

        $sale->refresh();
        $pastel->refresh();
        $session->refresh();
        $customer->refresh();

        $this->assertEquals('reversed', $sale->status);
        $this->assertEquals($initialStock, (float) $pastel->stock_qty);
        $this->assertEquals(10.0, (float) $session->expected_cash_usd);
        $this->assertEquals(0, $customer->total_orders);

        // Second sale on session, then close session -> reversal MUST fail
        $sale2 = $posService->checkout(
            $session,
            $cashier->id,
            [['item_type' => 'product', 'product_id' => $pastel->id, 'quantity' => 1]],
            [['payment_method_id' => $usdCash->id, 'amount_original' => (float) $pastel->sale_price_usd]]
        );
        $cashService->closeSession($session, 100, 10 + (float) $pastel->sale_price_usd);

        $this->expectException(DomainException::class);
        app(SaleManagementService::class)->reverseSale($sale2, $cashier->id, 'Intento tarde');
    }

    public function test_admin_can_edit_and_delete_sale_invoice(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();
        $pastel = Product::query()->where('sku', 'PAS-POLLO')->firstOrFail();
        $usdCash = PaymentMethod::query()->where('code', 'usd_cash')->firstOrFail();
        $initialStock = (float) $pastel->stock_qty;

        $session = app(CashService::class)->openSession($register->id, $admin->id, 0, 0);
        $sale = app(PosCheckoutService::class)->checkout(
            $session,
            $admin->id,
            [['item_type' => 'product', 'product_id' => $pastel->id, 'quantity' => 2]],
            [['payment_method_id' => $usdCash->id, 'amount_original' => (float) $pastel->sale_price_usd * 2]]
        );

        $this->actingAs($admin);
        Livewire::test(InvoicesManager::class)
            ->call('openEditModal', $sale->id)
            ->set('edit_invoice_number', 'NX-ADMIN-999')
            ->set('edit_notes', 'Editada por admin')
            ->call('saveEditedSale')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'invoice_number' => 'NX-ADMIN-999', 'notes' => 'Editada por admin']);

        Livewire::test(InvoicesManager::class)
            ->call('deleteSale', $sale->id);

        $pastel->refresh();
        $this->assertDatabaseMissing('sales', ['id' => $sale->id]);
        $this->assertEquals($initialStock, (float) $pastel->stock_qty);
    }

    public function test_inventory_movements_role_and_assignable_permission(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $cashier = User::query()->where('role', 'cashier')->firstOrFail();
        $pastel = Product::query()->where('sku', 'PAS-QUESO')->firstOrFail();
        $initialStock = (float) $pastel->stock_qty;

        // Cashier without permission is blocked
        $this->actingAs($cashier)
            ->get(route('inventory.movements'))
            ->assertForbidden();

        // Admin assigns inventory movement permission to cashier
        $this->actingAs($admin);
        Livewire::test(SettingsManager::class)
            ->call('editUser', $cashier->id)
            ->set('edit_user_can_inventory_movements', true)
            ->call('updateUser')
            ->assertHasNoErrors();

        $cashier->refresh();
        $this->assertTrue($cashier->canAccessInventoryMovements());

        // Now cashier can access and register an inventory exit with reason
        $this->actingAs($cashier)
            ->get(route('inventory.movements'))
            ->assertOk();

        Livewire::test(InventoryMovementsManager::class)
            ->set('item_type', 'product')
            ->set('item_id', $pastel->id)
            ->set('direction', 'out')
            ->set('reason_category', 'merma_vencimiento')
            ->set('qty', '2')
            ->set('notes', 'Merma de exhibición')
            ->call('registerMovement')
            ->assertHasNoErrors();

        $pastel->refresh();
        $this->assertEquals($initialStock - 2, (float) $pastel->stock_qty);
        $this->assertDatabaseHas('inventory_movements', [
            'inventoriable_type' => 'product',
            'inventoriable_id' => $pastel->id,
            'reason_category' => 'merma_vencimiento',
            'user_id' => $cashier->id,
        ]);

        // Dedicated inventory role user can also access
        $invUser = User::query()->create([
            'name' => 'Encargado Almacen',
            'email' => 'almacen@nexora.test',
            'password' => 'secret123',
            'role' => 'inventory',
            'can_manage_inventory_movements' => true,
            'is_active' => true,
        ]);

        $this->actingAs($invUser)
            ->get(route('inventory.movements'))
            ->assertOk();
    }

    public function test_reports_module_supports_daily_weekly_monthly_and_csv_export(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();
        $pastel = Product::query()->where('sku', 'PAS-CARNE')->firstOrFail();
        $usdCash = PaymentMethod::query()->where('code', 'usd_cash')->firstOrFail();
        $kg = Unit::query()->where('symbol', 'kg')->firstOrFail();
        $carne = RawMaterial::query()->where('sku', 'MP-CARNE')->firstOrFail();

        $session = app(CashService::class)->openSession($register->id, $admin->id, 0, 0);
        app(PosCheckoutService::class)->checkout(
            $session,
            $admin->id,
            [['item_type' => 'product', 'product_id' => $pastel->id, 'quantity' => 2]],
            [['payment_method_id' => $usdCash->id, 'amount_original' => (float) $pastel->sale_price_usd * 2]]
        );

        app(PurchaseService::class)->createPurchase([
            'invoice_number' => 'FAC-REP-01',
            'currency' => 'USD',
            'exchange_rate_bs' => 45.5,
        ], [[
            'purchasable_type' => 'raw_material',
            'purchasable_id' => $carne->id,
            'unit_id' => $kg->id,
            'qty_purchased' => 2,
            'unit_cost_original' => 6.00,
        ]], $admin->id);

        app(ProductionService::class)->executeBatch($pastel, 10, 10, 1, $admin->id, 'Lote reporte');

        $this->actingAs($admin);
        Livewire::test(ProfitabilityReport::class)
            ->call('setPeriodType', 'daily')
            ->assertViewHas('salesCount', 1)
            ->call('setActiveReport', 'purchases')
            ->assertViewHas('purchasesCount', 1)
            ->assertSee('FAC-REP-01')
            ->call('setActiveReport', 'production')
            ->assertViewHas('batchesCount', 1)
            ->assertSee('LOTE-')
            ->call('setPeriodType', 'weekly')
            ->call('setPeriodType', 'monthly')
            ->call('exportCsv')
            ->assertFileDownloaded();
    }

    public function test_delivery_provider_phone_never_triggers_bot_menu_loop(): void
    {
        Setting::setValue('evolution_api_url', 'https://evo.centralces.pro', 'whatsapp');
        Setting::setValue('evolution_api_key', 'evo-key', 'whatsapp');
        Setting::setValue('evolution_instance', 'nexora', 'whatsapp');
        Setting::setValue('evolution_webhook_secret', 'wh-sec', 'whatsapp');

        BusinessAgentSetting::query()->updateOrCreate(
            ['branch_code' => 'main'],
            [
                'business_name' => 'Nexora Test',
                'gratitude_greeting' => 'Hola',
                'delivery_provider_phone' => '584127778899',
                'is_active' => true,
            ]
        );

        Http::fake([
            'https://evo.centralces.pro/message/sendText/*' => Http::response(['key' => ['id' => 'OUT-1']], 200),
        ]);

        // Delivery provider replies on WhatsApp
        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584127778899@s.whatsapp.net', 'fromMe' => false, 'id' => 'DEL-IN-1'],
                'pushName' => 'Motorizado Delivery',
                'message' => ['conversation' => 'Recibido, voy en camino'],
            ],
        ])->assertOk();

        $conv = Conversation::query()->where('remote_jid', '584127778899@s.whatsapp.net')->firstOrFail();
        $this->assertEquals('human', $conv->status);
        $this->assertEquals(0, Message::query()->where('conversation_id', $conv->id)->where('direction', 'outbound')->count());
        Http::assertNothingSent();
    }

    public function test_fallback_agent_does_not_repeat_menu_on_subsequent_messages(): void
    {
        Setting::setValue('evolution_api_url', 'https://evo.centralces.pro', 'whatsapp');
        Setting::setValue('evolution_api_key', 'evo-key', 'whatsapp');
        Setting::setValue('evolution_instance', 'nexora', 'whatsapp');
        Setting::setValue('evolution_webhook_secret', 'wh-sec', 'whatsapp');

        BusinessAgentSetting::query()->updateOrCreate(
            ['branch_code' => 'main'],
            [
                'business_name' => 'Nexora Test',
                'gratitude_greeting' => '¡Hola! Gracias por escribirnos.',
                'llm_api_key' => null,
                'is_active' => true,
            ]
        );

        Http::fake([
            'https://evo.centralces.pro/message/sendText/*' => Http::response(['key' => ['id' => 'OUT-2']], 200),
        ]);

        // 1st message -> sends greeting + menu once
        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584149990000@s.whatsapp.net', 'fromMe' => false, 'id' => 'CLI-1'],
                'pushName' => 'Ana',
                'message' => ['conversation' => 'Hola'],
            ],
        ])->assertOk();

        // 2nd message -> ordering 2 pasteles de carne should NOT repeat full menu
        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584149990000@s.whatsapp.net', 'fromMe' => false, 'id' => 'CLI-2'],
                'pushName' => 'Ana',
                'message' => ['conversation' => 'Quiero 2 pasteles de carne molida'],
            ],
        ])->assertOk();

        $conv = Conversation::query()->where('remote_jid', '584149990000@s.whatsapp.net')->firstOrFail();
        $outbound = Message::query()->where('conversation_id', $conv->id)->where('direction', 'outbound')->orderBy('id')->get();
        $this->assertCount(2, $outbound);
        $this->assertStringContainsString('PASTELES DISPONIBLES', $outbound[0]->body);
        $this->assertStringNotContainsString('PASTELES DISPONIBLES', $outbound[1]->body);
        $this->assertStringContainsString('Pastel de Carne Molida', $outbound[1]->body);
    }

    public function test_agent_settings_can_test_llm_connection(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode(['reply' => 'Conexión exitosa'])],
                ]],
            ], 200),
        ]);

        Livewire::test(BusinessAgentSettingsManager::class)
            ->set('llm_provider', 'openai')
            ->set('llm_api_key', 'sk-test-valid')
            ->set('llm_model', 'gpt-4o-mini')
            ->call('testLlm')
            ->assertSet('llmTestOk', true);
    }

    public function test_whatsapp_webhook_stores_timestamp_in_app_timezone(): void
    {
        config(['app.timezone' => 'America/Caracas']);
        date_default_timezone_set('America/Caracas');
        Setting::setValue('evolution_webhook_secret', 'wh-sec', 'whatsapp');

        // 2026-11-29 02:00:00 UTC == 2026-11-28 22:00:00 America/Caracas
        $utcTimestamp = \Illuminate\Support\Carbon::create(2026, 11, 29, 2, 0, 0, 'UTC')->timestamp;

        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584148881122@s.whatsapp.net', 'fromMe' => false, 'id' => 'TZ-1'],
                'pushName' => 'Carlos',
                'messageTimestamp' => $utcTimestamp,
                'message' => ['conversation' => 'Hola hora local'],
            ],
        ])->assertOk();

        $msg = Message::query()->where('external_id', 'TZ-1')->firstOrFail();
        $this->assertEquals('2026-11-28 22:00', $msg->sent_at->format('Y-m-d H:i'));
    }

    public function test_fallback_matches_combo_and_gemini_merges_consecutive_user_turns(): void
    {
        Setting::setValue('evolution_webhook_secret', 'wh-sec', 'whatsapp');

        $combo = Combo::query()->create([
            'name' => 'Combo Clásico',
            'promo_price_usd' => 4.50,
            'is_active' => true,
        ]);

        BusinessAgentSetting::query()->updateOrCreate(
            ['branch_code' => 'main'],
            [
                'business_name' => 'Nexora Test',
                'gratitude_greeting' => 'Hola',
                'llm_provider' => 'gemini',
                'llm_api_key' => null,
                'llm_model' => 'gemini-2.0-flash',
                'is_active' => true,
            ]
        );

        // 1. Greeting
        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584141239999@s.whatsapp.net', 'fromMe' => false, 'id' => 'CMB-1'],
                'pushName' => 'Pedro',
                'message' => ['conversation' => 'Hola'],
            ],
        ])->assertOk();

        // 2. Request "Combo clásico" in fallback mode
        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584141239999@s.whatsapp.net', 'fromMe' => false, 'id' => 'CMB-2'],
                'pushName' => 'Pedro',
                'message' => ['conversation' => 'Combo clásico'],
            ],
        ])->assertOk();

        $conv = Conversation::query()->where('remote_jid', '584141239999@s.whatsapp.net')->firstOrFail();
        $lastOut = Message::query()->where('conversation_id', $conv->id)->where('direction', 'outbound')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Combo Clásico', $lastOut->body);
        $this->assertStringContainsString('Bs. 204,75', $lastOut->body);
        $this->assertStringNotContainsString('$4.50', $lastOut->body);

        // Now enable Gemini API key and simulate consecutive user message -> Gemini payload must alternate roles
        BusinessAgentSetting::query()->where('branch_code', 'main')->update(['llm_api_key' => 'gem-key-test']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'reply' => 'Perfecto Pedro, ¿para qué dirección enviamos tu Combo Clásico?',
                                'next_state' => 'SELLING_AND_CLOSING',
                                'order_items' => [['item_type' => 'combo', 'combo_id' => $combo->id, 'quantity' => 1]],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584141239999@s.whatsapp.net', 'fromMe' => false, 'id' => 'CMB-3'],
                'pushName' => 'Pedro',
                'message' => ['conversation' => 'Con refresco'],
            ],
        ])->assertOk();

        Http::assertSent(function ($req) {
            if (! str_contains($req->url(), 'generativelanguage.googleapis.com')) {
                return false;
            }
            $contents = $req['contents'] ?? [];
            if (empty($contents) || $contents[0]['role'] !== 'user') {
                return false;
            }
            for ($i = 1; $i < count($contents); $i++) {
                if ($contents[$i]['role'] === $contents[$i - 1]['role']) {
                    return false;
                }
            }

            return true;
        });
    }

    public function test_gemini_fails_over_to_backup_model_on_503_high_demand(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-flash-latest:generateContent*' => Http::response([
                'error' => ['code' => 503, 'message' => 'High demand', 'status' => 'UNAVAILABLE'],
            ], 503),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode(['reply' => 'Conexión exitosa desde respaldo']),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        Livewire::test(BusinessAgentSettingsManager::class)
            ->set('llm_provider', 'gemini')
            ->set('llm_api_key', 'gem-key-503')
            ->set('llm_model', 'gemini-flash-latest')
            ->call('testLlm')
            ->assertSet('llmTestOk', true);
    }

    public function test_gemini_fails_over_on_connection_timeout(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-flash-latest:generateContent*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out'),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode(['reply' => 'OK tras timeout']),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        Livewire::test(BusinessAgentSettingsManager::class)
            ->set('llm_provider', 'gemini')
            ->set('llm_api_key', 'gem-key-timeout')
            ->set('llm_model', 'gemini-flash-latest')
            ->call('testLlm')
            ->assertSet('llmTestOk', true);
    }

    public function test_whatsapp_inbox_can_delete_pending_order(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $customer = Customer::query()->create(['name' => 'Orden Test', 'phone' => '584140001122']);
        $conv = Conversation::query()->create([
            'customer_id' => $customer->id,
            'remote_jid' => '584140001122@s.whatsapp.net',
            'status' => 'bot',
            'agent_state' => WhatsAppOrder::STATE_PENDING_STORE_APPROVAL,
        ]);
        $order = WhatsAppOrder::query()->create([
            'order_code' => 'WA-DEL-TEST',
            'conversation_id' => $conv->id,
            'customer_id' => $customer->id,
            'status' => WhatsAppOrder::STATE_PENDING_STORE_APPROVAL,
            'items_json' => [],
            'exchange_rate_bs' => 45.5,
        ]);

        $this->actingAs($admin);
        Livewire::test(WhatsAppInbox::class, ['selectedConversationId' => $conv->id])
            ->call('selectConversation', $conv->id)
            ->call('deleteOrder', $order->id)
            ->assertSet('approvalOrderId', null);

        $this->assertDatabaseMissing('whatsapp_orders', ['id' => $order->id]);
        $conv->refresh();
        $this->assertEquals(WhatsAppOrder::STATE_SELLING_AND_CLOSING, $conv->agent_state);
    }

    public function test_system_prompt_only_includes_gratitude_greeting_in_greeting_state(): void
    {
        $settings = BusinessAgentSetting::query()->firstOrFail();
        $settings->update(['gratitude_greeting' => 'SALUDO-UNICO-INICIAL']);

        /** @var \App\Services\SalesAgentService $agent */
        $agent = app(\App\Services\SalesAgentService::class);

        $greetingConv = new Conversation(['agent_state' => WhatsAppOrder::STATE_GREETING]);
        $sellingConv = new Conversation(['agent_state' => WhatsAppOrder::STATE_SELLING_AND_CLOSING]);

        $greetingPrompt = $agent->buildDynamicSystemPrompt($settings, $greetingConv, null);
        $sellingPrompt = $agent->buildDynamicSystemPrompt($settings, $sellingConv, null);

        $this->assertStringContainsString('SALUDO-UNICO-INICIAL', $greetingPrompt);
        $this->assertStringNotContainsString('SALUDO-UNICO-INICIAL', $sellingPrompt);
        $this->assertStringContainsString('PROHIBIDO volver a enviar el saludo de gratitud', $sellingPrompt);

        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);
        Livewire::test(BusinessAgentSettingsManager::class)
            ->call('loadContextTemplate')
            ->assertSet('extensive_business_context', fn ($val) => str_contains((string) $val, '- Combo Supremo (3 pasteles sabores a elegir).')
                && ! str_contains((string) $val, 'Combo Trío Pastelero'));
    }

    public function test_delivery_quote_workflow_asks_driver_and_sends_combined_bs_total_to_customer(): void
    {
        Setting::setValue('evolution_api_url', 'https://evo.centralces.pro', 'whatsapp');
        Setting::setValue('evolution_api_key', 'evo-key', 'whatsapp');
        Setting::setValue('evolution_instance', 'nexora', 'whatsapp');
        Setting::setValue('evolution_webhook_secret', 'wh-sec', 'whatsapp');

        $pastelCarne = Product::query()->where('sku', 'PAS-CARNE')->firstOrFail(); // $1.25 -> 2 = $2.50 = Bs 113.75 at 45.5

        BusinessAgentSetting::query()->updateOrCreate(
            ['branch_code' => 'main'],
            [
                'business_name' => 'Nexora Test',
                'gratitude_greeting' => '¡Hola! Bienvenido.',
                'extensive_business_context' => "MÉTODOS DE PAGO:\nPago Móvil Banesco 0414-0000000 J-40123456-7",
                'delivery_provider_phone' => '584127778899',
                'llm_provider' => 'openai',
                'llm_api_key' => 'sk-test-quote',
                'llm_model' => 'gpt-4o-mini',
                'is_active' => true,
            ]
        );

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'reply' => 'Ya enviamos tu dirección al delivery para cotizar el envío. En breve te enviamos el total en Bs.',
                            'next_state' => 'AWAITING_DELIVERY_QUOTE',
                            'request_delivery_quote' => true,
                            'order_items' => [
                                ['item_type' => 'product', 'product_id' => $pastelCarne->id, 'name' => $pastelCarne->name, 'quantity' => 2],
                            ],
                            'delivery_data' => [
                                'Nombre del cliente' => 'María Pérez',
                                'Teléfono' => '04141112233',
                                'Dirección exacta' => 'Av. Principal Las Mercedes #14',
                                'Punto de referencia' => 'Portón azul',
                            ],
                            'payment_data' => ['has_proof' => false],
                        ]),
                    ],
                ]],
            ], 200),
            'https://evo.centralces.pro/message/sendText/*' => Http::response(['key' => ['id' => 'EVO-QUOTE-OK']], 200),
        ]);

        // 1. Customer orders & gives address -> AI requests delivery quote
        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584141112233@s.whatsapp.net', 'fromMe' => false, 'id' => 'DQ-1'],
                'pushName' => 'María Pérez',
                'message' => ['conversation' => 'Quiero 2 pasteles de carne para Av. Principal Las Mercedes #14, portón azul'],
            ],
        ])->assertOk();

        $order = WhatsAppOrder::query()->latest('id')->firstOrFail();
        $this->assertEquals(WhatsAppOrder::STATE_AWAITING_DELIVERY_QUOTE, $order->status);
        $this->assertNotNull($order->delivery_quote_requested_at);

        // Verify delivery provider received the quote request with address
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendText/nexora')
            && ($req['number'] ?? '') === '584127778899'
            && str_contains((string) ($req['text'] ?? ''), 'COTIZACIÓN DE DELIVERY')
            && str_contains((string) ($req['text'] ?? ''), 'Av. Principal Las Mercedes #14'));

        // 2. Delivery provider replies with shipping fee "100 Bs"
        $this->postJson('/api/whatsapp/webhook?secret=wh-sec', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '584127778899@s.whatsapp.net', 'fromMe' => false, 'id' => 'DQ-DRIVER-1'],
                'pushName' => 'Delivery',
                'message' => ['conversation' => '100 Bs'],
            ],
        ])->assertOk();

        $order->refresh();
        $this->assertEquals(WhatsAppOrder::STATE_SELLING_AND_CLOSING, $order->status);
        $this->assertNotNull($order->delivery_quote_received_at);
        $this->assertEquals(213.75, (float) $order->total_bs);

        // Customer received combined Bs-only total + payment info
        Http::assertSent(fn ($req) => str_contains($req->url(), 'sendText/nexora')
            && ($req['number'] ?? '') === '584141112233'
            && str_contains((string) ($req['text'] ?? ''), 'Subtotal del pedido:* Bs. 113,75')
            && str_contains((string) ($req['text'] ?? ''), 'Costo del delivery:* Bs. 100,00')
            && str_contains((string) ($req['text'] ?? ''), 'TOTAL A PAGAR:* Bs. 213,75')
            && str_contains((string) ($req['text'] ?? ''), 'Pago Móvil Banesco')
            && ! str_contains((string) ($req['text'] ?? ''), '$2.50'));
    }
}
