<?php

namespace App\Services\Jobs;

use App\Enums\JobContractType;
use App\Enums\ProposalStatus;
use App\Models\ConnectsTransaction;
use App\Models\PlatformSetting;
use App\Models\ProjectJob;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConnectsService
{
    public function jobCostForBudget(int $budgetMaxCents, JobContractType $contractType): int
    {
        $rules = PlatformSetting::connectsRules();

        if ($contractType === JobContractType::Hourly) {
            return match (true) {
                $budgetMaxCents <= 2500 => $rules['small_job_connects'],
                $budgetMaxCents <= 6000 => $rules['medium_job_connects'],
                default => $rules['large_job_connects'],
            };
        }

        return match (true) {
            $budgetMaxCents <= 10000 => $rules['small_job_connects'],
            $budgetMaxCents <= 50000 => $rules['medium_job_connects'],
            default => $rules['large_job_connects'],
        };
    }

    /**
     * @return list<array{key: string, connects: int, price_cents: int, label: string, badge: string|null}>
     */
    public function bundles(): array
    {
        return [
            ['key' => 'starter', 'connects' => 40, 'price_cents' => 600, 'label' => '40 Connects Pack', 'badge' => null],
            ['key' => 'growth', 'connects' => 80, 'price_cents' => 1200, 'label' => '80 Connects Pack', 'badge' => 'Popular'],
            ['key' => 'agency', 'connects' => 150, 'price_cents' => 2000, 'label' => '150 Connects Pack', 'badge' => 'Best Value'],
        ];
    }

    /**
     * @return array{key: string, connects: int, price_cents: int, label: string, badge: string|null}|null
     */
    public function findBundle(string $key): ?array
    {
        foreach ($this->bundles() as $bundle) {
            if ($bundle['key'] === $key) {
                return $bundle;
            }
        }

        return null;
    }

    public function debit(
        User $user,
        int $amount,
        string $type,
        string $description,
        ?string $refType = null,
        ?int $refId = null,
    ): ConnectsTransaction {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['connects' => __('Connects amount must be positive.')]);
        }

        /** @var ConnectsTransaction $tx */
        $tx = DB::transaction(function () use ($user, $amount, $type, $description, $refType, $refId) {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->connects_balance < $amount) {
                throw ValidationException::withMessages([
                    'connects' => __('Insufficient Connects balance (:have available, :need required).', [
                        'have' => $locked->connects_balance,
                        'need' => $amount,
                    ]),
                ]);
            }

            $nextBalance = $locked->connects_balance - $amount;
            $locked->forceFill(['connects_balance' => $nextBalance])->save();

            return ConnectsTransaction::query()->create([
                'user_id' => $locked->id,
                'delta' => -$amount,
                'balance_after' => $nextBalance,
                'type' => $type,
                'reference_type' => $refType,
                'reference_id' => $refId,
                'description' => $description,
            ]);
        });

        $user->forceFill(['connects_balance' => $tx->balance_after])->syncOriginalAttribute('connects_balance');

        return $tx;
    }

    public function credit(
        User $user,
        int $amount,
        string $type,
        string $description,
        ?string $refType = null,
        ?int $refId = null,
    ): ConnectsTransaction {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['connects' => __('Connects amount must be positive.')]);
        }

        /** @var ConnectsTransaction $tx */
        $tx = DB::transaction(function () use ($user, $amount, $type, $description, $refType, $refId) {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $nextBalance = $locked->connects_balance + $amount;
            $locked->forceFill(['connects_balance' => $nextBalance])->save();

            return ConnectsTransaction::query()->create([
                'user_id' => $locked->id,
                'delta' => $amount,
                'balance_after' => $nextBalance,
                'type' => $type,
                'reference_type' => $refType,
                'reference_id' => $refId,
                'description' => $description,
            ]);
        });

        $user->forceFill(['connects_balance' => $tx->balance_after])->syncOriginalAttribute('connects_balance');

        return $tx;
    }

    public function refundForClosedJob(ProjectJob $job): int
    {
        if (! PlatformSetting::connectsRules()['refund_on_closed_job']) {
            return 0;
        }

        $proposals = $job->proposals()
            ->whereIn('status', [ProposalStatus::Submitted->value, ProposalStatus::Shortlisted->value, ProposalStatus::Interviewing->value])
            ->where('connects_spent', '>', 0)
            ->with('seller')
            ->get();

        $refunded = 0;

        foreach ($proposals as $proposal) {
            $alreadyRefunded = ConnectsTransaction::query()
                ->where('user_id', $proposal->seller_id)
                ->where('type', 'job_closed_refund')
                ->where('reference_type', Proposal::class)
                ->where('reference_id', $proposal->id)
                ->exists();

            if ($alreadyRefunded) {
                continue;
            }

            $this->credit(
                user: $proposal->seller,
                amount: $proposal->connects_spent,
                type: 'job_closed_refund',
                description: "Refunded Connects — job closed without hire: {$job->title}",
                refType: Proposal::class,
                refId: $proposal->id,
            );

            $refunded++;
        }

        return $refunded;
    }
}
