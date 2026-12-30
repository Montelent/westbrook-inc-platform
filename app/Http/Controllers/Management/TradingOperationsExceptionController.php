<?php

namespace App\Http\Controllers\Management;

use App\Models\TradingOperationsException;
use App\Models\User;
use App\Services\TradingOperationsExceptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TradingOperationsExceptionController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('trading.exceptions.read'), 403);

        return Inertia::render('Trading/Exceptions', [
            'exceptions' => TradingOperationsException::query()
                ->with([
                    'order:id,uuid,order_reference,status',
                    'portfolio:id,uuid,portfolio_code,name',
                    'opener:id,name',
                    'assignee:id,name',
                    'resolver:id,name',
                    'events.actor:id,name',
                ])
                ->latest()
                ->limit(300)
                ->get(),
            'users' => User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function assign(Request $request, string $exception, TradingOperationsExceptionService $service): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['required', 'integer', 'exists:users,id']]);
        $service->assign($exception, (int) $data['assigned_to'], $request->user(), $request);

        return back()->with('success', 'Trading operations exception assigned.');
    }

    public function resolve(Request $request, string $exception, TradingOperationsExceptionService $service): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:8', 'max:1000']]);
        $service->resolve($exception, $data['note'], $request->user(), $request);

        return back()->with('success', 'Trading operations exception resolved.');
    }
}
