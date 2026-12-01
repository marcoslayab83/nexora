<?php

namespace Tests\Feature;

use App\Livewire\Cash\CashManager;
use App\Livewire\Dashboard;
use App\Livewire\Reports\ProfitabilityReport;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\User;
use App\Services\CashService;
use App\Support\SimpleXlsxExporter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CashClosureSavedCashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_cash_manager_records_saved_cash_and_generates_print_pdf_and_excel_reports(): void
    {
        $cashier = User::query()->where('role', 'cashier')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();

        /** @var CashService $cashService */
        $cashService = app(CashService::class);
        $session = $cashService->openSession($register->id, $cashier->id, 1000.00, 20.00);
        $cashService->addMovement($session, 'in', 'USD', 30.00, 'Ingreso prueba', $cashier->id);

        $this->actingAs($cashier);

        Livewire::test(CashManager::class)
            ->set('counted_cash_bs', '1000.00')
            ->set('counted_cash_usd', '50.00')
            ->set('saved_cash_bs', '750.00')
            ->set('saved_cash_usd', '40.00')
            ->set('closing_notes', 'Subido a gerencia')
            ->call('closeSession')
            ->assertHasNoErrors()
            ->assertSet('lastClosedSessionId', $session->id)
            ->assertSee('Cierre de Caja #'.$session->id.' generado correctamente')
            ->assertSee('Imprimir Reporte')
            ->assertSee('Guardar PDF')
            ->assertSee('Guardar Excel (.xlsx)');

        $closed = $session->fresh();
        $this->assertEquals('closed', $closed->status);
        $this->assertEquals(750.00, (float) $closed->saved_cash_bs);
        $this->assertEquals(40.00, (float) $closed->saved_cash_usd);
        $this->assertEquals(250.00, $closed->retainedCashBs());
        $this->assertEquals(10.00, $closed->retainedCashUsd());
        $this->assertGreaterThan(0.0, (float) $closed->closing_exchange_rate_bs);

        // Printable view
        $this->get(route('cash.closure.print', $closed))
            ->assertOk()
            ->assertSee('750,00')
            ->assertSee('$40.00')
            ->assertSee('250,00')
            ->assertSee('Subido a gerencia');

        // Real PDF download
        $pdfResponse = $this->get(route('cash.closure.pdf', $closed));
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        // Real Excel (.xlsx) streamed download
        $excelResponse = $this->get(route('cash.closure.excel', $closed));
        $excelResponse->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $excelResponse->headers->get('Content-Type')
        );
        $xlsxBinary = $excelResponse->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsxBinary);

        // Unauthorized role blocked
        $inventoryUser = User::factory()->create(['role' => 'inventory', 'is_active' => true]);
        $this->actingAs($inventoryUser)
            ->get(route('cash.closure.pdf', $closed))
            ->assertForbidden();
    }

    public function test_fill_saved_with_counted_and_use_retained_opening_helpers_work(): void
    {
        $cashier = User::query()->where('role', 'cashier')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();

        /** @var CashService $cashService */
        $cashService = app(CashService::class);
        $session = $cashService->openSession($register->id, $cashier->id, 500.00, 10.00);

        $this->actingAs($cashier);

        Livewire::test(CashManager::class)
            ->set('counted_cash_bs', '820.50')
            ->set('counted_cash_usd', '35.25')
            ->call('fillSavedWithCounted')
            ->assertSet('saved_cash_bs', '820.5')
            ->assertSet('saved_cash_usd', '35.25')
            ->set('saved_cash_bs', '500.00')
            ->set('saved_cash_usd', '20.00')
            ->call('closeSession')
            ->assertHasNoErrors();

        Livewire::test(CashManager::class)
            ->call('useLastRetainedAsOpening')
            ->assertSet('opening_bs', '320.5')
            ->assertSet('opening_usd', '15.25');
    }

    public function test_saved_cash_appears_in_operational_reports_dashboard_and_exports(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $register = CashRegister::query()->firstOrFail();

        /** @var CashService $cashService */
        $cashService = app(CashService::class);
        $session1 = $cashService->openSession($register->id, $admin->id, 200.00, 10.00);
        $cashService->closeSession($session1, 500.00, 30.00, 'Cierre 1', 350.00, 25.00);

        $session2 = $cashService->openSession($register->id, $admin->id, 150.00, 5.00);
        $cashService->closeSession($session2, 300.00, 15.00, 'Cierre 2', 150.00, 10.00);

        $this->actingAs($admin);

        // Dashboard shows saved cash today
        Livewire::test(Dashboard::class)
            ->assertViewHas('closuresCountToday', 2)
            ->assertViewHas('savedCashBsToday', 500.0)
            ->assertViewHas('savedCashUsdToday', 35.0)
            ->assertSee('500,00')
            ->assertSee('$35.00');

        // ProfitabilityReport shows saved cash on sales tab & dedicated cash tab + Excel/CSV/PDF downloads
        Livewire::test(ProfitabilityReport::class)
            ->call('setPeriodType', 'daily')
            ->assertViewHas('cashClosuresCount', 2)
            ->assertViewHas('savedCashBsTotal', 500.0)
            ->assertViewHas('savedCashUsdTotal', 35.0)
            ->call('setActiveReport', 'cash')
            ->assertSee('Cierre 1')
            ->assertSee('Cierre 2')
            ->call('exportExcel')
            ->assertFileDownloaded()
            ->call('exportCsv')
            ->assertFileDownloaded()
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    public function test_simple_xlsx_exporter_generates_valid_pkzip_with_sheets(): void
    {
        $binary = SimpleXlsxExporter::build([
            [
                'title' => 'Cierres Caja',
                'rows' => [
                    ['Concepto', 'Bs', 'USD'],
                    ['Efectivo Guardado', 750.5, 40],
                ],
                'styled_rows' => [1 => 2],
            ],
        ]);

        $this->assertStringStartsWith("PK\x03\x04", $binary);
        $this->assertStringContainsString('xl/workbook.xml', $binary);
        $this->assertStringContainsString('xl/worksheets/sheet1.xml', $binary);
    }
}
