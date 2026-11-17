<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Orders\CancelOrderAction;
use App\Enums\GigMediaType;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\OrderRequirementAnswer;
use App\Models\User;
use App\Presenters\OrderPresenter;
use App\Services\EscrowLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function buyerIndex(Request $request): Response
    {
        return $this->renderOrdersList($request, roleContext: 'buyer');
    }

    public function sellerIndex(Request $request, EscrowLedgerService $ledger): Response
    {
        /** @var User $user */
        $user = $request->user();

        return $this->renderOrdersList(
            request: $request,
            roleContext: 'seller',
            sellerBalances: $ledger->sellerBalances($user->id),
        );
    }

    /**
     * @param  array{pending_clearance_cents: int, available_cents: int, lifetime_net_cents: int}|null  $sellerBalances
     */
    private function renderOrdersList(Request $request, string $roleContext, ?array $sellerBalances = null): Response
    {
        /** @var User $user */
        $user = $request->user();
        $statusFilter = $request->string('status')->toString();
        $search = trim($request->string('q')->toString());
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
        $column = $roleContext === 'seller' ? 'seller_id' : 'buyer_id';
        $counterparty = $roleContext === 'seller' ? 'buyer:id,name,username,avatar_path' : 'seller:id,name,username,avatar_path';

        $orders = Order::query()
            ->where($column, $user->id)
            ->when($statusFilter !== '' && $statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', fn ($q) => $q->where(fn ($sq) => $sq->where('order_number', 'like', $like)->orWhere('gig_title', 'like', $like)))
            ->with([
                $counterparty,
                'gig.media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            ])
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('orders/index', [
            'roleContext' => $roleContext,
            'orders' => collect($orders->items())->map(fn (Order $o) => OrderPresenter::summary($o, $user))->values(),
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
                'prev_url' => $orders->previousPageUrl(),
                'next_url' => $orders->nextPageUrl(),
            ],
            'filters' => [
                'status' => $statusFilter !== '' ? $statusFilter : 'all',
                'q' => $search,
            ],
            'sellerBalances' => $sellerBalances,
        ]);
    }

    public function show(Request $request, Order $order): Response
    {
        Gate::authorize('view', $order);

        /** @var User $viewer */
        $viewer = $request->user();

        $order->load([
            'buyer:id,name,username,avatar_path,country_code',
            'seller:id,name,username,avatar_path,country_code',
            'gig.media' => fn ($q) => $q->where('type', GigMediaType::Image->value)->orderBy('sort_order'),
            'latestPayment.invoice:id,payment_id,invoice_number',
            'requirementAnswers',
            'deliveries',
            'revisions',
            'extensionRequests',
            'cancellationRequests',
            'events.actor:id,name',
            'reviews.reviewer:id,name,username,avatar_path',
            'dispute',
        ]);

        return Inertia::render('orders/show', [
            'order' => OrderPresenter::workspace($order, $viewer),
        ]);
    }

    public function cancelUnpaid(Request $request, Order $order, CancelOrderAction $cancelOrder): RedirectResponse
    {
        Gate::authorize('cancelUnpaid', $order);

        /** @var User $user */
        $user = $request->user();
        $cancelOrder->execute($order, $user->id, 'Cancelled by buyer before payment');

        return redirect()->route('orders.show', $order)->with('success', __('Unpaid order cancelled.'));
    }

    public function downloadRequirementFile(Order $order, OrderRequirementAnswer $answer): StreamedResponse
    {
        Gate::authorize('view', $order);

        abort_unless($answer->order_id === $order->id && $answer->file_path, 404);

        $disk = $answer->file_disk ?? 'local';
        abort_unless(Storage::disk($disk)->exists($answer->file_path), 404);

        return Storage::disk($disk)->download($answer->file_path, $answer->file_original_name ?? 'requirement-attachment');
    }

    public function downloadDeliveryFile(Order $order, OrderDelivery $delivery, int $index): StreamedResponse
    {
        Gate::authorize('view', $order);

        abort_unless($delivery->order_id === $order->id, 404);

        $files = $delivery->files ?? [];
        $file = $files[$index] ?? null;

        abort_if(! is_array($file) || empty($file['path']), 404);

        $disk = $file['disk'];
        $path = $file['path'];
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->download($path, $file['original_name']);
    }
}
