<?php

namespace App\Http\Controllers\Management;

use App\Models\ComplianceCase;
use App\Models\User;
use App\Services\ComplianceCaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ComplianceController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('compliance.access'), 403);
        $user = $request->user();
        abort_unless($user->can('compliance.cases.read'), 403);
        $filters = $request->validate([
            'category' => ['nullable', 'in:kyc_review,aml_review,sanctions_screening,complaint,transaction_review,operational,regulatory,other'],
            'severity' => ['nullable', 'in:low,medium,high,critical'],
            'status' => ['nullable', 'in:open,in_review,awaiting_information,resolved,closed'],
        ]);

        $cases = ComplianceCase::query()->with([
            'creator:id,name,email',
            'assignee:id,name,email',
            'assigner:id,name',
            'closer:id,name',
            'notes' => fn ($query) => $query->with('author:id,name')->orderBy('created_at'),
        ])
            ->when(! empty($filters['category']), fn ($query) => $query->where('category', $filters['category']))
            ->when(! empty($filters['severity']), fn ($query) => $query->where('severity', $filters['severity']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByRaw("CASE WHEN status = 'closed' THEN 1 ELSE 0 END")
            ->orderByDesc('created_at')->limit(100)->get();

        $assignees = $user->can('compliance.cases.assign')
            ? User::query()->where('status', 'active')
                ->whereHas('roles.permissions', fn ($query) => $query->where('permissions.slug', 'compliance.cases.manage'))
                ->select(['id', 'name', 'email'])->orderBy('name')->get()
            : collect();

        return Inertia::render('Portals/Compliance', [
            'cases' => $cases,
            'currentUserId' => $user->id,
            'assignees' => $assignees,
            'filters' => $filters,
            'permissions' => [
                'create' => $user->can('compliance.cases.create'),
                'assign' => $user->can('compliance.cases.assign'),
                'manage' => $user->can('compliance.cases.manage'),
                'note' => $user->can('compliance.cases.note'),
                'close' => $user->can('compliance.cases.close'),
                'tradeClearance' => $user->can('trading.compliance.clearance.read'),
            ],
        ]);
    }

    public function create(Request $request, ComplianceCaseService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'Compliance case created.');
    }

    public function assign(Request $request, string $case, ComplianceCaseService $service): RedirectResponse
    {
        $data = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->assign($case, $data['assigned_to'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Compliance case assigned.');
    }

    public function addNote(Request $request, string $case, ComplianceCaseService $service): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:8', 'max:2000']]);
        $service->addNote($case, $data['body'], $request->user(), $request);

        return back()->with('success', 'Internal compliance note added.');
    }

    public function progress(Request $request, string $case, ComplianceCaseService $service): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:in_review,awaiting_information,resolved'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->progress($case, $data['status'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Compliance case status updated.');
    }

    public function close(Request $request, string $case, ComplianceCaseService $service): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:8', 'max:500']]);
        $service->close($case, $data['note'], $request->user(), $request);

        return back()->with('success', 'Compliance case independently closed.');
    }
}
