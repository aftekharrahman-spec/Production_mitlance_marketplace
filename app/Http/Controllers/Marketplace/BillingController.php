<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\PurePdfInvoiceRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $profile = $user->billingProfile;

        $totalPaidCents = (int) $user->invoices()
            ->where('status', InvoiceStatus::Issued->value)
            ->sum('total_cents');

        $totalRefundedCents = (int) $user->invoices()
            ->where('status', InvoiceStatus::Refunded->value)
            ->sum('total_cents');

        $invoices = $user->invoices()
            ->with(['counterparty:id,name,username'])
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('billing/index', [
            'summary' => [
                'total_paid_cents' => $totalPaidCents,
                'total_refunded_cents' => $totalRefundedCents,
                'invoices_count' => $invoices->total(),
            ],
            'billingProfile' => [
                'company_name' => $profile !== null ? ($profile->company_name ?? '') : '',
                'vat_id' => $profile !== null ? ($profile->vat_id ?? '') : '',
                'country_code' => $profile !== null && $profile->country_code !== null ? $profile->country_code : ($user->country_code ?? ''),
                'address_line1' => $profile !== null ? ($profile->address_line1 ?? '') : '',
                'city' => $profile !== null ? ($profile->city ?? '') : '',
                'postal_code' => $profile !== null ? ($profile->postal_code ?? '') : '',
            ],
            'invoices' => collect($invoices->items())->map(fn (Invoice $inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'purpose' => $inv->purpose,
                'status' => $inv->status->value,
                'status_label' => $inv->status->label(),
                'counterparty_name' => $inv->counterparty !== null ? $inv->counterparty->name : 'Mitlance Platform',
                'subtotal_cents' => $inv->subtotal_cents,
                'fee_cents' => $inv->fee_cents,
                'total_cents' => $inv->total_cents,
                'currency' => $inv->currency,
                'issued_at' => $inv->issued_at->toIso8601String(),
                'view_url' => route('invoices.show', $inv->id),
                'download_url' => route('invoices.download', $inv->id),
            ])->values(),
            'pagination' => [
                'current_page' => $invoices->currentPage(),
                'last_page' => $invoices->lastPage(),
                'total' => $invoices->total(),
                'prev_url' => $invoices->previousPageUrl(),
                'next_url' => $invoices->nextPageUrl(),
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['nullable', 'string', 'max:120'],
            'vat_id' => ['nullable', 'string', 'max:50'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'address_line1' => ['nullable', 'string', 'max:180'],
            'city' => ['nullable', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'max:24'],
        ]);

        /** @var User $user */
        $user = $request->user();

        BillingProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'company_name' => ! empty($data['company_name']) ? trim((string) $data['company_name']) : null,
                'vat_id' => ! empty($data['vat_id']) ? strtoupper(trim((string) $data['vat_id'])) : null,
                'country_code' => ! empty($data['country_code']) ? strtoupper(trim((string) $data['country_code'])) : null,
                'address_line1' => ! empty($data['address_line1']) ? trim((string) $data['address_line1']) : null,
                'city' => ! empty($data['city']) ? trim((string) $data['city']) : null,
                'postal_code' => ! empty($data['postal_code']) ? trim((string) $data['postal_code']) : null,
            ],
        );

        return back()->with('success', __('Billing details & VAT ID updated for future invoices.'));
    }

    public function showInvoice(Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);

        $invoice->load(['user:id,name,email', 'counterparty:id,name,username', 'payment:id,gateway,provider_payment_id']);

        return Inertia::render('billing/invoice', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'purpose' => $invoice->purpose,
                'status' => $invoice->status->value,
                'status_label' => $invoice->status->label(),
                'subtotal_cents' => $invoice->subtotal_cents,
                'fee_cents' => $invoice->fee_cents,
                'tax_cents' => $invoice->tax_cents,
                'total_cents' => $invoice->total_cents,
                'currency' => $invoice->currency,
                'billing_details' => $invoice->billing_details,
                'line_items' => $invoice->line_items,
                'counterparty_name' => $invoice->counterparty !== null ? $invoice->counterparty->name : 'Mitlance Platform',
                'payment_reference' => $invoice->payment?->provider_payment_id,
                'payment_gateway' => $invoice->payment?->gateway,
                'issued_at' => $invoice->issued_at->toIso8601String(),
                'refunded_at' => $invoice->refunded_at?->toIso8601String(),
                'download_url' => route('invoices.download', $invoice->id),
            ],
        ]);
    }

    public function downloadInvoicePdf(Invoice $invoice, PurePdfInvoiceRenderer $renderer): HttpResponse
    {
        Gate::authorize('view', $invoice);

        $binary = $renderer->render($invoice);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->invoice_number.'.pdf"',
            'Content-Length' => (string) strlen($binary),
        ]);
    }
}
