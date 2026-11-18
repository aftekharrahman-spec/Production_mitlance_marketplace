<?php

namespace App\Console\Commands;

use App\Enums\LedgerDirection;
use App\Models\Currency;
use App\Models\LedgerEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Throwable;

class SystemReadinessCheck extends Command
{
    protected $signature = 'app:health-check';

    protected $description = 'Verify database connectivity, cache store, reference data, ledger zero-sum invariant, and storage writability';

    public function handle(): int
    {
        try {
            DB::select('SELECT 1');
        } catch (Throwable $e) {
            $this->error('Database connection failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $cacheOk = false;
        try {
            Cache::put('mitlance:readiness:probe', 'ok', 10);
            $cacheOk = Cache::get('mitlance:readiness:probe') === 'ok';
        } catch (Throwable) {
            $cacheOk = false;
        }

        $rolesCount = Role::query()->count();
        $hasUsd = Currency::query()->where('code', 'USD')->where('is_active', true)->exists();
        $storageOk = is_writable(storage_path('framework')) && is_writable(storage_path('logs'));

        $debits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Debit->value)->sum('amount_cents');
        $credits = (int) LedgerEntry::query()->where('direction', LedgerDirection::Credit->value)->sum('amount_cents');

        if ($debits !== $credits) {
            $this->error("Escrow ledger imbalance detected: debits={$debits} credits={$credits}");

            return self::FAILURE;
        }

        if (! $cacheOk || $rolesCount < 5 || ! $hasUsd || ! $storageOk) {
            $this->error('Readiness gate failed (cache='.($cacheOk ? 'ok' : 'fail').", roles={$rolesCount}, usd=".($hasUsd ? 'ok' : 'missing').', storage='.($storageOk ? 'ok' : 'readonly').').');

            return self::FAILURE;
        }

        $this->info("System ready: DB up, cache ok, {$rolesCount} RBAC roles, USD base currency active, ledger zero-sum verified ({$debits} == {$credits}).");

        return self::SUCCESS;
    }
}
