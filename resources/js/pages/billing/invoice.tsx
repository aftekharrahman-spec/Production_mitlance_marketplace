import { WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Printer } from 'lucide-react';

interface InvoiceDetail {
    id: number;
    invoice_number: string;
    purpose: string;
    status: string;
    status_label: string;
    subtotal_cents: number;
    fee_cents: number;
    tax_cents: number;
    total_cents: number;
    currency: string;
    billing_details: {
        name?: string;
        email?: string;
        company_name?: string | null;
        vat_id?: string | null;
        country_code?: string | null;
        address?: string | null;
    };
    line_items: { description: string; qty: number; unit_cents: number; total_cents: number }[];
    counterparty_name: string;
    payment_reference: string | null;
    payment_gateway: string | null;
    issued_at: string;
    refunded_at: string | null;
    download_url: string;
}

export default function InvoiceShow({ invoice }: { invoice: InvoiceDetail }) {
    const { isBaseUsd, formatUsd, formatDisplayMoney } = useCurrency();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Billing & Invoices', href: '/billing' },
        { title: invoice.invoice_number, href: `/invoices/${invoice.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title={`Invoice ${invoice.invoice_number}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('billing.index')}>
                            <ArrowLeft className="size-4" />
                            Back to Billing
                        </Link>
                    </Button>

                    <div className="flex items-center gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => window.print()}>
                            <Printer className="size-4" />
                            Print View
                        </Button>
                        <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                            <a href={invoice.download_url}>
                                <Download className="size-4" />
                                Download PDF
                            </a>
                        </Button>
                    </div>
                </div>

                <Card className="border-border/80 overflow-hidden">
                    <div className="bg-brand-600 flex flex-col justify-between gap-4 p-8 text-white sm:flex-row sm:items-center">
                        <div>
                            <p className="font-display text-2xl font-extrabold tracking-tight">HIRELY MARKETPLACE</p>
                            <p className="text-brand-100 mt-1 text-xs tracking-wide uppercase">Tax Invoice &amp; Escrow Payment Receipt</p>
                        </div>
                        <div className="text-left sm:text-right">
                            <p className="font-mono text-xl font-bold">{invoice.invoice_number}</p>
                            <WorkflowStatusBadge status={invoice.status} label={invoice.status_label} className="mt-2 bg-white text-slate-900" />
                        </div>
                    </div>

                    <CardContent className="space-y-8 p-8 text-sm">
                        <div className="grid gap-6 sm:grid-cols-2">
                            <div className="space-y-1">
                                <p className="text-muted-foreground text-xs font-semibold uppercase">Billed To</p>
                                <p className="font-semibold">{invoice.billing_details.name}</p>
                                {invoice.billing_details.company_name && <p>{invoice.billing_details.company_name}</p>}
                                {invoice.billing_details.vat_id && (
                                    <p className="font-mono text-xs">VAT / Tax ID: {invoice.billing_details.vat_id}</p>
                                )}
                                {invoice.billing_details.address && <p className="text-muted-foreground">{invoice.billing_details.address}</p>}
                                {invoice.billing_details.email && <p className="text-muted-foreground">{invoice.billing_details.email}</p>}
                            </div>

                            <div className="space-y-1 text-left sm:text-right">
                                <p className="text-muted-foreground text-xs font-semibold uppercase">Receipt Metadata</p>
                                <p>Issued: {new Date(invoice.issued_at).toLocaleString()}</p>
                                <p>Counterparty: {invoice.counterparty_name}</p>
                                <p className="capitalize">Category: {invoice.purpose}</p>
                                {invoice.payment_reference && (
                                    <p className="text-muted-foreground font-mono text-xs">
                                        {invoice.payment_gateway?.toUpperCase()} · {invoice.payment_reference}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted/40 border-b text-xs uppercase">
                                    <tr>
                                        <th className="px-4 py-3 font-semibold">Description</th>
                                        <th className="px-4 py-3 text-right font-semibold">Qty</th>
                                        <th className="px-4 py-3 text-right font-semibold">Amount (USD)</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {invoice.line_items.map((item, idx) => (
                                        <tr key={idx}>
                                            <td className="px-4 py-3.5">{item.description}</td>
                                            <td className="px-4 py-3.5 text-right">{item.qty}</td>
                                            <td className="px-4 py-3.5 text-right font-medium">{formatUsd(item.total_cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-col items-end space-y-2 border-t pt-4">
                            <div className="flex w-full max-w-xs justify-between text-xs">
                                <span className="text-muted-foreground">Subtotal</span>
                                <span>{formatUsd(invoice.subtotal_cents)}</span>
                            </div>
                            <div className="flex w-full max-w-xs justify-between text-xs">
                                <span className="text-muted-foreground">Buyer Service Fee</span>
                                <span>{formatUsd(invoice.fee_cents)}</span>
                            </div>
                            <div className="flex w-full max-w-xs justify-between text-xs">
                                <span className="text-muted-foreground">Tax</span>
                                <span>{formatUsd(invoice.tax_cents)}</span>
                            </div>
                            <div className="flex w-full max-w-xs justify-between border-t pt-2 text-base font-extrabold">
                                <span>Total Settled ({invoice.currency})</span>
                                <span className="text-emerald-600 dark:text-emerald-400">{formatUsd(invoice.total_cents)}</span>
                            </div>
                            {!isBaseUsd && (
                                <p className="text-muted-foreground text-xs">
                                    Display equivalent at current FX rate: {formatDisplayMoney(invoice.total_cents)}
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
