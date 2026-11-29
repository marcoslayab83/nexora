<?php

namespace App\Livewire\Sales;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Services\SaleManagementService;
use App\Support\CurrencyHelper;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Facturas de Venta & Reversos')]
class InvoicesManager extends Component
{
    public string $currency = 'USD';

    public float $rate = 1.0;

    public string $search = '';

    public string $statusFilter = 'all'; // all | completed | reversed

    public string $channelFilter = 'all'; // all | pos | whatsapp

    // Reversal modal
    public bool $showReverseModal = false;

    public ?int $reversingSaleId = null;

    public string $reversalReason = '';

    // Admin edit modal
    public bool $showEditModal = false;

    public ?int $editingSaleId = null;

    public string $edit_invoice_number = '';

    public ?int $edit_customer_id = null;

    public string $edit_channel = 'pos';

    public string $edit_discount_usd = '0';

    public string $edit_notes = '';

    public string $edit_sold_at = '';

    /** @var array<int, array{payment_method_id: int, amount_original: string, reference_number: string}> */
    public array $editPayments = [];

    public function mount(): void
    {
        $this->refreshCurrency();
    }

    #[On('currency-changed')]
    #[On('rate-updated')]
    public function refreshCurrency(): void
    {
        $this->currency = CurrencyHelper::displayCurrency();
        $this->rate = CurrencyHelper::activeRate();
    }

    public function openReverseModal(int $saleId): void
    {
        $sale = Sale::query()->with('cashSession')->findOrFail($saleId);
        if ($sale->status !== 'completed') {
            $this->dispatch('notify', type: 'warning', message: 'Esta factura ya fue reversada.');

            return;
        }
        if ($sale->cashSession?->status !== 'open') {
            $this->dispatch('notify', type: 'error', message: 'Solo se pueden reversar ventas cuya sesión de caja siga abierta.');

            return;
        }

        $this->reversingSaleId = $sale->id;
        $this->reversalReason = '';
        $this->showReverseModal = true;
    }

    public function confirmReverseSale(SaleManagementService $saleManagement): void
    {
        $this->validate([
            'reversalReason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        try {
            $sale = Sale::query()->findOrFail($this->reversingSaleId);
            $reversed = $saleManagement->reverseSale($sale, (int) Auth::id(), $this->reversalReason);

            $this->showReverseModal = false;
            $this->reversingSaleId = null;
            $this->reversalReason = '';
            $this->dispatch('notify', type: 'success', message: "Venta {$reversed->invoice_number} reversada. Stock y caja actualizados.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function openEditModal(int $saleId): void
    {
        if (! Auth::user()?->isAdmin()) {
            abort(403);
        }

        $sale = Sale::query()->with('payments')->findOrFail($saleId);
        $this->editingSaleId = $sale->id;
        $this->edit_invoice_number = $sale->invoice_number;
        $this->edit_customer_id = $sale->customer_id;
        $this->edit_channel = $sale->channel ?? 'pos';
        $this->edit_discount_usd = (string) round((float) $sale->discount_usd, 2);
        $this->edit_notes = (string) ($sale->notes ?? '');
        $this->edit_sold_at = $sale->sold_at ? $sale->sold_at->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i');
        $this->editPayments = $sale->payments->map(fn ($p) => [
            'payment_method_id' => $p->payment_method_id,
            'amount_original' => (string) round((float) $p->amount_original, 2),
            'reference_number' => (string) ($p->reference_number ?? ''),
        ])->toArray();

        $this->showEditModal = true;
    }

    public function addEditPaymentRow(): void
    {
        $first = PaymentMethod::active()->first();
        $this->editPayments[] = [
            'payment_method_id' => $first?->id ?? 0,
            'amount_original' => '0',
            'reference_number' => '',
        ];
    }

    public function removeEditPaymentRow(int $index): void
    {
        unset($this->editPayments[$index]);
        $this->editPayments = array_values($this->editPayments);
    }

    public function saveEditedSale(SaleManagementService $saleManagement): void
    {
        if (! Auth::user()?->isAdmin()) {
            abort(403);
        }

        $this->validate([
            'edit_invoice_number' => ['required', 'string', 'max:40', 'unique:sales,invoice_number,'.$this->editingSaleId],
            'edit_channel' => ['required', 'in:pos,whatsapp'],
            'edit_discount_usd' => ['required', 'numeric', 'min:0'],
            'edit_sold_at' => ['required', 'date'],
        ]);

        try {
            $sale = Sale::query()->findOrFail($this->editingSaleId);
            $saleManagement->updateSaleByAdmin($sale, [
                'invoice_number' => $this->edit_invoice_number,
                'customer_id' => $this->edit_customer_id ?: null,
                'channel' => $this->edit_channel,
                'discount_usd' => (float) $this->edit_discount_usd,
                'notes' => $this->edit_notes ?: null,
                'sold_at' => str_replace('T', ' ', $this->edit_sold_at).':00',
            ], $this->editPayments);

            $this->showEditModal = false;
            $this->editingSaleId = null;
            $this->dispatch('notify', type: 'success', message: 'Factura de venta actualizada.');
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function deleteSale(int $saleId, SaleManagementService $saleManagement): void
    {
        if (! Auth::user()?->isAdmin()) {
            abort(403);
        }

        try {
            $sale = Sale::query()->findOrFail($saleId);
            $invoice = $sale->invoice_number;
            $saleManagement->deleteSaleByAdmin($sale, (int) Auth::id());
            $this->dispatch('notify', type: 'success', message: "Factura {$invoice} eliminada del sistema.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        $sales = Sale::query()
            ->with(['user', 'customer', 'cashSession', 'items', 'payments.paymentMethod', 'reversedBy'])
            ->when($this->search !== '', function ($q): void {
                $term = '%'.$this->search.'%';
                $q->where('invoice_number', 'like', $term)
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->channelFilter !== 'all', fn ($q) => $q->where('channel', $this->channelFilter))
            ->latest('sold_at')
            ->limit(60)
            ->get();

        return view('livewire.sales.invoices-manager', [
            'sales' => $sales,
            'customers' => Customer::query()->orderBy('name')->get(),
            'paymentMethods' => PaymentMethod::query()->orderBy('sort_order')->get(),
            'reversingSale' => $this->reversingSaleId ? Sale::query()->find($this->reversingSaleId) : null,
        ]);
    }
}
