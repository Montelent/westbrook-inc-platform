<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\TradeOrderInstruction;
use App\Models\TradingOperationsException;
use App\Models\TradingOperationsExceptionEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradingOperationsExceptionService
{
    public function open(
        string $category,
        string $severity,
        string $sourceType,
        string $sourceUuid,
        string $title,
        string $description,
        array $details,
        User $actor,
        ?TradeOrderInstruction $order = null,
        ?InvestmentPortfolio $portfolio = null,
        ?Request $request = null,
    ): TradingOperationsException {
        return DB::transaction(function () use ($category, $severity, $sourceType, $sourceUuid, $title, $description, $details, $actor, $order, $portfolio, $request): TradingOperationsException {
            $exception = TradingOperationsException::query()->firstOrCreate(
                ['category' => $category, 'source_type' => $sourceType, 'source_uuid' => $sourceUuid],
                [
                    'uuid' => (string) Str::uuid(),
                    'severity' => $severity,
                    'status' => 'open',
                    'trade_order_instruction_id' => $order?->id,
                    'portfolio_id' => $portfolio?->id,
                    'title' => $title,
                    'description' => $description,
                    'details' => $details,
                    'opened_by' => $actor->id,
                ],
            );

            if ($exception->wasRecentlyCreated) {
                $this->event($exception, 'opened', $description, $details, $actor);
                if ($request) {
                    app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.exception.opened', 'Trading operations exception opened.', null, [
                        'exception_uuid' => $exception->uuid,
                        'category' => $category,
                        'severity' => $severity,
                        'source_type' => $sourceType,
                        'source_uuid' => $sourceUuid,
                    ]);
                }
            }

            return $exception;
        });
    }

    public function assign(string $uuid, int $assigneeId, User $actor, Request $request): TradingOperationsException
    {
        $this->authorize($actor);
        return DB::transaction(function () use ($uuid, $assigneeId, $actor, $request): TradingOperationsException {
            $exception = TradingOperationsException::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($exception->status !== 'resolved', 409, 'Resolved exceptions cannot be reassigned.');
            $assignee = User::query()->where('status', 'active')->findOrFail($assigneeId);

            $exception->forceFill(['assigned_to' => $assignee->id, 'status' => 'in_review'])->save();
            $this->event($exception, 'assigned', 'Exception assigned for investigation.', ['assignee_id' => $assignee->id], $actor);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.exception.assigned', 'Trading operations exception assigned.', null, [
                'exception_uuid' => $exception->uuid,
                'assigned_to' => $assignee->id,
            ]);

            return $exception;
        });
    }

    public function resolve(string $uuid, string $note, User $actor, Request $request): TradingOperationsException
    {
        $this->authorize($actor);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A resolution note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $note, $actor, $request): TradingOperationsException {
            $exception = TradingOperationsException::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($exception->status !== 'resolved', 409, 'This exception is already resolved.');

            $exception->forceFill([
                'status' => 'resolved',
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
                'resolution_note' => trim($note),
            ])->save();

            $this->event($exception, 'resolved', trim($note), [], $actor);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.exception.resolved', 'Trading operations exception resolved.', null, [
                'exception_uuid' => $exception->uuid,
                'resolution_note' => trim($note),
            ]);

            return $exception;
        });
    }

    private function event(TradingOperationsException $exception, string $type, ?string $note, array $metadata, User $actor): void
    {
        TradingOperationsExceptionEvent::create([
            'uuid' => (string) Str::uuid(),
            'exception_id' => $exception->id,
            'event_type' => $type,
            'note' => $note,
            'metadata' => $metadata,
            'actor_id' => $actor->id,
            'occurred_at' => now(),
        ]);
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->hasPermissionTo('trading.exceptions.manage') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
    }
}
