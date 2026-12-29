<?php

namespace App\Http\Controllers\Management;

use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Services\GovernanceAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class StaffInvitationController extends Controller
{
    public function store(Request $request, GovernanceAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'role_ids' => ['required', 'array', 'min:1', 'max:8'],
            'role_ids.*' => ['required', 'integer', 'distinct', 'exists:roles,id'],
            'reason' => ['required', 'string', 'min:12', 'max:500'],
        ]);

        $roles = Role::query()->whereIn('id', $data['role_ids'])->get();
        abort_if($roles->count() !== count($data['role_ids']) || $roles->contains(fn (Role $role) => in_array($role->slug, ['super-admin', 'investor'], true)), 422, 'This invitation workflow is limited to non-investor staff roles. Super-admin provisioning uses the break-glass process.');
        abort_if(User::whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->exists(), 422, 'An account already exists for this email address.');
        abort_if(StaffInvitation::whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->whereIn('status', ['pending_approval', 'pending_delivery', 'pending'])->exists(), 422, 'An active invitation already exists for this email address.');

        DB::transaction(function () use ($request, $data, $audit): void {
            $invitation = StaffInvitation::create([
                'uuid' => (string) Str::uuid(),
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'role_ids' => array_map('intval', array_values($data['role_ids'])),
                'requested_by' => $request->user()->id,
                'status' => 'pending_approval',
                'reason' => $data['reason'],
            ]);
            $audit->record($request, $request->user()->id, null, 'staff_invitation.requested', $data['reason'], null, ['invitation_id' => $invitation->id, 'email' => $invitation->email, 'role_ids' => $invitation->role_ids]);
        });

        return back()->with('success', 'Staff invitation submitted for independent approval. No email has been sent yet.');
    }

    public function approve(Request $request, StaffInvitation $invitation, GovernanceAudit $audit): RedirectResponse
    {
        $token = Str::random(64);
        $record = DB::transaction(function () use ($request, $invitation, $audit, $token): StaffInvitation {
            $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_if($locked->status !== 'pending_approval', 409, 'This invitation is no longer awaiting approval.');
            abort_if($locked->requested_by === $request->user()->id, 403, 'The requester cannot approve their own invitation.');
            abort_if(User::whereRaw('LOWER(email) = ?', [mb_strtolower($locked->email)])->exists(), 422, 'An account now exists for this email address.');
            $locked->forceFill([
                'approved_by' => $request->user()->id,
                'status' => 'pending_delivery',
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(48),
            ])->save();
            $audit->record($request, $request->user()->id, null, 'staff_invitation.approved', $locked->reason, ['status' => 'pending_approval'], ['invitation_id' => $locked->id, 'email' => $locked->email, 'expires_at' => $locked->expires_at->toIso8601String()]);

            return $locked;
        });

        try {
            Notification::route('mail', $record->email)->notify(new StaffInvitationNotification(
                route('invitations.show', ['invitation' => $record->uuid, 'token' => $token]),
                $request->user()->name,
                $record->expires_at->toDayDateTimeString(),
            ));
            DB::transaction(function () use ($request, $record, $audit): void {
                $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($record->id);
                if ($locked->status === 'pending_delivery') {
                    $locked->forceFill(['status' => 'pending', 'sent_at' => now()])->save();
                    $audit->record($request, $request->user()->id, null, 'staff_invitation.email_sent', $locked->reason, ['status' => 'pending_delivery'], ['invitation_id' => $locked->id, 'email' => $locked->email]);
                }
            });
        } catch (\Throwable $exception) {
            report($exception);
            DB::transaction(function () use ($request, $record, $audit): void {
                $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($record->id);
                if ($locked->status === 'pending_delivery') {
                    $locked->forceFill(['status' => 'delivery_failed'])->save();
                    $audit->record($request, $request->user()->id, null, 'staff_invitation.delivery_failed', $locked->reason, ['status' => 'pending_delivery'], ['invitation_id' => $locked->id, 'email' => $locked->email]);
                }
            });

            return back()->withErrors(['invitation' => 'Approval was recorded, but email delivery failed. Use the resend action after checking mail configuration.']);
        }

        return back()->with('success', 'Invitation approved and email sent.');
    }

    public function resend(Request $request, StaffInvitation $invitation, GovernanceAudit $audit): RedirectResponse
    {
        $token = Str::random(64);
        $record = DB::transaction(function () use ($request, $invitation, $audit, $token): StaffInvitation {
            $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless(in_array($locked->status, ['pending', 'pending_delivery', 'delivery_failed'], true), 409);
            $before = ['status' => $locked->status, 'expires_at' => $locked->expires_at?->toIso8601String()];
            $locked->forceFill([
                'token_hash' => hash('sha256', $token),
                'status' => 'pending_delivery',
                'expires_at' => now()->addHours(48),
            ])->save();
            $audit->record($request, $request->user()->id, null, 'staff_invitation.resent', $locked->reason, $before, ['invitation_id' => $locked->id, 'email' => $locked->email, 'expires_at' => $locked->expires_at->toIso8601String()]);

            return $locked;
        });

        try {
            Notification::route('mail', $record->email)->notify(new StaffInvitationNotification(
                route('invitations.show', ['invitation' => $record->uuid, 'token' => $token]),
                $request->user()->name,
                $record->expires_at->toDayDateTimeString(),
            ));
            DB::transaction(function () use ($request, $record, $audit): void {
                $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($record->id);
                if ($locked->status === 'pending_delivery') {
                    $locked->forceFill(['status' => 'pending', 'sent_at' => now()])->save();
                    $audit->record($request, $request->user()->id, null, 'staff_invitation.email_sent', $locked->reason, ['status' => 'pending_delivery'], ['invitation_id' => $locked->id, 'email' => $locked->email]);
                }
            });
        } catch (\Throwable $exception) {
            report($exception);
            DB::transaction(function () use ($request, $record, $audit): void {
                $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($record->id);
                if ($locked->status === 'pending_delivery') {
                    $locked->forceFill(['status' => 'delivery_failed'])->save();
                    $audit->record($request, $request->user()->id, null, 'staff_invitation.delivery_failed', $locked->reason, ['status' => 'pending_delivery'], ['invitation_id' => $locked->id, 'email' => $locked->email]);
                }
            });

            return back()->withErrors(['invitation' => 'Email delivery failed. Check mail configuration and retry.']);
        }

        return back()->with('success', 'A fresh single-use invitation link has been sent.');
    }

    public function cancel(Request $request, StaffInvitation $invitation, GovernanceAudit $audit): RedirectResponse
    {
        abort_if(in_array($invitation->status, ['accepted', 'cancelled'], true), 409);
        DB::transaction(function () use ($request, $invitation, $audit): void {
            $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_if(in_array($locked->status, ['accepted', 'cancelled'], true), 409);
            $before = ['status' => $locked->status];
            $locked->forceFill(['status' => 'cancelled', 'token_hash' => null])->save();
            $audit->record($request, $request->user()->id, null, 'staff_invitation.cancelled', $locked->reason, $before, ['invitation_id' => $locked->id, 'email' => $locked->email, 'status' => 'cancelled']);
        });

        return back()->with('success', 'Invitation cancelled.');
    }

    public function show(Request $request, string $invitation): Response
    {
        $record = StaffInvitation::where('uuid', $invitation)->firstOrFail();
        $valid = $record->status === 'pending'
            && $record->expires_at?->isFuture()
            && is_string($request->query('token'))
            && $record->token_hash !== null
            && hash_equals($record->token_hash, hash('sha256', $request->query('token')));
        abort_unless($valid, 410, 'This invitation is invalid, expired or has already been used.');

        return Inertia::render('Auth/AcceptInvitation', ['invitation' => ['name' => $record->name, 'email' => $record->email], 'token' => $request->query('token'), 'uuid' => $record->uuid]);
    }

    public function accept(Request $request, string $invitation, GovernanceAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'confirmed', 'min:14', 'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/'],
        ]);

        DB::transaction(function () use ($request, $invitation, $data, $audit): void {
            $record = StaffInvitation::where('uuid', $invitation)->lockForUpdate()->firstOrFail();
            abort_unless($record->status === 'pending' && $record->expires_at?->isFuture() && $record->token_hash !== null && hash_equals($record->token_hash, hash('sha256', $data['token'])), 410, 'This invitation is invalid, expired or has already been used.');
            abort_if(User::whereRaw('LOWER(email) = ?', [mb_strtolower($record->email)])->exists(), 409, 'An account already exists for this email address.');
            $user = User::create([
                'name' => $record->name,
                'email' => $record->email,
                'password' => $data['password'],
                'status' => 'active',
                'email_verified_at' => now(),
            ]);
            $user->roles()->sync($record->role_ids);
            $record->forceFill(['status' => 'accepted', 'accepted_at' => now(), 'token_hash' => null])->save();
            $audit->record($request, null, $user->id, 'staff_invitation.accepted', 'Staff member accepted an administrator-approved invitation.', null, ['email' => $user->email, 'role_ids' => $record->role_ids, 'status' => 'active']);
        });

        return redirect('/login')->with('success', 'Your account is active. Sign in and complete multi-factor authentication before accessing staff workspaces.');
    }
}
