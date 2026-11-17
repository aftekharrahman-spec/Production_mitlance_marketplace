<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Models\BillingProfile;
use App\Models\ContractMilestone;
use App\Models\ContractTimesheet;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;

class IssueInvoiceForPaymentAction
{
    /**
     * Idempotently issue an invoice for a succeeded marketplace payment.
     *
     * @param  array<int, array{description: string, qty: int, unit_cents: int, total_cents: int}>|null  $customLines
     */
    public function execute(
        Payment $payment,
        ?int $counterpartyId = null,
        ?int $subtotalCents = null,
        int $feeCents = 0,
        ?array $customLines = null,
    ): Invoice {
        $existing = Invoice::query()->where('payment_id', $payment->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        /** @var User $buyer */
        $buyer = User::query()->with('billingProfile')->findOrFail($payment->buyer_id);

        /** @var BillingProfile|null $billing */
        $billing = $buyer->billingProfile;

        [$resolvedCounterparty, $resolvedSubtotal, $resolvedFee, $lines] = $this->resolveLines(
            payment: $payment,
            counterpartyId: $counterpartyId,
            subtotalCents: $subtotalCents,
            feeCents: $feeCents,
            customLines: $customLines,
        );

        /** @var Invoice */
        return Invoice::query()->create([
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'user_id' => $buyer->id,
            'counterparty_id' => $resolvedCounterparty,
            'payment_id' => $payment->id,
            'order_id' => $payment->order_id,
            'contract_id' => $payment->contract_id,
            'purpose' => $payment->purpose,
            'subtotal_cents' => $resolvedSubtotal,
            'fee_cents' => $resolvedFee,
            'tax_cents' => 0,
            'total_cents' => $payment->amount_cents,
            'currency' => $payment->currency,
            'billing_details' => [
                'name' => $buyer->name,
                'email' => $buyer->email,
                'company_name' => $billing?->company_name,
                'vat_id' => $billing?->vat_id,
                'country_code' => $billing !== null && $billing->country_code !== null ? $billing->country_code : $buyer->country_code,
                'address' => trim(implode(', ', array_filter([
                    $billing?->address_line1,
                    $billing?->city,
                    $billing?->postal_code,
                ]))),
            ],
            'line_items' => $lines,
            'status' => InvoiceStatus::Issued,
            'issued_at' => $payment->paid_at ?? CarbonImmutable::now(),
        ]);
    }

    public function markRefundedForPayment(Payment $payment): void
    {
        Invoice::query()
            ->where('payment_id', $payment->id)
            ->where('status', InvoiceStatus::Issued->value)
            ->update([
                'status' => InvoiceStatus::Refunded->value,
                'refunded_at' => CarbonImmutable::now(),
            ]);
    }

    /**
     * @param  array<int, array{description: string, qty: int, unit_cents: int, total_cents: int}>|null  $customLines
     * @return array{int|null, int, int, array<int, array{description: string, qty: int, unit_cents: int, total_cents: int}>}
     */
    private function resolveLines(
        Payment $payment,
        ?int $counterpartyId,
        ?int $subtotalCents,
        int $feeCents,
        ?array $customLines,
    ): array {
        if ($customLines !== null) {
            return [
                $counterpartyId,
                $subtotalCents ?? $payment->amount_cents,
                $feeCents,
                $customLines,
            ];
        }

        if ($payment->order_id !== null) {
            /** @var Order $order */
            $order = Order::query()->findOrFail($payment->order_id);

            return [
                $order->seller_id,
                $order->subtotal_cents,
                $order->buyer_fee_cents,
                [
                    [
                        'description' => "Order {$order->order_number}: {$order->gig_title} ({$order->package_name})",
                        'qty' => 1,
                        'unit_cents' => $order->subtotal_cents,
                        'total_cents' => $order->subtotal_cents,
                    ],
                ],
            ];
        }

        if ($payment->contract_milestone_id !== null) {
            /** @var ContractMilestone $ms */
            $ms = ContractMilestone::query()->with('contract')->findOrFail($payment->contract_milestone_id);

            return [
                $ms->contract->seller_id,
                $ms->amount_cents,
                $ms->buyer_fee_cents,
                [
                    [
                        'description' => "Contract {$ms->contract->contract_number} — Milestone: {$ms->title}",
                        'qty' => 1,
                        'unit_cents' => $ms->amount_cents,
                        'total_cents' => $ms->amount_cents,
                    ],
                ],
            ];
        }

        if ($payment->contract_timesheet_id !== null) {
            /** @var ContractTimesheet $ts */
            $ts = ContractTimesheet::query()->with('contract')->findOrFail($payment->contract_timesheet_id);

            return [
                $ts->seller_id,
                $ts->subtotal_cents,
                $ts->buyer_fee_cents,
                [
                    [
                        'description' => "Hourly Timesheet {$ts->contract->contract_number} ({$ts->week_start->format('M d')} - {$ts->week_end->format('M d')})",
                        'qty' => 1,
                        'unit_cents' => $ts->subtotal_cents,
                        'total_cents' => $ts->subtotal_cents,
                    ],
                ],
            ];
        }

        return [
            $counterpartyId,
            $subtotalCents ?? $payment->amount_cents,
            $feeCents,
            [
                [
                    'description' => 'Connects Credit Pack Purchase',
                    'qty' => 1,
                    'unit_cents' => $payment->amount_cents,
                    'total_cents' => $payment->amount_cents,
                ],
            ],
        ];
    }
}
