<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\CurrencyExchangeRate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CurrencyExchangeRateService
{
    public function create(array $input, User $actor, Request $request): CurrencyExchangeRate
    {
        $this->authorize($actor, 'fx.rates.create');
        abort_unless($actor->status === 'active', 403, 'Only active staff may create FX reference rates.');
        $data = $this->validated($input);

        return DB::transaction(function () use ($data, $actor, $request): CurrencyExchangeRate {
            $base = Currency::query()->lockForUpdate()->where('code', $data['base_currency_code'])->firstOrFail();
            $quote = Currency::query()->lockForUpdate()->where('code', $data['quote_currency_code'])->firstOrFail();
            abort_unless($base->is_active && $quote->is_active, 422, 'Both currencies must be active.');
            abort_unless($base->code !== $quote->code, 422, 'Base and quote currencies must be different.');

            $rate = CurrencyExchangeRate::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'fx.rate.created', 'FX reference rate created as a draft.', null, [
                'rate_uuid' => $rate->uuid,
                'base_currency_code' => $rate->base_currency_code,
                'quote_currency_code' => $rate->quote_currency_code,
                'effective_at' => $rate->effective_at->toIso8601String(),
                'source_type' => $rate->source_type,
            ]);

            return $rate;
        });
    }

    public function updateDraft(string $uuid, array $input, string $note, User $actor, Request $request): CurrencyExchangeRate
    {
        $this->authorize($actor, 'fx.rates.create');
        abort_unless(strlen(trim($note)) >= 8, 422, 'A draft update note of at least 8 characters is required.');
        $data = $this->validated($input);

        return DB::transaction(function () use ($uuid, $data, $note, $actor, $request): CurrencyExchangeRate {
            $rate = CurrencyExchangeRate::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($rate->created_by === $actor->id && $rate->status === 'draft', 403, 'Only the maker may update their own FX rate draft.');
            $base = Currency::query()->lockForUpdate()->where('code', $data['base_currency_code'])->firstOrFail();
            $quote = Currency::query()->lockForUpdate()->where('code', $data['quote_currency_code'])->firstOrFail();
            abort_unless($base->is_active && $quote->is_active && $base->code !== $quote->code, 422, 'Select two different active currencies.');

            $rate->forceFill([
                ...$data,
                'updated_by' => $actor->id,
                'update_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'fx.rate.draft_updated', 'FX reference-rate draft updated.', null, [
                'rate_uuid' => $rate->uuid,
                'update_note' => $note,
            ]);

            return $rate;
        });
    }

    public function submit(string $uuid, User $actor, Request $request): CurrencyExchangeRate
    {
        $this->authorize($actor, 'fx.rates.submit');

        return DB::transaction(function () use ($uuid, $actor, $request): CurrencyExchangeRate {
            $rate = CurrencyExchangeRate::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($rate->created_by === $actor->id && $rate->status === 'draft', 403, 'Only the maker may submit their own FX rate draft.');
            $base = Currency::query()->lockForUpdate()->findOrFail($rate->base_currency_code);
            $quote = Currency::query()->lockForUpdate()->findOrFail($rate->quote_currency_code);
            abort_unless($base->is_active && $quote->is_active, 422, 'Both currencies must remain active when the rate is submitted.');
            $rate->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'fx.rate.submitted', 'FX reference rate submitted for independent review.', null, [
                'rate_uuid' => $rate->uuid,
            ]);

            return $rate;
        });
    }

    public function review(string $uuid, string $decision, string $note, User $actor, Request $request): CurrencyExchangeRate
    {
        $this->authorize($actor, 'fx.rates.review');
        abort_unless(in_array($decision, ['verify', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'An independent review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): CurrencyExchangeRate {
            $rate = CurrencyExchangeRate::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($rate->status === 'in_review', 409, 'Only submitted FX reference rates can be reviewed.');
            abort_unless($rate->created_by !== $actor->id, 403, 'The FX rate maker cannot verify their own rate.');
            $rate->forceFill([
                'status' => $decision === 'verify' ? 'verified' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'fx.rate.'.$rate->status, 'Independent FX reference-rate review recorded.', null, [
                'rate_uuid' => $rate->uuid,
                'review_note' => $note,
            ]);

            return $rate;
        });
    }

    private function validated(array $input): array
    {
        $input['base_currency_code'] = strtoupper((string) ($input['base_currency_code'] ?? ''));
        $input['quote_currency_code'] = strtoupper((string) ($input['quote_currency_code'] ?? ''));

        return validator($input, [
            'base_currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'quote_currency_code' => ['required', 'string', 'size:3', 'different:base_currency_code', 'exists:currencies,code'],
            'rate' => ['required', 'numeric', 'gt:0', 'decimal:0,12', 'regex:/^\d{1,12}(\.\d{1,12})?$/'],
            'effective_at' => ['required', 'date'],
            'source_type' => ['required', 'in:published_reference,bank_quote,broker_quote,manual_other'],
            'source_reference' => ['required', 'string', 'min:2', 'max:255'],
            'source_note' => ['required', 'string', 'min:8', 'max:1000'],
        ])->validate();
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
    }
}
