<?php

namespace App\Http\Controllers\Management;

use App\Services\TradingAuditExportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TradingAuditExportController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('trading.exports.read'), 403);

        return Inertia::render('Trading/Exports');
    }

    public function download(Request $request, string $type, TradingAuditExportService $service): StreamedResponse
    {
        abort_unless($request->user()->can('trading.exports.read'), 403);
        $data = $request->validate([
            'from' => ['required', 'date', 'before_or_equal:today'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:today'],
        ]);
        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        abort_unless($from->diffInDays($to) <= 366, 422, 'Export date range cannot exceed 366 days.');

        return $service->download($type, $from, $to, $request->user(), $request);
    }
}
