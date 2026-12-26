<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\StatementImport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class TreasuryStatementService
{
    public function createBankAccount(array $input, User $actor, Request $request): BankAccount
    {
        $this->authorize($actor, 'treasury.accounts.manage');
        $data = validator($input, [
            'name' => ['required', 'string', 'max:120'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'masked_reference' => ['required', 'string', 'max:64', 'regex:/^(?:\\*|x|X|•){2,}(?:[\\s-]?[A-Za-z0-9]){0,4}$/u'],
            'currency_code' => ['required', 'string', 'exists:currencies,code'],
            'ledger_account_id' => ['required', 'integer', 'exists:ledger_accounts,id', 'unique:bank_accounts,ledger_account_id'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): BankAccount {
            $currency = Currency::query()->where('code', $data['currency_code'])->lockForUpdate()->first();
            abort_unless($currency && $currency->is_active, 422, 'The selected currency is inactive.');

            $ledgerAccount = LedgerAccount::query()->lockForUpdate()->findOrFail($data['ledger_account_id']);
            abort_unless(
                $ledgerAccount->status === 'active'
                    && $ledgerAccount->is_control === false
                    && $ledgerAccount->account_type === 'asset'
                    && $ledgerAccount->currency_policy === 'single'
                    && $ledgerAccount->currency_code === $data['currency_code'],
                422,
                'A bank account must map to an active, non-control, single-currency asset ledger account with the same currency.'
            );

            $bankAccount = BankAccount::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'created_by' => $actor->id,
                'status' => 'active',
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.bank_account.created', 'Treasury bank account registered.', null, [
                'bank_account_id' => $bankAccount->id,
                'name' => $bankAccount->name,
                'masked_reference' => $bankAccount->masked_reference,
                'currency_code' => $bankAccount->currency_code,
                'ledger_account_id' => $bankAccount->ledger_account_id,
            ]);

            return $bankAccount;
        });
    }

    public function importCsv(BankAccount $bankAccount, UploadedFile $file, string $periodStart, string $periodEnd, User $actor, Request $request): StatementImport
    {
        $this->authorize($actor, 'treasury.statements.import');
        abort_unless($bankAccount->status === 'active', 409, 'Only active bank accounts can receive statement imports.');
        abort_unless($file->getSize() !== false && $file->getSize() <= 10 * 1024 * 1024, 422, 'Statement files cannot exceed 10 MB.');
        $this->assertDate($periodStart, 'period_start', 0);
        $this->assertDate($periodEnd, 'period_end', 0);
        abort_unless($periodStart <= $periodEnd, 422, 'Statement period end must be on or after the start date.');
        $hash = hash_file('sha256', $file->getRealPath());
        abort_unless(is_string($hash) && strlen($hash) === 64, 422, 'The uploaded statement could not be fingerprinted.');
        $existing = StatementImport::query()->where('bank_account_id', $bankAccount->id)->where('file_sha256', $hash)->first();
        if ($existing) {
            abort_unless($existing->period_start->toDateString() === $periodStart && $existing->period_end->toDateString() === $periodEnd, 409, 'This statement file was already imported with a different declared period.');

            return $existing;
        }

        $rows = $this->parseCsv($file, $bankAccount, $periodStart, $periodEnd);
        $uuid = (string) Str::uuid();
        $directory = 'treasury/statements/'.$bankAccount->uuid;
        $filename = $uuid.'.csv';
        $path = Storage::disk('local')->putFileAs($directory, $file, $filename);
        abort_if($path === false, 500, 'The private statement file could not be stored.');

        try {
            return DB::transaction(function () use ($bankAccount, $file, $periodStart, $periodEnd, $actor, $request, $hash, $rows, $uuid, $path): StatementImport {
                $lockedBankAccount = BankAccount::query()->lockForUpdate()->findOrFail($bankAccount->id);
                abort_unless($lockedBankAccount->status === 'active', 409, 'The treasury account was deactivated during import.');
                $existing = StatementImport::query()->where('bank_account_id', $bankAccount->id)->where('file_sha256', $hash)->lockForUpdate()->first();
                if ($existing) {
                    Storage::disk('local')->delete($path);
                    abort_unless($existing->period_start->toDateString() === $periodStart && $existing->period_end->toDateString() === $periodEnd, 409, 'This statement file was already imported with a different declared period.');

                    return $existing;
                }

                $import = StatementImport::create([
                    'uuid' => $uuid,
                    'bank_account_id' => $bankAccount->id,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'original_filename' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                    'storage_path' => $path,
                    'file_sha256' => $hash,
                    'record_count' => count($rows),
                    'status' => 'imported',
                    'imported_by' => $actor->id,
                    'imported_at' => now(),
                ]);

                foreach ($rows as $row) {
                    $import->lines()->create([
                        ...$row,
                        'uuid' => (string) Str::uuid(),
                        'status' => 'unmatched',
                    ]);
                }

                app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.statement.imported', 'Bank statement imported from canonical CSV.', null, [
                    'statement_import_id' => $import->id,
                    'bank_account_id' => $bankAccount->id,
                    'file_sha256' => $hash,
                    'record_count' => count($rows),
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                ]);

                return $import->load('lines');
            });
        } catch (QueryException $exception) {
            Storage::disk('local')->delete($path);
            $existing = StatementImport::query()->where('bank_account_id', $bankAccount->id)->where('file_sha256', $hash)->first();
            if ($existing) {
                abort_unless($existing->period_start->toDateString() === $periodStart && $existing->period_end->toDateString() === $periodEnd, 409, 'This statement file was already imported with a different declared period.');

                return $existing;
            }
            throw $exception;
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    private function parseCsv(UploadedFile $file, BankAccount $bankAccount, string $periodStart, string $periodEnd): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read uploaded statement.');
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '\\');
            abort_unless(is_array($header), 422, 'The CSV file is empty.');
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $required = ['transaction_date', 'value_date', 'reference', 'description', 'currency_code', 'amount'];
            $header = array_map(fn ($value) => trim((string) $value), $header);
            abort_unless(count($header) === count($required) && array_values($header) === $required, 422, 'Use the canonical CSV header and column order: '.implode(',', $required).'.');

            $rows = [];
            $lineNumber = 1;
            while (($values = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $lineNumber++;
                if ($values === [null] || $values === []) {
                    continue;
                }
                abort_unless(count($values) === count($required), 422, 'CSV row '.$lineNumber.' has an incorrect number of columns.');
                [$transactionDate, $valueDate, $reference, $description, $currencyCode, $amount] = array_map(fn ($value) => trim((string) $value), $values);
                $this->assertDate($transactionDate, 'transaction_date', $lineNumber);
                if ($valueDate !== '') {
                    $this->assertDate($valueDate, 'value_date', $lineNumber);
                }
                abort_unless($transactionDate >= $periodStart && $transactionDate <= $periodEnd, 422, 'CSV row '.$lineNumber.' is outside the declared statement period.');
                abort_unless($currencyCode === $bankAccount->currency_code, 422, 'CSV row '.$lineNumber.' currency does not match the bank account currency.');
                abort_unless((bool) preg_match('/^-?(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/', $amount), 422, 'CSV row '.$lineNumber.' amount must be a signed decimal with up to 8 fractional digits.');
                abort_if(preg_match('/^-?0(?:\.0{1,8})?$/', $amount), 422, 'CSV row '.$lineNumber.' amount cannot be zero.');
                abort_unless(strlen($reference) <= 120 && strlen($description) <= 240, 422, 'CSV row '.$lineNumber.' reference or description is too long.');
                abort_unless($description !== '', 422, 'CSV row '.$lineNumber.' description is required.');

                $row = [
                    'line_number' => $lineNumber,
                    'transaction_date' => $transactionDate,
                    'value_date' => $valueDate !== '' ? $valueDate : null,
                    'external_reference' => $reference !== '' ? $reference : null,
                    'description' => $description,
                    'currency_code' => $currencyCode,
                    'amount' => $amount,
                    'row_hash' => hash('sha256', implode('|', [$transactionDate, $valueDate, $reference, $description, $currencyCode, $amount])),
                ];
                $rows[] = $row;
                abort_if(count($rows) > 5000, 422, 'A statement import cannot exceed 5,000 rows.');
            }

            abort_if($rows === [], 422, 'The statement contains no transaction rows.');

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function assertDate(string $value, string $field, int $lineNumber): void
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $source = $lineNumber > 0 ? 'CSV row '.$lineNumber : 'Statement import';
        abort_unless($date && $date->format('Y-m-d') === $value, 422, $source.' has an invalid '.$field.' date; use YYYY-MM-DD.');
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasRole('super-admin') || $actor->hasPermissionTo($permission), 403);
    }
}
