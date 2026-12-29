<?php

namespace App\Http\Controllers\Management;

use App\Models\GovernanceRequest;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\GovernanceAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserGovernanceController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->when($request->filled('search'), fn ($query) => $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower((string) $request->string('search')).'%'])->orWhereRaw('LOWER(email) LIKE ?', ['%'.mb_strtolower((string) $request->string('search')).'%'])))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (string) $request->string('status')))
            ->with('roles:id,name,slug')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'status' => $user->status, 'verified' => $user->email_verified_at !== null, 'roles' => $user->roles->pluck('slug')]);

        return Inertia::render('Management/Users/Index', [
            'users' => $users,
            'filters' => $request->only('search', 'status'),
            'roles' => Role::query()->orderBy('name')->get(['id', 'name', 'slug']),
            'requests' => GovernanceRequest::query()->with(['requester:id,name', 'subject:id,name,email', 'reviewer:id,name'])->latest()->limit(30)->get(),
            'invitations' => StaffInvitation::query()->with(['requester:id,name', 'approver:id,name'])->whereIn('status', ['pending_approval', 'pending_delivery', 'pending', 'delivery_failed'])->latest()->limit(30)->get(['id', 'uuid', 'name', 'email', 'role_ids', 'requested_by', 'approved_by', 'status', 'reason', 'expires_at', 'sent_at']),
        ]);
    }

    public function requestChange(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['status', 'roles'])],
            'reason' => ['required', 'string', 'min:12', 'max:500'],
            'status' => ['required_if:action,status', Rule::in(['active', 'suspended', 'closed'])],
            'roles' => ['required_if:action,roles', 'array', 'max:10'],
            'roles.*' => ['integer', 'distinct', 'exists:roles,id'],
        ]);

        abort_if($request->user()->is($user), 422, 'You cannot change your own account privileges or status.');
        if ($data['action'] === 'roles') {
            $selected = Role::whereIn('id', $data['roles'])->pluck('slug');
            abort_if($selected->contains('super-admin'), 403, 'Super administrator assignment requires the break-glass provisioning process.');
        }

        $payload = $data['action'] === 'status' ? ['status' => $data['status']] : ['role_ids' => array_values($data['roles'])];
        DB::transaction(function () use ($request, $user, $data, $payload): void {
            GovernanceRequest::create([
                'requested_by' => $request->user()->id,
                'subject_id' => $user->id,
                'action' => $data['action'],
                'payload' => $payload,
                'reason' => $data['reason'],
            ]);

            app(GovernanceAudit::class)->record($request, $request->user()->id, $user->id, 'governance.requested.'.$data['action'], $data['reason'], null, $payload);
        });

        return back()->with('success', 'Change request submitted for independent approval.');
    }

    public function review(Request $request, GovernanceRequest $governanceRequest, GovernanceAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'review_note' => ['required', 'string', 'min:8', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $governanceRequest, $data, $audit): void {
            $change = GovernanceRequest::query()->lockForUpdate()->findOrFail($governanceRequest->id);
            abort_if($change->status !== 'pending', 409, 'This request has already been reviewed.');
            abort_if($change->requested_by === $request->user()->id, 403, 'The requester cannot approve their own request.');
            abort_if($change->subject_id === $request->user()->id, 403, 'You cannot approve a change to your own account.');

            $subject = User::query()->lockForUpdate()->findOrFail($change->subject_id);
            $before = ['status' => $subject->status, 'roles' => $subject->roles()->pluck('slug')->all()];

            if ($data['decision'] === 'approve') {
                if ($change->action === 'status') {
                    $nextStatus = $change->payload['status'];
                    if ($subject->hasRole('super-admin') && $nextStatus !== 'active') {
                        $remaining = User::where('status', 'active')->where('id', '<>', $subject->id)->whereHas('roles', fn ($q) => $q->where('slug', 'super-admin'))->lockForUpdate()->pluck('id')->count();
                        abort_if($remaining < 1, 422, 'The last active super administrator cannot be suspended or closed.');
                    }
                    $subject->forceFill(['status' => $nextStatus])->save();
                } elseif ($change->action === 'roles') {
                    $roles = Role::whereIn('id', $change->payload['role_ids'])->get();
                    abort_if($roles->contains('slug', 'super-admin'), 403, 'Super administrator assignment is not available through this workflow.');
                    if ($subject->hasRole('super-admin')) {
                        $remaining = User::where('status', 'active')->where('id', '<>', $subject->id)->whereHas('roles', fn ($q) => $q->where('slug', 'super-admin'))->lockForUpdate()->pluck('id')->count();
                        abort_if($remaining < 1, 422, 'The last active super administrator cannot lose this role.');
                    }
                    $subject->roles()->sync($roles->modelKeys());
                }
            }

            $after = ['status' => $subject->fresh()->status, 'roles' => $subject->fresh()->roles()->pluck('slug')->all()];
            $change->forceFill(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $request->user()->id, 'review_note' => $data['review_note'], 'reviewed_at' => now()])->save();
            $audit->record($request, $request->user()->id, $subject->id, 'governance.'.$change->action.'.'.$change->status, $change->reason, $before, $after);
        });

        return back()->with('success', 'Governance request reviewed.');
    }
}
