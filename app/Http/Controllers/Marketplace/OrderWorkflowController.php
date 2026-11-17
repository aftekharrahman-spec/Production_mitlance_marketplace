<?php

namespace App\Http\Controllers\Marketplace;

use App\Actions\Orders\CancelOrderAction;
use App\Actions\Orders\CompleteOrderAction;
use App\Actions\Orders\DeliverOrderAction;
use App\Actions\Orders\RequestOrderRevisionAction;
use App\Actions\Orders\SubmitOrderRequirementsAction;
use App\Enums\OrderRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderCancellationRequest;
use App\Models\OrderExtensionRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderWorkflowController extends Controller
{
    public function submitRequirements(
        Request $request,
        Order $order,
        SubmitOrderRequirementsAction $action,
    ): RedirectResponse {
        Gate::authorize('submitRequirements', $order);

        $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*.text' => ['nullable', 'string', 'max:4000'],
            'answers.*.options' => ['nullable', 'array'],
            'answers.*.options.*' => ['string', 'max:200'],
            'answers.*.file' => ['nullable', 'file', 'max:20480'],
        ]);

        /** @var array<int|string, array<string, mixed>> $inputs */
        $inputs = $request->input('answers', []);
        /** @var array<int|string, array<string, mixed>> $files */
        $files = $request->file('answers', []);

        $answersByReqId = [];
        foreach (array_unique([...array_keys($inputs), ...array_keys($files)]) as $reqId) {
            $id = (int) $reqId;
            $rawFile = $files[$reqId]['file'] ?? null;

            $answersByReqId[$id] = [
                'text' => isset($inputs[$reqId]['text']) ? (string) $inputs[$reqId]['text'] : null,
                'options' => isset($inputs[$reqId]['options']) && is_array($inputs[$reqId]['options'])
                    ? $inputs[$reqId]['options']
                    : null,
                'file' => $rawFile instanceof UploadedFile ? $rawFile : null,
            ];
        }

        /** @var User $buyer */
        $buyer = $request->user();
        $action->execute($order, $buyer, $answersByReqId);

        return redirect()->route('orders.show', $order)->with('success', __('Requirements submitted! Work countdown has started.'));
    }

    public function deliver(
        Request $request,
        Order $order,
        DeliverOrderAction $action,
    ): RedirectResponse {
        Gate::authorize('deliver', $order);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:20', 'max:4000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:25600'],
        ]);

        /** @var array<int, mixed> $uploadedFiles */
        $uploadedFiles = is_array($request->file('files', [])) ? $request->file('files', []) : [];

        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter(
            $uploadedFiles,
            fn (mixed $f): bool => $f instanceof UploadedFile,
        ));

        /** @var User $seller */
        $seller = $request->user();
        $delivery = $action->execute($order, $seller, (string) $data['message'], $files);

        return redirect()
            ->route('orders.show', $order)
            ->with('success', __('Delivery v:version submitted to buyer.', ['version' => $delivery->version]));
    }

    public function accept(
        Request $request,
        Order $order,
        CompleteOrderAction $action,
    ): RedirectResponse {
        Gate::authorize('acceptDelivery', $order);

        /** @var User $buyer */
        $buyer = $request->user();
        $action->execute($order, actorId: $buyer->id, autoCompleted: false);

        return redirect()
            ->route('orders.show', $order)
            ->with('success', __('Order completed! Funds have been released to the seller ledger.'));
    }

    public function requestRevision(
        Request $request,
        Order $order,
        RequestOrderRevisionAction $action,
    ): RedirectResponse {
        Gate::authorize('requestRevision', $order);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:15', 'max:2000'],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();
        $action->execute($order, $buyer, (string) $data['reason']);

        return redirect()
            ->route('orders.show', $order)
            ->with('success', __('Revision request sent to seller.'));
    }

    public function requestExtension(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('requestExtension', $order);

        $data = $request->validate([
            'extra_days' => ['required', 'integer', 'min:1', 'max:30'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        /** @var User $seller */
        $seller = $request->user();

        $hasPending = $order->extensionRequests()->where('status', OrderRequestStatus::Pending->value)->exists();
        if ($hasPending) {
            return back()->with('error', __('There is already a pending deadline extension request.'));
        }

        DB::transaction(function () use ($order, $seller, $data) {
            $order->extensionRequests()->create([
                'seller_id' => $seller->id,
                'extra_days' => (int) $data['extra_days'],
                'reason' => trim((string) $data['reason']),
                'status' => OrderRequestStatus::Pending,
            ]);

            $order->recordEvent(
                actorId: $seller->id,
                type: 'extension_requested',
                summary: "Seller requested +{$data['extra_days']} extra delivery day(s).",
            );
        });

        return back()->with('success', __('Deadline extension request sent to buyer.'));
    }

    public function respondExtension(
        Request $request,
        Order $order,
        OrderExtensionRequest $extensionRequest,
    ): RedirectResponse {
        Gate::authorize('respondExtension', $order);
        abort_unless($extensionRequest->order_id === $order->id, 404);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
        ]);

        /** @var User $buyer */
        $buyer = $request->user();

        DB::transaction(function () use ($order, $extensionRequest, $data, $buyer) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            /** @var OrderExtensionRequest $lockedExt */
            $lockedExt = OrderExtensionRequest::query()->whereKey($extensionRequest->id)->lockForUpdate()->firstOrFail();

            if ($lockedExt->status !== OrderRequestStatus::Pending) {
                return;
            }

            $accepted = $data['decision'] === 'accept';

            $lockedExt->forceFill([
                'status' => $accepted ? OrderRequestStatus::Accepted : OrderRequestStatus::Declined,
                'responded_at' => CarbonImmutable::now(),
            ])->save();

            if ($accepted) {
                $newDue = ($lockedOrder->due_at ?? CarbonImmutable::now())->addDays($lockedExt->extra_days);
                $lockedOrder->forceFill([
                    'extra_days' => $lockedOrder->extra_days + $lockedExt->extra_days,
                    'due_at' => $newDue,
                ])->save();
            }

            $lockedOrder->recordEvent(
                actorId: $buyer->id,
                type: $accepted ? 'extension_accepted' : 'extension_declined',
                summary: $accepted
                    ? "Buyer approved +{$lockedExt->extra_days} extra day(s)."
                    : 'Buyer declined the deadline extension request.',
            );
        });

        return back()->with('success', $data['decision'] === 'accept' ? __('Deadline extended.') : __('Extension declined.'));
    }

    public function requestCancellation(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('requestCancellation', $order);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:15', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $hasPending = $order->cancellationRequests()->where('status', OrderRequestStatus::Pending->value)->exists();
        if ($hasPending) {
            return back()->with('error', __('A mutual cancellation request is already pending response.'));
        }

        DB::transaction(function () use ($order, $user, $data) {
            $order->cancellationRequests()->create([
                'requested_by' => $user->id,
                'reason' => trim((string) $data['reason']),
                'status' => OrderRequestStatus::Pending,
            ]);

            $order->recordEvent(
                actorId: $user->id,
                type: 'cancellation_requested',
                summary: "{$user->name} requested mutual order cancellation.",
            );
        });

        return back()->with('success', __('Mutual cancellation request sent.'));
    }

    public function respondCancellation(
        Request $request,
        Order $order,
        OrderCancellationRequest $cancellationRequest,
        CancelOrderAction $cancelOrder,
    ): RedirectResponse {
        Gate::authorize('respondCancellation', [$order, $cancellationRequest]);
        abort_unless($cancellationRequest->order_id === $order->id, 404);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
        ]);

        /** @var User $user */
        $user = $request->user();
        $accepted = $data['decision'] === 'accept';

        DB::transaction(function () use ($order, $cancellationRequest, $accepted, $user, $cancelOrder) {
            /** @var OrderCancellationRequest $lockedReq */
            $lockedReq = OrderCancellationRequest::query()->whereKey($cancellationRequest->id)->lockForUpdate()->firstOrFail();

            if ($lockedReq->status !== OrderRequestStatus::Pending) {
                return;
            }

            $lockedReq->forceFill([
                'status' => $accepted ? OrderRequestStatus::Accepted : OrderRequestStatus::Declined,
                'responded_by' => $user->id,
                'responded_at' => CarbonImmutable::now(),
            ])->save();

            if ($accepted) {
                $cancelOrder->execute($order, $user->id, $lockedReq->reason);
            } else {
                $order->recordEvent(
                    actorId: $user->id,
                    type: 'cancellation_declined',
                    summary: "{$user->name} declined the mutual cancellation request.",
                );
            }
        });

        return back()->with('success', $accepted ? __('Order cancelled and escrow refunded.') : __('Cancellation request declined.'));
    }
}
