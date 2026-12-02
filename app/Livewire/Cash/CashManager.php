<?php

namespace App\Livewire\Cash;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Services\CashService;
use App\Support\CurrencyHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Control de Caja')]
class CashManager extends Component
{
    public string $currency = 'USD';

    public float $rate = 1.0;

    // Open session form
    public int $cash_register_id = 0;

    public string $opening_bs = '0';

    public string $opening_usd = '0';

    // Movement form
    public string $movement_type = 'out';

    public string $movement_currency = 'VES';

    public string $movement_amount = '0';

    public string $movement_reason = '';

    // Close session form
    public string $counted_cash_bs = '0';

    public string $counted_cash_usd = '0';

    public string $saved_cash_bs = '0';

    public string $saved_cash_usd = '0';

    public string $closing_notes = '';

    public ?int $lastClosedSessionId = null;

    // History filters (defaults to current month so it resets automatically at month-end)
    public string $historyMode = 'current_month'; // current_month | date | range

    public string $historyDate = '';

    public string $historyStartDate = '';

    public string $historyEndDate = '';

    public function mount(): void
    {
        $this->refreshCurrency();
        $this->cash_register_id = CashRegister::query()->where('is_active', true)->value('id') ?? 0;
        $this->resetHistoryFilters();
    }

    public function setHistoryMode(string $mode): void
    {
        if (! in_array($mode, ['current_month', 'date', 'range'], true)) {
            return;
        }

        $this->historyMode = $mode;

        if ($this->historyDate === '') {
            $this->historyDate = now()->format('Y-m-d');
        }
        if ($this->historyStartDate === '') {
            $this->historyStartDate = now()->startOfMonth()->format('Y-m-d');
        }
        if ($this->historyEndDate === '') {
            $this->historyEndDate = now()->format('Y-m-d');
        }
    }

    public function resetHistoryFilters(): void
    {
        $this->historyMode = 'current_month';
        $this->historyDate = now()->format('Y-m-d');
        $this->historyStartDate = now()->startOfMonth()->format('Y-m-d');
        $this->historyEndDate = now()->format('Y-m-d');
    }

    #[On('currency-changed')]
    #[On('rate-updated')]
    public function refreshCurrency(): void
    {
        $this->currency = CurrencyHelper::displayCurrency();
        $this->rate = CurrencyHelper::activeRate();
    }

    public function useLastRetainedAsOpening(): void
    {
        $latestClosed = CashSession::query()
            ->where('status', 'closed')
            ->latest('closed_at')
            ->latest('id')
            ->first();

        if ($latestClosed) {
            $this->opening_bs = (string) max(0.0, $latestClosed->retainedCashBs());
            $this->opening_usd = (string) max(0.0, $latestClosed->retainedCashUsd());
        }
    }

    public function fillSavedWithCounted(): void
    {
        $this->saved_cash_bs = (string) max(0.0, (float) $this->counted_cash_bs);
        $this->saved_cash_usd = (string) max(0.0, (float) $this->counted_cash_usd);
    }

