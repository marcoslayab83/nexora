<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\Setting;
use App\Services\CashService;
use App\Support\SimpleXlsxExporter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashClosureReportController extends Controller
{
    public function print(CashSession $cashSession, CashService $cashService): View
    {
        $data = $cashService->closureReportData($cashSession);
        $data['businessName'] = (string) Setting::getValue('business_name', config('app.name', 'Nexora'));
        $data['businessSlogan'] = (string) Setting::getValue('business_slogan', config('app.slogan', ''));

        return view('reports.cash-closure-print', $data);
    }

    public function pdf(CashSession $cashSession, CashService $cashService): Response
    {
        $data = $cashService->closureReportData($cashSession);
        $data['businessName'] = (string) Setting::getValue('business_name', config('app.name', 'Nexora'));
        $data['businessSlogan'] = (string) Setting::getValue('business_slogan', config('app.slogan', ''));

        $dateSuffix = ($cashSession->closed_at ?? $cashSession->opened_at)->format('Ymd-Hi');

        return Pdf::loadView('pdf.cash-closure', $data)
            ->setPaper('letter', 'portrait')
            ->download("nexora-cierre-caja-{$cashSession->id}-{$dateSuffix}.pdf");
    }

    public function excel(CashSession $cashSession, CashService $cashService): StreamedResponse
    {
        $data = $cashService->closureReportData($cashSession);
        $businessName = (string) Setting::getValue('business_name', config('app.name', 'Nexora'));

        /** @var CashSession $session */
        $session = $data['session'];
        $summary = $data['summary'];
        $dateSuffix = ($session->closed_at ?? $session->opened_at)->format('Ymd-Hi');

        $summaryRows = [
            ["{$businessName} — Reporte de Cierre de Caja #{$session->id}"],
            ['Generado el', now()->format('d/m/Y H:i:s')],
            [],
            ['Dato General', 'Valor', 'Detalle / Equivalencia'],
            ['Caja Registradora', $session->cashRegister?->name ?? 'Principal', $session->cashRegister?->location ?? ''],
            ['Responsable / Cajero', $session->user?->name ?? 'N/A', $session->user?->email ?? ''],
            ['Estado', $session->status === 'closed' ? 'Cerrada' : 'Abierta', ''],
            ['Fecha Apertura', $session->opened_at?->format('d/m/Y H:i') ?? '—', ''],
            ['Fecha Cierre', $session->closed_at?->format('d/m/Y H:i') ?? 'Pendiente', ''],
            ['Tasa BCV Referencia (Bs/$)', round((float) $data['rate'], 4), 'Bs. por USD'],
            [],
            ['Concepto de Arqueo', 'Bolívares (Bs.)', 'Dólares (USD)'],
            ['Fondo Inicial de Apertura', round((float) $session->opening_bs, 2), round((float) $session->opening_usd, 2)],
            ['Efectivo Esperado en Caja', round((float) $session->expected_cash_bs, 2), round((float) $session->expected_cash_usd, 2)],
            ['Efectivo Contado al Cierre', round((float) ($session->counted_cash_bs ?? 0), 2), round((float) ($session->counted_cash_usd ?? 0), 2)],
            ['Diferencia (Contado - Esperado)', round((float) ($session->difference_bs ?? 0), 2), round((float) ($session->difference_usd ?? 0), 2)],
            ['Efectivo Subido / Guardado', round((float) $data['saved_cash_bs'], 2), round((float) $data['saved_cash_usd'], 2)],
            ['Efectivo que Queda en Caja (Fondo)', round((float) $data['retained_cash_bs'], 2), round((float) $data['retained_cash_usd'], 2)],
            [],
            ['Indicador Operativo', 'Valor', 'Referencia'],
            ['Total Subido / Guardado Equivalente USD', round((float) $data['saved_total_usd_eq'], 2), 'Bs/Tasa + USD'],
            ['Ventas Brutas Completadas', round((float) $summary['total_usd'], 2), $summary['sales_count'].' ticket(s) | Bs. '.number_format((float) $summary['total_bs'], 2, ',', '.')],
            ['Costo Real de Mercancía (USD)', round((float) $summary['total_cost_usd'], 2), 'Snapshot histórico'],
            ['Utilidad Estimada Turno (USD)', round((float) $summary['net_profit_usd'], 2), ''],
            ['Ventas Reversadas', (int) $data['reversed_count'], 'Eq. $'.number_format((float) $data['reversed_usd'], 2, '.', ',')],
            ['Entradas Manuales de Caja', round((float) $data['movements_in_bs'], 2).' Bs.', round((float) $data['movements_in_usd'], 2).' USD'],
            ['Salidas Manuales de Caja', round((float) $data['movements_out_bs'], 2).' Bs.', round((float) $data['movements_out_usd'], 2).' USD'],
            ['Notas de Cierre', $session->closing_notes ?? 'Sin observaciones', ''],
        ];

        $paymentRows = [
            ['Recaudación por Método de Pago'],
            ['Método de Pago', 'Moneda', 'Monto Original', 'Equivalente USD'],
        ];
        foreach ($summary['payments_by_method'] as $pm) {
            $paymentRows[] = [
                $pm->paymentMethod?->name ?? 'Método',
                $pm->currency,
                round((float) $pm->total_original, 2),
                round((float) $pm->total_usd, 2),
            ];
        }
        if (count($paymentRows) === 2) {
            $paymentRows[] = ['Sin cobros registrados en este turno', '', 0, 0];
        }

        $movementRows = [
            ['Movimientos Manuales de Caja'],
            ['Fecha / Hora', 'Tipo', 'Moneda', 'Monto', 'Motivo', 'Usuario'],
        ];
        foreach ($data['movements'] as $mov) {
            $movementRows[] = [
                $mov->created_at?->format('d/m/Y H:i') ?? '',
                $mov->type === 'in' ? 'Entrada (+)' : 'Salida (-)',
                $mov->currency,
                round((float) $mov->amount, 2),
                $mov->reason,
                $mov->user?->name ?? '',
            ];
        }
        if (count($movementRows) === 2) {
            $movementRows[] = ['Sin movimientos manuales registrados', '', '', 0, '', ''];
        }

        $salesRows = [
            ['Tickets / Facturas del Turno'],
            ['Ticket', 'Fecha', 'Canal', 'Cliente', 'Cajero', 'Total USD', 'Total Bs', 'Costo USD', 'Ganancia USD'],
        ];
        foreach ($data['sales'] as $sale) {
            $salesRows[] = [
                $sale->invoice_number,
                $sale->sold_at?->format('d/m/Y H:i') ?? '',
                $sale->channel,
                $sale->customer?->displayName() ?? 'General',
                $sale->user?->name ?? '',
                round((float) $sale->total_usd, 2),
                round((float) $sale->total_bs, 2),
                round((float) $sale->total_cost_usd, 2),
                round((float) $sale->net_profit_usd, 2),
            ];
        }
        if (count($salesRows) === 2) {
            $salesRows[] = ['Sin ventas completadas en este turno', '', '', '', '', 0, 0, 0, 0];
        }

        return SimpleXlsxExporter::download("nexora-cierre-caja-{$session->id}-{$dateSuffix}.xlsx", [
            [
                'title' => 'Resumen Arqueo',
                'rows' => $summaryRows,
                'styled_rows' => [1 => 1, 4 => 2, 12 => 2, 17 => 3, 20 => 2, 21 => 3],
            ],
            [
                'title' => 'Metodos de Pago',
                'rows' => $paymentRows,
                'styled_rows' => [1 => 1, 2 => 2],
            ],
            [
                'title' => 'Movimientos Caja',
                'rows' => $movementRows,
                'styled_rows' => [1 => 1, 2 => 2],
            ],
            [
                'title' => 'Ventas Turno',
                'rows' => $salesRows,
                'styled_rows' => [1 => 1, 2 => 2],
            ],
        ]);
    }
}
