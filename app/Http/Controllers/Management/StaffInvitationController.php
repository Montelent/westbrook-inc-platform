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
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StaffInvitationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Management/Invitations/Index', [
            'invitations' => StaffInvitation::query()
                ->with(['requester:id,name', 'reviewer:id,name'])
                ->latest()
                ->limit(100)
                ->get(),
            'roles' => Role::query()->where('slug', '<>', 'super-admin')->orderBy('name')->get(['id', 'name', 'slug']),\n            'canReview' => $request->user()->can('roles.manage'),
        ]);
    }

    public function store(Request $request, GovernanceAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'role_ids' => ['required', 'array', 'min:1', 'max:10'],
            'role_ids.*' => ['required', 'integer', 'distinct', 'exists:roles,id'],
            'reason' => ['required', 'string', 'min:12', 'max:500'],
        ]);

        $email = Str::lower(trim($data['email']));
        abort_if(User::query()->whereRaw('LOWER(email) = ?', [$email])->exists(), 422, 'An account already exists for this email address.');

        $roles = Role::query()->whereIn('id', $data['role_ids'])->get();
        abort_if($roles->count() !== count($data['role_ids']) || $roles->contains('slug', 'super-admin'), 422, 'One or more selected roles are not available for invitation.');

        $pending = StaffInvitation::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereIn('status', ['pending_review', 'pending_acceptance', 'delivery_failed'])
            ->exists();
        abort_if($pending, 422, 'An invitation for this email is already awaiting action.');

        DB::transaction(function () use ($request, $audit, $data, $email, $roles): void {
            $invitation = StaffInvitation::create([
                'requested_by' => $request->user()->id,
                'name' => trim($data['name']),
                'email' => $email,
                'role_ids' => $roles->modelKeys(),
                'reason' => $data['reason'],
                'status' => 'pending_review',
            ]);

            $audit->record($request, $request->user()->id, null, 'staff_invitation.requested', $data['reason'], null, [
                'invitation_id' => $invitation->id,
                'email' => $email,
                'role_slugs' => $roles->pluck('slug')->all(),
                'status' => 'pending_review',
            ]);
        });

        return back()->with('success', 'Invitation submitted for independent approval. No email has been sent yet.');
    }

    public function review(Request $request, StaffInvitation $invitation, GovernanceAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'review_note' => ['required', 'string', 'min:8', 'max:500'],
        ]);

        $delivery = DB::transaction(function () use ($request, $invitation, $audit, $data): ?array {
            $record = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_if($record->status !== 'pending_review', 409, 'This invitation has already been reviewed.');
            $proposedRoles = Role::query()->whereIn('id', $record->role_ids)->get();
            abort_if($proposedRoles->count() !== count($record->role_ids) || $proposedRoles->contains('slug', 'super-admin'), 409, 'The proposed invitation roles are no longer valid.');
            abort_if($record->requested_by === $request->user()->id, 403, 'The requester cannot approve their own invitation.');

            $record->forceFill([
                'reviewed_by' => $request->user()->id,
                'review_note' => $data['review_note'],
                'reviewed_at' => now(),
                'status' => $data['decision'] === 'approve' ? 'pending_acceptance' : 'rejected',
            ]);

            $token = null;
            if ($data['decision'] === 'approve') {
                $token = Str::random(64);
                $record->token_hash = hash('sha256', $token);
                $record->expires_at = now()->addHours(48);
            }

            $record->save();
            $audit->record($request, $request->user()->id, null, 'staff_invitation.'.$record->status, $record->reason, [
                'status' => 'pending_review',
            ], [
                'invitation_id' => $record->id,
                'email' => $record->email,
                'role_ids' => $record->role_ids,
                'status' => $record->status,
                'expires_at' => $record->expires_at?->toIso8601String(),
            ]);

            return $token === null ? null : ['invitation' => $record->fresh(), 'token' => $token];
        });

        if ($delivery !== null) {
            try {
                Notification::route('mail', $delivery['invitation']->email)
                    ->notify(new StaffInvitationNotification($delivery['invitation'], $delivery['token']));
            } catch (Throwable $exception) {
                DB::transaction(function () use ($request, $delivery, $audit): void {
                    $record = StaffInvitation::query()->lockForUpdate()->findOrFail($delivery['invitation']->id);
                    if ($record->status === 'pending_acceptance') {
                        $record->forceFill(['status' => 'delivery_failed', 'token_hash' => null, 'expires_at' => null])->save();
                        $audit->record($request, $request->user()->id, null, 'staff_invitation.delivery_failed', $record->reason, [
                            'status' => 'pending_acceptance',
                        ], [
                            'invitation_id' => $record->id,
                            'email' => $record->email,
                            'status' => 'delivery_failed',
                        ]);
                    }
                });

                report($exception);

                return back()->withErrors(['delivery' => 'The invitation was approved but email delivery failed. Review mail configuration and use the resend action after correcting it.']);
            }
        }

        return back()->with('success', $data['decision'] === 'approve' ? 'Invitation approved and email delivery accepted by the configured mail transport.' : 'Invitation rejected.');
    }

    public function resend(Request $request, StaffInvitation $invitation, GovernanceAudit $audit): RedirectResponse
    {
        $delivery = DB::transaction(function () use ($request, $invitation, $audit): array {
            $record = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless(in_array($record->status, ['pending_acceptance', 'delivery_failed'], true), 409, 'This invitation cannot be resent.');
            abort_if($record->accepted_at !== null, 409, 'This invitation has already been accepted.');

            $token = Str::random(64);
            $record->forceFill([
                'status' => 'pending_acceptance',
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(48),
            ])->save();

            $audit->record($request, $request->user()->id, null, 'staff_invitation.resent', $record->reason, null, [
                'invitation_id' => $record->id,
                'email' => $record->email,
                'status' => 'pending_acceptance',
                'expires_at' => $record->expires_at->toIso8601String(),
            ]);

            return ['invitation' => $record->fresh(), 'token' => $token];
        });

        try {
            Notification::route('mail', $delivery['invitation']->email)
                ->notify(new StaffInvitationNotification($delivery['invitation'], $delivery['token']));
        } catch (Throwable $exception) {
            DB::transaction(function () use ($request, $delivery, $audit): void {
                $record = StaffInvitation::query()->lockForUpdate()->findOrFail($delivery['invitation']->id);
                if ($record->status === 'pending_acceptance') {
                    $record->forceFill(['status' => 'delivery_failed', 'token_hash' => null, 'expires_at' => null])->save();
                    $audit->record($request, $request->user()->id, null, 'staff_invitation.delivery_failed', $record->reason, null, [
                        'invitation_id' => $record->id,
                        'email' => $record->email,
                        'status' => 'delivery_failed',
                    ]);
                }
            });
            report($exception);

            return back()->withErrors(['delivery' => 'Email delivery failed. Check the configured mail transport and retry.']);
        }

        return back()->with('success', 'A new single-use invitation link has been sent. Any previous link is invalid.');
    }


    public function revoke(Request $request, StaffInvitation $invitation, GovernanceAudit $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $invitation, $audit): void {
            $record = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless(in_array($record->status, ['pending_review', 'pending_acceptance', 'delivery_failed'], true), 409, 'This invitation can no longer be revoked.');

            $before = ['status' => $record->status, 'email' => $record->email];
            $record->forceFill([
                'status' => 'revoked',
                'token_hash' => null,
                'expires_at' => null,
            ])->save();

            $audit->record($request, $request->user()->id, null, 'staff_invitation.revoked', $record->reason, $before, [
                'invitation_id' => $record->id,
                'email' => $record->email,
                'status' => 'revoked',
            ]);
        });

        return back()->with('success', 'Invitation revoked. Any previously issued link is invalid.');
    }

    public function showAcceptance(Request $request, int $invitation, string $token): \Symfony\Component\HttpFoundation\Response
    {
        $record = $this->validInvitation($invitation, $token);

        $response = Inertia::render('Auth/AcceptStaffInvitation', [
            'invitation' => $record->id,
            'token' => $token,
            'name' => $record->name,
            'email' => $record->email,
            'expires_at' => $record->expires_at->toIso8601String(),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function accept(Request $request, int $invitation, string $token, GovernanceAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(14)->mixedCase()->numbers()->symbols()],
        ]);

        DB::transaction(function () use ($request, $invitation, $token, $data, $audit): void {
            $record = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation);
            $this->assertValidToken($record, $token);
            abort_if(User::query()->whereRaw('LOWER(email) = ?', [$record->email])->exists(), 409, 'An account already exists for this invitation email.');

            $roles = Role::query()->whereIn('id', $record->role_ids)->get();
            abort_if($roles->count() !== count($record->role_ids) || $roles->contains('slug', 'super-admin'), 409, 'The invited role configuration is no longer valid.');

            $user = User::create([
                'name' => trim($data['name']),
                'email' => $record->email,
                'password' => $data['password'],
                'status' => 'pending',
                'email_verified_at' => now(),
            ]);
            $user->roles()->sync($roles->modelKeys());

            $record->forceFill([
                'status' => 'accepted',
                'accepted_at' => now(),
                'token_hash' => null,
            ])->save();

            $audit->record($request, null, $user->id, 'staff_invitation.accepted', $record->reason, null, [
                'invitation_id' => $record->id,
                'email' => $record->email,
                'status' => 'pending',
                'email_verified' => true,
                'role_slugs' => $roles->pluck('slug')->all(),
            ]);
        });

        return redirect('/login')->with('success', 'Your invitation has been accepted. Your account is pending administrator activation.');
    }

    private function validInvitation(int $id, string $token): StaffInvitation
    {
        $record = StaffInvitation::query()->findOrFail($id);
        $this->assertValidToken($record, $token);

        return $record;
    }

    private function assertValidToken(StaffInvitation $record, string $token): void
    {
        abort_unless(
            $record->status === 'pending_acceptance'
                && $record->token_hash !== null
                && hash_equals($record->token_hash, hash('sha256', $token))
                && $record->expires_at !== null
                && $record->expires_at->isFuture(),
            404,
            'This invitation link is invalid, expired or has already been used.'
        );
    }
}
