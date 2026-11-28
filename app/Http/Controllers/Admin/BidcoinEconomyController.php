<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\BidcoinTransaction;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Contests\BidcoinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BidcoinEconomyController extends Controller
{
    public function index(Request $request, BidcoinService $bidcoins): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::ContestsView->value), 403);

        $search = trim($request->string('q')->toString());
        $typeFilter = $request->string('type', 'all')->toString();
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $transactions = BidcoinTransaction::query()
            ->with(['user:id,name,username,email', 'actor:id,name,username'])
            ->when($typeFilter !== '' && $typeFilter !== 'all', fn ($q) => $q->where('type', $typeFilter))
            ->when($search !== '', function ($q) use ($like): void {
                $q->where('description', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('username', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $members = User::marketplaceMembers()
            ->orderByDesc('bidcoin_balance')
            ->limit(100)
            ->get(['id', 'name', 'username', 'email', 'bidcoin_balance']);

        return Inertia::render('admin/bidcoins/index', [
            'canManageBidcoins' => $actor->can(Permission::BidcoinsManage->value),
            'economy' => $bidcoins->economySummary(),
            'rules' => PlatformSetting::contestRules(),
            'packs' => PlatformSetting::bidcoinPacks(),
            'members' => $members->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'bidcoin_balance' => $u->bidcoin_balance,
            ])->values(),
            'filters' => [
                'q' => $search,
                'type' => $typeFilter,
            ],
            'transactions' => collect($transactions->items())->map(fn (BidcoinTransaction $tx) => [
                'id' => $tx->id,
                'delta' => $tx->delta,
                'balance_after' => $tx->balance_after,
                'type' => $tx->type,
                'amount_cents' => $tx->amount_cents,
                'description' => $tx->description,
                'created_at' => $tx->created_at?->toIso8601String(),
                'user' => [
                    'id' => $tx->user->id,
                    'name' => $tx->user->name,
                    'username' => $tx->user->username,
                    'email' => $tx->user->email,
                ],
                'actor' => $tx->actor ? [
                    'id' => $tx->actor->id,
                    'name' => $tx->actor->name,
                    'username' => $tx->actor->username,
                ] : null,
            ])->values(),
            'pagination' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'total' => $transactions->total(),
                'prev_url' => $transactions->previousPageUrl(),
                'next_url' => $transactions->nextPageUrl(),
            ],
        ]);
    }

    public function adjust(Request $request, BidcoinService $bidcoins): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::BidcoinsManage->value), 403);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'direction' => ['required', Rule::in(['grant', 'deduct'])],
            'amount' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        /** @var User $target */
        $target = User::query()->findOrFail((int) $data['user_id']);
        if ($target->isStaff()) {
            return back()->with('error', __('Staff accounts cannot hold marketplace Bidcoin balances.'));
        }

        $tx = $bidcoins->adminAdjust(
            actor: $actor,
            target: $target,
            direction: (string) $data['direction'],
            amount: (int) $data['amount'],
            reason: (string) $data['reason'],
        );

        return back()->with('success', __('Adjusted @:user balance by :delta Bidcoins (new balance: :bal).', [
            'user' => $target->username ?? $target->email,
            'delta' => $tx->delta > 0 ? "+{$tx->delta}" : (string) $tx->delta,
            'bal' => $tx->balance_after,
        ]));
    }

    public function updateRules(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::BidcoinsManage->value), 403);

        $data = $request->validate([
            'contests_enabled' => ['required', 'boolean'],
            'default_min_bidcoins' => ['required', 'integer', 'min:1', 'max:500'],
            'min_prize_dollars' => ['required', 'integer', 'min:5', 'max:50000'],
            'max_prize_dollars' => ['required', 'integer', 'min:50', 'max:500000'],
            'default_duration_days' => ['required', 'integer', 'min:1', 'max:30'],
            'max_duration_days' => ['required', 'integer', 'min:3', 'max:60'],
            'contest_commission_percent' => ['required', 'numeric', 'min:0', 'max:40'],
            'refund_bidcoins_on_cancel' => ['required', 'boolean'],
            'refund_percent_on_withdraw' => ['required', 'integer', 'min:0', 'max:100'],
            'welcome_bidcoins_grant' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        $payload = [
            'contests_enabled' => (bool) $data['contests_enabled'],
            'default_min_bidcoins' => (int) $data['default_min_bidcoins'],
            'min_prize_cents' => (int) $data['min_prize_dollars'] * 100,
            'max_prize_cents' => max((int) $data['min_prize_dollars'], (int) $data['max_prize_dollars']) * 100,
            'default_duration_days' => (int) $data['default_duration_days'],
            'max_duration_days' => max((int) $data['default_duration_days'], (int) $data['max_duration_days']),
            'contest_commission_percent' => round((float) $data['contest_commission_percent'], 2),
            'refund_bidcoins_on_cancel' => (bool) $data['refund_bidcoins_on_cancel'],
            'refund_percent_on_withdraw' => (int) $data['refund_percent_on_withdraw'],
            'welcome_bidcoins_grant' => (int) $data['welcome_bidcoins_grant'],
        ];

        PlatformSetting::setValue('contest_rules', $payload);

        $audit->log(
            action: 'bidcoin.rules_updated',
            summary: 'Updated Contest & Bidcoin governance rules',
            actor: $actor,
            auditable: $actor,
            metadata: $payload,
        );

        return back()->with('success', __('Contest & Bidcoin governance rules saved.'));
    }

    public function updatePacks(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::BidcoinsManage->value), 403);

        $data = $request->validate([
            'packs' => ['required', 'array', 'min:1', 'max:6'],
            'packs.*.key' => ['required', 'string', 'alpha_dash', 'max:40'],
            'packs.*.label' => ['required', 'string', 'min:3', 'max:80'],
            'packs.*.bidcoins' => ['required', 'integer', 'min:1', 'max:50000'],
            'packs.*.bonus_bidcoins' => ['required', 'integer', 'min:0', 'max:25000'],
            'packs.*.price_dollars' => ['required', 'numeric', 'min:1', 'max:10000'],
            'packs.*.badge' => ['nullable', 'string', 'max:40'],
        ]);

        $normalized = [];
        foreach ($data['packs'] as $pack) {
            $normalized[] = [
                'key' => strtolower(trim((string) $pack['key'])),
                'label' => trim((string) $pack['label']),
                'bidcoins' => (int) $pack['bidcoins'],
                'bonus_bidcoins' => (int) $pack['bonus_bidcoins'],
                'price_cents' => (int) round(((float) $pack['price_dollars']) * 100),
                'badge' => ! empty($pack['badge']) ? trim((string) $pack['badge']) : null,
            ];
        }

        PlatformSetting::setValue('bidcoin_packs', $normalized);

        $audit->log(
            action: 'bidcoin.packs_updated',
            summary: 'Updated Bidcoin pack pricing catalog ('.count($normalized).' packs)',
            actor: $actor,
            auditable: $actor,
            metadata: ['packs_count' => count($normalized)],
        );

        return back()->with('success', __('Bidcoin pack pricing updated across the marketplace.'));
    }
}
