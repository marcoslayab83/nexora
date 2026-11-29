<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\WhatsAppOrder;
use DomainException;
use Illuminate\Support\Facades\DB;

class SaleManagementService
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * Reverses a completed sale ONLY if its cash session is still open.
     * Restores inventory, reverts cash session totals, and decrements customer totals.
     */
    public function reverseSale(Sale $sale, int $userId, string $reason): Sale
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new \InvalidArgumentException('Debes indicar el motivo del reverso.');
        }

        return DB::transaction(function () use ($sale, $userId, $cleanReason): Sale {
            $lockedSale = Sale::query()
                ->with(['items.comboSelections', 'payments.paymentMethod', 'cashSession'])
                ->lockForUpdate()
                ->findOrFail($sale->id);

            if ($lockedSale->status === 'reversed') {
                throw new DomainException("La venta {$lockedSale->invoice_number} ya fue reversada anteriormente.");
            }

            $session = CashSession::query()->lockForUpdate()->findOrFail($lockedSale->cash_session_id);
            if ($session->status !== 'open') {
                throw new DomainException('Solo se pueden reversar ventas cuya sesión de caja siga abierta.');
            }

            $this->restoreSaleInventory($lockedSale, 'sale_reversal', $userId, "Reverso venta {$lockedSale->invoice_number}: {$cleanReason}");
            $this->revertOpenCashSessionTotals($lockedSale, $session);
            $this->revertCustomerTotals($lockedSale);

            $lockedSale->update([
                'status' => 'reversed',
                'reversed_at' => now(),
                'reversed_by' => $userId,
                'reversal_reason' => $cleanReason,
            ]);

            return $lockedSale->fresh(['user', 'customer', 'reversedBy', 'items.comboSelections', 'payments.paymentMethod']);
        });
    }

    /**
     * Allows Administrator to edit sale invoice metadata, discount, and payment records.
     *
     * @param  array{invoice_number: string, customer_id?: int|null, channel: string, discount_usd: float, notes?: string|null, sold_at?: string|null}  $data
     * @param  array<int, array{payment_method_id: int, amount_original: float, reference_number?: string|null}>|null  $payments
     */
    public function updateSaleByAdmin(Sale $sale, array $data, ?array $payments = null): Sale
    {
        return DB::transaction(function () use ($sale, $data, $payments): Sale {
            $lockedSale = Sale::query()
                ->with(['payments.paymentMethod', 'cashSession'])
                ->lockForUpdate()
                ->findOrFail($sale->id);

            $session = CashSession::query()->lockForUpdate()->findOrFail($lockedSale->cash_session_id);
            $oldTotalUsd = (float) $lockedSale->total_usd;
            $oldProfitUsd = (float) $lockedSale->net_profit_usd;
            $oldCustomerId = $lockedSale->customer_id;

            [$oldCashBs, $oldCashUsd] = $this->calculateNetCashImpact($lockedSale);

            $rate = (float) $lockedSale->exchange_rate_bs > 0 ? (float) $lockedSale->exchange_rate_bs : 1.0;
            $subtotalUsd = (float) $lockedSale->subtotal_usd;
            $discountUsd = round(min($subtotalUsd, max(0.0, (float) $data['discount_usd'])), 4);
            $newTotalUsd = round($subtotalUsd - $discountUsd, 4);
            $newTotalBs = round($newTotalUsd * $rate, 2);
            $newProfitUsd = round($newTotalUsd - (float) $lockedSale->total_cost_usd, 4);

            if ($payments !== null && ! empty($payments)) {
                $lockedSale->payments()->delete();
                $totalPaidUsd = 0.0;

                foreach ($payments as $p) {
                    $amountOriginal = round((float) ($p['amount_original'] ?? 0), 2);
                    if ($amountOriginal <= 0) {
                        continue;
                    }
                    $method = PaymentMethod::query()->findOrFail($p['payment_method_id']);
                    $amountUsdEq = $method->currency === 'VES'
                        ? round($amountOriginal / $rate, 4)
                        : round($amountOriginal, 4);

                    SalePayment::query()->create([
                        'sale_id' => $lockedSale->id,
                        'payment_method_id' => $method->id,
                        'currency' => $method->currency,
                        'amount_original' => $amountOriginal,
                        'exchange_rate_used' => $rate,
                        'amount_usd_equivalent' => $amountUsdEq,
                        'reference_number' => $p['reference_number'] ?? null,
                    ]);

                    $totalPaidUsd += $amountUsdEq;
                }

                $changeTotalUsd = (float) $lockedSale->change_usd + ((float) $lockedSale->change_bs / $rate);
                if (($totalPaidUsd - $changeTotalUsd) < ($newTotalUsd - 0.02)) {
                    throw new DomainException('El total de pagos no cubre el nuevo total de la factura.');
                }
            }

            $newCustomerId = ! empty($data['customer_id']) ? (int) $data['customer_id'] : null;

            $lockedSale->update([
                'invoice_number' => trim($data['invoice_number']),
                'customer_id' => $newCustomerId,
                'channel' => in_array($data['channel'], ['pos', 'whatsapp'], true) ? $data['channel'] : $lockedSale->channel,
                'discount_usd' => $discountUsd,
                'total_usd' => $newTotalUsd,
                'total_bs' => $newTotalBs,
                'net_profit_usd' => $newProfitUsd,
                'notes' => $data['notes'] ?? null,
                'sold_at' => ! empty($data['sold_at']) ? $data['sold_at'] : $lockedSale->sold_at,
            ]);

            $freshSale = $lockedSale->fresh(['payments.paymentMethod']);

            if ($lockedSale->status === 'completed' && $session->status === 'open') {
                [$newCashBs, $newCashUsd] = $this->calculateNetCashImpact($freshSale);
                $session->update([
                    'expected_cash_bs' => round((float) $session->expected_cash_bs - $oldCashBs + $newCashBs, 2),
                    'expected_cash_usd' => round((float) $session->expected_cash_usd - $oldCashUsd + $newCashUsd, 2),
                    'total_sales_usd' => round((float) $session->total_sales_usd - $oldTotalUsd + $newTotalUsd, 4),
                    'estimated_profit_usd' => round((float) $session->estimated_profit_usd - $oldProfitUsd + $newProfitUsd, 4),
                ]);
            }

            if ($lockedSale->status === 'completed') {
                if ($oldCustomerId === $newCustomerId && $oldCustomerId !== null) {
                    $customer = Customer::query()->lockForUpdate()->find($oldCustomerId);
                    if ($customer) {
                        $customer->update([
                            'total_spent_usd' => round(max(0.0, (float) $customer->total_spent_usd - $oldTotalUsd + $newTotalUsd), 4),
                        ]);
                    }
                } else {
                    if ($oldCustomerId !== null && $oldCust = Customer::query()->lockForUpdate()->find($oldCustomerId)) {
                        $oldCust->update([
                            'total_orders' => max(0, $oldCust->total_orders - 1),
                            'total_spent_usd' => round(max(0.0, (float) $oldCust->total_spent_usd - $oldTotalUsd), 4),
                        ]);
                    }
                    if ($newCustomerId !== null && $newCust = Customer::query()->lockForUpdate()->find($newCustomerId)) {
                        $newCust->update([
                            'total_orders' => $newCust->total_orders + 1,
                            'total_spent_usd' => round((float) $newCust->total_spent_usd + $newTotalUsd, 4),
                            'last_order_at' => $freshSale->sold_at ?? now(),
                        ]);
                    }
                }
            }

            return $freshSale->load(['user', 'customer', 'items.comboSelections', 'payments.paymentMethod']);
        });
    }

    /**
     * Permanently deletes a sale invoice (Admin only), reverting inventory if it was still completed.
     */
    public function deleteSaleByAdmin(Sale $sale, int $adminUserId): void
    {
        DB::transaction(function () use ($sale, $adminUserId): void {
            $lockedSale = Sale::query()
                ->with(['items.comboSelections', 'payments.paymentMethod', 'cashSession'])
                ->lockForUpdate()
                ->findOrFail($sale->id);

            $session = CashSession::query()->lockForUpdate()->findOrFail($lockedSale->cash_session_id);

            if ($lockedSale->status === 'completed') {
                $this->restoreSaleInventory(
                    $lockedSale,
                    'sale_delete_in',
                    $adminUserId,
                    "Eliminación de factura {$lockedSale->invoice_number} por Admin"
                );

                if ($session->status === 'open') {
                    $this->revertOpenCashSessionTotals($lockedSale, $session);
                }

                $this->revertCustomerTotals($lockedSale);
            }

            WhatsAppOrder::query()->where('sale_id', $lockedSale->id)->update(['sale_id' => null]);

            $lockedSale->delete();
        });
    }

    protected function restoreSaleInventory(Sale $sale, string $movementType, int $userId, string $notes): void
    {
        foreach ($sale->items as $item) {
            if ($item->item_type === 'product' && $item->product_id) {
                $product = Product::query()->lockForUpdate()->find($item->product_id);
                if ($product) {
                    $this->inventoryService->recordProductMovement(
                        $product,
                        (int) $item->quantity,
                        $movementType,
                        (float) $item->unit_cost_usd,
                        'Sale',
                        $sale->id,
                        $userId,
                        $notes
                    );
                }
            } elseif ($item->item_type === 'combo') {
                foreach ($item->comboSelections as $sel) {
                    $product = Product::query()->lockForUpdate()->find($sel->product_id);
                    if ($product) {
                        $this->inventoryService->recordProductMovement(
                            $product,
                            (int) $sel->quantity,
                            $movementType,
                            (float) $sel->unit_cost_usd,
                            'Sale',
                            $sale->id,
                            $userId,
                            $notes." ({$item->description})"
                        );
                    }
                }
            }
        }
    }

    protected function revertOpenCashSessionTotals(Sale $sale, CashSession $session): void
    {
        [$netCashBs, $netCashUsd] = $this->calculateNetCashImpact($sale);

        $session->update([
            'expected_cash_bs' => round((float) $session->expected_cash_bs - $netCashBs, 2),
            'expected_cash_usd' => round((float) $session->expected_cash_usd - $netCashUsd, 2),
            'total_sales_usd' => round(max(0.0, (float) $session->total_sales_usd - (float) $sale->total_usd), 4),
            'total_cost_usd' => round(max(0.0, (float) $session->total_cost_usd - (float) $sale->total_cost_usd), 4),
            'estimated_profit_usd' => round((float) $session->estimated_profit_usd - (float) $sale->net_profit_usd, 4),
        ]);
    }

    protected function revertCustomerTotals(Sale $sale): void
    {
        if (! $sale->customer_id) {
            return;
        }

        $customer = Customer::query()->lockForUpdate()->find($sale->customer_id);
        if ($customer) {
            $customer->update([
                'total_orders' => max(0, $customer->total_orders - 1),
                'total_spent_usd' => round(max(0.0, (float) $customer->total_spent_usd - (float) $sale->total_usd), 4),
            ]);
        }
    }

    /**
     * @return array{0: float, 1: float}
     */
    protected function calculateNetCashImpact(Sale $sale): array
    {
        $cashBs = 0.0;
        $cashUsd = 0.0;

        foreach ($sale->payments as $payment) {
            if (! $payment->paymentMethod?->is_cash) {
                continue;
            }
            if ($payment->currency === 'VES') {
                $cashBs += (float) $payment->amount_original;
            } else {
                $cashUsd += (float) $payment->amount_original;
            }
        }

        return [
            round($cashBs - (float) $sale->change_bs, 2),
            round($cashUsd - (float) $sale->change_usd, 2),
        ];
    }
}
