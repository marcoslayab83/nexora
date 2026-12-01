<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashClosureReportController;
use App\Http\Controllers\WhatsAppOrderApprovalController;
use App\Livewire\Cash\CashManager;
use App\Livewire\Combos\CombosManager;
use App\Livewire\Crm\BusinessAgentSettingsManager;
use App\Livewire\Crm\CustomersManager;
use App\Livewire\Crm\WhatsAppInbox;
use App\Livewire\Dashboard;
use App\Livewire\Inventory\InventoryMovementsManager;
use App\Livewire\Inventory\RawMaterialsManager;
use App\Livewire\Pos\PosTerminal;
use App\Livewire\Production\ProductionManager;
use App\Livewire\Products\ProductsManager;
use App\Livewire\Purchases\PurchaseManager;
use App\Livewire\Recipes\SubRecipesManager;
use App\Livewire\Reports\ProfitabilityReport;
use App\Livewire\Sales\InvoicesManager;
use App\Livewire\Settings\SettingsManager;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

Route::middleware(['auth', 'role:admin,supervisor,cashier,kitchen,inventory'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    Route::middleware('role:admin,supervisor,cashier,kitchen')->group(function (): void {
        Route::get('/pos', PosTerminal::class)->name('pos');
        Route::get('/caja', CashManager::class)->name('cash');
        Route::get('/caja/cierres/{cashSession}/imprimir', [CashClosureReportController::class, 'print'])->name('cash.closure.print');
        Route::get('/caja/cierres/{cashSession}/pdf', [CashClosureReportController::class, 'pdf'])->name('cash.closure.pdf');
        Route::get('/caja/cierres/{cashSession}/excel', [CashClosureReportController::class, 'excel'])->name('cash.closure.excel');
        Route::get('/facturas', InvoicesManager::class)->name('invoices');
        Route::get('/whatsapp', WhatsAppInbox::class)->name('whatsapp.inbox');
        Route::post('/whatsapp/orders/{order}/authorize', [WhatsAppOrderApprovalController::class, 'authorizeOrder'])->name('whatsapp.orders.authorize');
        Route::get('/clientes', CustomersManager::class)->name('customers');
    });

    Route::middleware('inventory.access')->group(function (): void {
        Route::get('/movimientos-inventario', InventoryMovementsManager::class)->name('inventory.movements');
    });

    Route::middleware('role:admin,supervisor,kitchen')->group(function (): void {
        Route::get('/materia-prima', RawMaterialsManager::class)->name('raw-materials');
        Route::get('/compras', PurchaseManager::class)->name('purchases');
        Route::get('/sub-recetas', SubRecipesManager::class)->name('sub-recipes');
        Route::get('/productos', ProductsManager::class)->name('products');
        Route::get('/produccion', ProductionManager::class)->name('production');
        Route::get('/combos', CombosManager::class)->name('combos');
    });

    Route::middleware('role:admin,supervisor')->group(function (): void {
        Route::get('/agente-ia', BusinessAgentSettingsManager::class)->name('whatsapp.agent-settings');
        Route::get('/reportes', ProfitabilityReport::class)->name('reports');
        Route::get('/configuracion', SettingsManager::class)->name('settings');
    });
});
