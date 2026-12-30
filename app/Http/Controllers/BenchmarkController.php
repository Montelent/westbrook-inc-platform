<?php

namespace App\Http\Controllers;

use App\Models\BenchmarkIndex;
use App\Models\Currency;
use App\Services\BenchmarkReferenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BenchmarkController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('benchmark.read'), 403);

        return Inertia::render('Benchmarks/Index', [
            'benchmarks' => BenchmarkIndex::query()
                ->with(['currency:code,name', 'observations' => fn ($observations) => $observations->with('review')->latest('as_of_date')->limit(20)])
                ->orderBy('benchmark_code')
                ->get(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'permissions' => [
                'manage' => $user->can('benchmark.manage'),
                'record' => $user->can('benchmark.observations.record'),
                'review' => $user->can('benchmark.observations.review'),
            ],
        ]);
    }

    public function create(Request $request, BenchmarkReferenceService $service): RedirectResponse
    {
        $service->createBenchmark($request->all(), $request->user(), $request);

        return back()->with('success', 'Benchmark reference created.');
    }

    public function record(Request $request, string $benchmark, BenchmarkReferenceService $service): RedirectResponse
    {
        $service->recordObservation($request->all(), $benchmark, $request->user(), $request);

        return back()->with('success', 'Benchmark observation recorded for independent review.');
    }

    public function review(Request $request, string $observation, BenchmarkReferenceService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->reviewObservation($observation, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Benchmark observation review recorded.');
    }
}
