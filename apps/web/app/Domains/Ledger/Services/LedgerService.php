<?php

namespace App\Domains\Ledger\Services;

use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * PRD Section 14 & DATA-04:
 * Append-only double-entry financial ledger per currency with deadlock-free ascending ID row locks.
 */
final class LedgerService
{
    /** @var array<string, string> */
    private const ACCOUNT_TYPES = [
        'provider_clearing' => 'asset',
        'provider_fee_expense' => 'expense',
        'tax_payable' => 'liability',
        'platform_revenue' => 'revenue',
        'creator_pending_liability' => 'liability',
        'creator_available_liability' => 'liability',
        'creator_reserve_liability' => 'liability',
        'payout_reserved_liability' => 'liability',
        'payout_clearing' => 'asset',
        'refund_contra_revenue' => 'expense',
    ];

    public function getOrCreateAccount(string $accountCode, ?int $ownerUserId, string $currency): LedgerAccount
    {
        if (! isset(self::ACCOUNT_TYPES[$accountCode])) {
            throw new InvalidArgumentException("Unknown ledger account code [{$accountCode}].");
        }

        $curr = strtoupper(trim($currency));
        $existing = LedgerAccount::query()
            ->where('account_code', $accountCode)
            ->where('currency', $curr)
            ->when($ownerUserId === null, fn ($q) => $q->whereNull('owner_user_id'), fn ($q) => $q->where('owner_user_id', $ownerUserId))
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return LedgerAccount::query()->create([
            'account_code' => $accountCode,
            'account_type' => self::ACCOUNT_TYPES[$accountCode],
            'owner_user_id' => $ownerUserId,
            'currency' => $curr,
            'balance_minor' => 0,
        ]);
    }

    /**
     * Posts a balanced double-entry journal atomically inside the active transaction.
     *
     * @param  list<array{account_code: string, owner_user_id: ?int, debit_minor?: int, credit_minor?: int}>  $lines
     */
    public function postBalancedEntry(
        string $currency,
        string $entryType,
        string $referenceType,
        int $referenceId,
        string $description,
        array $lines,
        ?User $actor = null,
        ?string $correlationId = null,
        ?int $reversesEntryId = null,
    ): JournalEntry {
        $curr = strtoupper(trim($currency));
        $filtered = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($lines as $line) {
            $debit = (int) ($line['debit_minor'] ?? 0);
            $credit = (int) ($line['credit_minor'] ?? 0);
            if ($debit === 0 && $credit === 0) {
                continue;
            }
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)) {
                throw new InvalidArgumentException('Each journal line must have strictly positive debit OR credit, never both.');
            }
            $totalDebit += $debit;
            $totalCredit += $credit;
            $filtered[] = [
                'account' => $this->getOrCreateAccount($line['account_code'], $line['owner_user_id'] ?? null, $curr),
                'debit_minor' => $debit,
                'credit_minor' => $credit,
            ];
        }

        if ($filtered === [] || $totalDebit !== $totalCredit) {
            throw new RuntimeException(
                "Ledger imbalance rejected: debits ({$totalDebit}) !== credits ({$totalCredit}) in currency {$curr}."
            );
        }

        return DB::transaction(function () use (
            $curr,
            $entryType,
            $referenceType,
            $referenceId,
            $description,
            $filtered,
            $actor,
            $correlationId,
            $reversesEntryId
        ): JournalEntry {
            // Acquire row locks in ascending ID order to prevent deadlocks (lock-deadlock-prevention.md)
            $accountIds = collect($filtered)->pluck('account.id')->unique()->sort()->values()->all();
            $lockedAccounts = LedgerAccount::query()
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $entry = JournalEntry::query()->create([
                'currency' => $curr,
                'entry_type' => $entryType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'correlation_id' => $correlationId ?? (string) Str::uuid(),
                'description' => $description,
                'reverses_entry_id' => $reversesEntryId,
                'actor_user_id' => $actor?->id,
                'posted_at_utc' => now()->utc(),
            ]);

            foreach ($filtered as $row) {
                /** @var LedgerAccount $acc */
                $acc = $lockedAccounts->get($row['account']->id);
                $debit = $row['debit_minor'];
                $credit = $row['credit_minor'];

                DB::table('journal_lines')->insert([
                    'journal_entry_id' => $entry->id,
                    'ledger_account_id' => $acc->id,
                    'debit_minor' => $debit,
                    'credit_minor' => $credit,
                    'created_at' => now()->utc(),
                ]);

                // Asset & Expense are debit-normal; Liability & Revenue are credit-normal
                $delta = in_array($acc->account_type, ['asset', 'expense'], true)
                    ? ($debit - $credit)
                    : ($credit - $debit);

                $acc->balance_minor += $delta;
                $acc->save();
            }

            return $entry;
        });
    }

    public function accountBalanceMinor(string $accountCode, ?int $ownerUserId, string $currency): int
    {
        $curr = strtoupper(trim($currency));

        return (int) (LedgerAccount::query()
            ->where('account_code', $accountCode)
            ->where('currency', $curr)
            ->when($ownerUserId === null, fn ($q) => $q->whereNull('owner_user_id'), fn ($q) => $q->where('owner_user_id', $ownerUserId))
            ->value('balance_minor') ?? 0);
    }

    /**
     * Verifies double-entry conservation across the entire ledger for a currency.
     *
     * @return array{currency: string, total_debits_minor: int, total_credits_minor: int, balanced: bool}
     */
    public function trialBalance(string $currency): array
    {
        $curr = strtoupper(trim($currency));
        $row = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.currency', $curr)
            ->selectRaw('COALESCE(SUM(journal_lines.debit_minor), 0) as debits, COALESCE(SUM(journal_lines.credit_minor), 0) as credits')
            ->first();

        $debits = (int) ($row->debits ?? 0);
        $credits = (int) ($row->credits ?? 0);

        return [
            'currency' => $curr,
            'total_debits_minor' => $debits,
            'total_credits_minor' => $credits,
            'balanced' => $debits === $credits,
        ];
    }
}
