<?php

namespace App\Services;

use App\Models\TradeExecutionSettlementReport;
use App\Models\TradeExecutionStatementMatch;
use App\Models\TradeOrderInstruction;
use App\Models\TradingOperationsException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TradingAuditExportService
{
    public function download(string $type, CarbonImmutable $from, CarbonImmutable $to, User $actor, Request $request): StreamedResponse
    {
        abort_unless($actor->hasPermissionTo('trading.exports.read') || $actor->hasRole('super-admin'), 403);
        abort_unless(in_array($type, ['orders', 'settlements', 'statements', 'exceptions'], true), 404);

        $count = match ($type) {
            'orders' => TradeOrderInstruction::query()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
            'settlements' => TradeExecutionSettlementReport::query()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
            'statements' => TradeExecutionStatementMatch::query()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
            'exceptions' => TradingOperationsException::query()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
        };

        app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.audit_export.'.$type, 'Trading audit CSV export generated.', null, [
            'export_type' => $type,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'row_count' => $count,
        ]);

        $filename = 'westbrook-trading-'.$type.'-'.$from->toDateString().'-'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($type, $from, $to): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) return;

            match ($type) {
                'orders' => $this->writeOrders($output, $from, $to),
                'settlements' => $this->writeSettlements($output, $from, $to),
                'statements' => $this->writeStatements($output, $from, $to),
                'exceptions' => $this->writeExceptions($output, $from, $to),
            };

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function writeOrders($output, CarbonImmutable $from, CarbonImmutable $to): void
    {
        fputcsv($output, ['order_uuid','order_reference','portfolio_code','instrument_symbol','trader_code','side','order_type','quantity','limit_price','currency_code','status','created_by','reviewed_by','reviewed_at','review_note','latest_cash_holdings_check','latest_risk_check'], ',', '"', '\\');
        TradeOrderInstruction::query()->with(['portfolio','instrument','traderProfile','creator','reviewer','preTradeAssessments','preTradeRiskAssessments'])
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->lazyById(500)
            ->each(function (TradeOrderInstruction $order) use ($output): void {
                fputcsv($output, [
                    $order->uuid, $this->safeText($order->order_reference), $this->safeText($order->portfolio?->portfolio_code ?? ''),
                    $this->safeText($order->instrument?->symbol ?? ''), $this->safeText($order->traderProfile?->trader_code ?? ''),
                    $order->side, $order->order_type, (string) $order->quantity, $order->limit_price, $order->currency_code,
                    $order->status, $this->safeText($order->creator?->name ?? ''), $this->safeText($order->reviewer?->name ?? ''),
                    $order->reviewed_at?->toIso8601String(), $this->safeText($order->review_note ?? ''),
                    $order->preTradeAssessments->first()?->decision, $order->preTradeRiskAssessments->first()?->decision,
                ], ',', '"', '\\');
            });
    }

    private function writeSettlements($output, CarbonImmutable $from, CarbonImmutable $to): void
    {
        fputcsv($output, ['settlement_uuid','settlement_reference','status','settlement_date','cash_movement_direction','gross_amount','fee_amount','net_cash_amount','currency_code','fill_uuid','external_execution_reference','venue','order_reference','portfolio_code','review_decision','reviewer','reviewed_at'], ',', '"', '\\');
        TradeExecutionSettlementReport::query()->with(['fill.order.portfolio','fill.order','fill.review','review.reviewer'])
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->lazyById(500)
            ->each(function (TradeExecutionSettlementReport $settlement) use ($output): void {
                $fill = $settlement->fill;
                $order = $fill?->order;
                fputcsv($output, [
                    $settlement->uuid, $this->safeText($settlement->settlement_reference), $settlement->status,
                    $settlement->settlement_date?->toDateString(), $settlement->cash_movement_direction,
                    (string) $settlement->gross_amount, (string) $settlement->fee_amount, (string) $settlement->net_cash_amount,
                    $settlement->currency_code, $fill?->uuid, $this->safeText($fill?->external_execution_reference ?? ''),
                    $this->safeText($fill?->venue ?? ''), $this->safeText($order?->order_reference ?? ''),
                    $this->safeText($order?->portfolio?->portfolio_code ?? ''), $settlement->review?->decision,
                    $this->safeText($settlement->review?->reviewer?->name ?? ''), $settlement->review?->reviewed_at?->toIso8601String(),
                ], ',', '"', '\\');
            });
    }

    private function writeStatements($output, CarbonImmutable $from, CarbonImmutable $to): void
    {
        fputcsv($output, ['statement_match_uuid','source_institution','masked_account_reference','statement_reference','statement_line_reference','match_status','mismatch_reasons','fill_uuid','settlement_uuid','external_execution_reference','side','instrument_symbol','executed_quantity','execution_price','currency_code','gross_amount','fee_amount','net_cash_amount','settlement_status','review_decision','reviewer','reviewed_at'], ',', '"', '\\');
        TradeExecutionStatementMatch::query()->with(['fill','settlement','review.reviewer'])
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->lazyById(500)
            ->each(function (TradeExecutionStatementMatch $match) use ($output): void {
                fputcsv($output, [
                    $match->uuid, $this->safeText($match->source_institution), $this->safeText($match->masked_account_reference),
                    $this->safeText($match->statement_reference), $this->safeText($match->statement_line_reference), $match->match_status,
                    $this->safeText(implode('|', $match->mismatch_reasons ?? [])), $match->fill?->uuid, $match->settlement?->uuid,
                    $this->safeText($match->external_execution_reference), $match->side, $this->safeText($match->instrument_symbol),
                    (string) $match->executed_quantity, (string) $match->execution_price, $match->currency_code,
                    (string) $match->gross_amount, (string) $match->fee_amount, (string) $match->net_cash_amount,
                    $match->settlement_status, $match->review?->decision, $this->safeText($match->review?->reviewer?->name ?? ''),
                    $match->review?->reviewed_at?->toIso8601String(),
                ], ',', '"', '\\');
            });
    }

    private function writeExceptions($output, CarbonImmutable $from, CarbonImmutable $to): void
    {
        fputcsv($output, ['exception_uuid','category','severity','status','title','description','source_type','source_uuid','order_reference','portfolio_code','opened_by','assigned_to','created_at','resolved_by','resolved_at','resolution_note'], ',', '"', '\\');
        TradingOperationsException::query()->with(['order','portfolio','opener','assignee','resolver'])
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->lazyById(500)
            ->each(function (TradingOperationsException $exception) use ($output): void {
                fputcsv($output, [
                    $exception->uuid, $exception->category, $exception->severity, $exception->status,
                    $this->safeText($exception->title), $this->safeText($exception->description), $exception->source_type,
                    $exception->source_uuid, $this->safeText($exception->order?->order_reference ?? ''),
                    $this->safeText($exception->portfolio?->portfolio_code ?? ''), $this->safeText($exception->opener?->name ?? ''),
                    $this->safeText($exception->assignee?->name ?? ''), $exception->created_at?->toIso8601String(),
                    $this->safeText($exception->resolver?->name ?? ''), $exception->resolved_at?->toIso8601String(),
                    $this->safeText($exception->resolution_note ?? ''),
                ], ',', '"', '\\');
            });
    }

    private function safeText(string $value): string
    {
        return preg_match('/^[=+@\-\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
