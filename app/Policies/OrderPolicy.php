<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\OrderCancellationRequest;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        if ($order->buyer_id === $user->id || $order->seller_id === $user->id) {
            return true;
        }

        return $user->can(Permission::FinanceView->value)
            || $user->can(Permission::TicketsManage->value)
            || $user->can(Permission::DisputesMediate->value)
            || $user->can(Permission::DisputesResolve->value);
    }

    public function pay(User $user, Order $order): bool
    {
        return $order->buyer_id === $user->id && $order->status === OrderStatus::PendingPayment;
    }

    public function cancelUnpaid(User $user, Order $order): bool
    {
        return $order->buyer_id === $user->id && $order->status === OrderStatus::PendingPayment;
    }

    public function submitRequirements(User $user, Order $order): bool
    {
        return $order->buyer_id === $user->id && $order->status === OrderStatus::RequirementsPending;
    }

    public function deliver(User $user, Order $order): bool
    {
        return $order->seller_id === $user->id
            && in_array($order->status, [OrderStatus::InProgress, OrderStatus::RevisionRequested], true);
    }

    public function acceptDelivery(User $user, Order $order): bool
    {
        return $order->buyer_id === $user->id && $order->status === OrderStatus::Delivered;
    }

    public function requestRevision(User $user, Order $order): bool
    {
        return $order->buyer_id === $user->id && $order->status === OrderStatus::Delivered;
    }

    public function requestExtension(User $user, Order $order): bool
    {
        return $order->seller_id === $user->id
            && in_array($order->status, [OrderStatus::InProgress, OrderStatus::RevisionRequested], true);
    }

    public function respondExtension(User $user, Order $order): bool
    {
        return $order->buyer_id === $user->id;
    }

    public function requestCancellation(User $user, Order $order): bool
    {
        return ($order->buyer_id === $user->id || $order->seller_id === $user->id)
            && $order->status->isActive();
    }

    public function respondCancellation(User $user, Order $order, OrderCancellationRequest $cancellation): bool
    {
        $isParticipant = $order->buyer_id === $user->id || $order->seller_id === $user->id;

        return $isParticipant && $cancellation->requested_by !== $user->id;
    }
}