    public function openSession(CashService $cashService): void
    {
        $this->validate([
            'cash_register_id' => ['required', 'exists:cash_registers,id'],
            'opening_bs' => ['required', 'numeric', 'min:0'],
            'opening_usd' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $cashService->openSession(
                $this->cash_register_id,
                Auth::id(),
                (float) $this->opening_bs,
                (float) $this->opening_usd
            );

            $this->lastClosedSessionId = null;
            $this->dispatch('notify', type: 'success', message: 'Jornada de caja abierta correctamente.');
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function registerMovement(CashService $cashService): void
    {
        $this->validate([
            'movement_type' => ['required', 'in:in,out'],
            'movement_currency' => ['required', 'in:VES,USD'],
            'movement_amount' => ['required', 'numeric', 'gt:0'],
            'movement_reason' => ['required', 'string', 'max:200'],
        ]);

        $session = $cashService->anyOpenSession();
        if (! $session) {
            $this->dispatch('notify', type: 'error', message: 'No hay caja abierta.');

            return;
        }

        try {
            $cashService->addMovement(
                $session,
                $this->movement_type,
                $this->movement_currency,
                (float) $this->movement_amount,
                $this->movement_reason,
                Auth::id()
            );

            $this->reset(['movement_amount', 'movement_reason']);
            $this->movement_amount = '0';
            $this->dispatch('notify', type: 'success', message: 'Movimiento de caja registrado.');
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function closeSession(CashService $cashService): void
    {
        $this->validate([
            'counted_cash_bs' => ['required', 'numeric', 'min:0'],
            'counted_cash_usd' => ['required', 'numeric', 'min:0'],
            'saved_cash_bs' => ['required', 'numeric', 'min:0'],
            'saved_cash_usd' => ['required', 'numeric', 'min:0'],
        ]);

        $session = $cashService->anyOpenSession();
        if (! $session) {
            $this->dispatch('notify', type: 'error', message: 'No hay caja abierta para cerrar.');

            return;
        }

        try {
            $closed = $cashService->closeSession(
                $session,
                (float) $this->counted_cash_bs,
                (float) $this->counted_cash_usd,
                $this->closing_notes ?: null,
                (float) $this->saved_cash_bs,
                (float) $this->saved_cash_usd
            );

            $this->lastClosedSessionId = $closed->id;
            $this->counted_cash_bs = '0';
            $this->counted_cash_usd = '0';
            $this->saved_cash_bs = '0';
            $this->saved_cash_usd = '0';
            $this->closing_notes = '';
            $this->dispatch('notify', type: 'success', message: "Turno cerrado. Subido/Guardado: Bs. {$closed->saved_cash_bs} / \${$closed->saved_cash_usd}. Ya puedes imprimir o descargar el reporte.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render(CashService $cashService)
    {
        $openSession = CashSession::query()
            ->where('status', 'open')
            ->with(['cashRegister', 'user', 'movements.user'])
            ->latest('opened_at')
            ->first();

        $summary = $openSession ? $cashService->sessionSummary($openSession) : null;

        [$historyFrom, $historyTo, $historyLabel] = $this->resolveHistoryWindow();

        $closedSessions = CashSession::query()
            ->where('status', 'closed')
            ->with(['cashRegister', 'user'])
            ->whereBetween('closed_at', [$historyFrom, $historyTo])
            ->latest('closed_at')
            ->latest('id')
            ->get();

        $latestClosedSession = CashSession::query()
            ->where('status', 'closed')
            ->latest('closed_at')
            ->latest('id')
            ->first();

        $lastClosedSession = $this->lastClosedSessionId
            ? CashSession::query()->with(['cashRegister', 'user'])->find($this->lastClosedSessionId)
            : null;

        return view('livewire.cash.cash-manager', [
            'registers' => CashRegister::query()->where('is_active', true)->get(),
            'openSession' => $openSession,
            'summary' => $summary,
            'closedSessions' => $closedSessions,
            'historyLabel' => $historyLabel,
            'historySavedBs' => round((float) $closedSessions->sum('saved_cash_bs'), 2),
            'historySavedUsd' => round((float) $closedSessions->sum('saved_cash_usd'), 2),
            'latestClosedSession' => $latestClosedSession,
            'lastClosedSession' => $lastClosedSession,
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    protected function resolveHistoryWindow(): array
    {
        if ($this->historyMode === 'date' && filled($this->historyDate)) {
            $date = Carbon::parse($this->historyDate);

            return [
                $date->copy()->startOfDay(),
                $date->copy()->endOfDay(),
                'Fecha: '.$date->format('d/m/Y'),
            ];
        }

        if ($this->historyMode === 'range' && filled($this->historyStartDate) && filled($this->historyEndDate)) {
            $start = Carbon::parse($this->historyStartDate)->startOfDay();
            $end = Carbon::parse($this->historyEndDate)->endOfDay();

            if ($start->greaterThan($end)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }

            return [
                $start,
                $end,
                'Período: '.$start->format('d/m/Y').' al '.$end->format('d/m/Y'),
            ];
        }

        $now = now();

        return [
            $now->copy()->startOfMonth(),
            $now->copy()->endOfMonth(),
            'Mes actual ('.$now->translatedFormat('M Y').')',
        ];
    }
}
