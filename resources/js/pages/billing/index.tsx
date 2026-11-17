import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type PaginationMeta } from '@/types/job';
import { Head, Link, useForm } from '@inertiajs/react';
import { Building2, Download, Eye, FileText, Receipt, RotateCcw, Wallet } from 'lucide-react';

interface BillingSummary {
    total_paid_cents: number;
    total_refunded_cents: number;
    invoices_count: number;
}

type BillingProfileData = {
    company_name: string;
    vat_id: string;
    country_code: string;
    address_line1: string;
    city: string;
    postal_code: string;
};

interface InvoiceRow {
    id: number;
    invoice_number: string;
    purpose: string;
    status: string;
    status_label: string;
    counterparty_name: string;
    subtotal_cents: number;
    fee_cents: number;
    total_cents: number;
    currency: string;
    issued_at: string;
    view_url: string;
    download_url: string;
}

const INVOICE_TONES: Record<string, string> = {
    issued: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    refunded: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    void: 'bg-muted text-muted-foreground border-border',
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Billing & Invoices', href: '/billing' }];

export default function BillingIndex({
    summary,
    billingProfile,
    invoices,
    pagination,
}: {
    summary: BillingSummary;
    billingProfile: BillingProfileData;
    invoices: InvoiceRow[];
    pagination: PaginationMeta;
}) {
    const { isBaseUsd, formatUsd, formatDisplayMoney } = useCurrency();

    const form = useForm<BillingProfileData>({
        company_name: billingProfile.company_name,
        vat_id: billingProfile.vat_id,
        country_code: billingProfile.country_code,
        address_line1: billingProfile.address_line1,
        city: billingProfile.city,
        postal_code: billingProfile.postal_code,
    });

    const saveProfile = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(route('billing.profile.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Billing, VAT Profile & PDF Invoices" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Billing &amp; Tax Invoices</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Download tax-compliant PDF receipts across gig orders, milestones, hourly timesheets, and Connects purchases.
                    </p>
                </div>

                {/* KPI Strip */}
                <div className="grid gap-4 sm:grid-cols-3">
                    <Card>
                        <CardContent className="p-5">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-xs font-medium">Total Paid</span>
                                <Wallet className="text-muted-foreground size-4" />
                            </div>
                            <p className="font-display mt-2 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {formatUsd(summary.total_paid_cents)}
                            </p>
                            {!isBaseUsd && <p className="text-muted-foreground text-xs">≈ {formatDisplayMoney(summary.total_paid_cents)}</p>}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-5">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-xs font-medium">Refunded</span>
                                <RotateCcw className="text-muted-foreground size-4" />
                            </div>
                            <p className="font-display mt-2 text-2xl font-extrabold">{formatUsd(summary.total_refunded_cents)}</p>
                            {!isBaseUsd && <p className="text-muted-foreground text-xs">≈ {formatDisplayMoney(summary.total_refunded_cents)}</p>}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-5">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground text-xs font-medium">Issued Invoices</span>
                                <FileText className="text-muted-foreground size-4" />
                            </div>
                            <p className="font-display mt-2 text-2xl font-extrabold">{summary.invoices_count}</p>
                            <p className="text-muted-foreground text-xs">Downloadable in PDF anytime</p>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Billing & VAT Profile */}
                    <Card className="lg:col-span-4">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Building2 className="text-brand-500 size-4" />
                                Billing Details &amp; VAT ID
                            </CardTitle>
                            <CardDescription>Printed automatically on all newly issued tax invoices.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={saveProfile} className="space-y-3.5 text-sm">
                                <div className="space-y-1">
                                    <Label htmlFor="company_name">Company / Legal Name</Label>
                                    <Input
                                        id="company_name"
                                        value={form.data.company_name}
                                        onChange={(e) => form.setData('company_name', e.target.value)}
                                        placeholder="Acme Holdings Ltd."
                                    />
                                </div>

                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="vat_id">VAT / Tax ID</Label>
                                        <Input
                                            id="vat_id"
                                            value={form.data.vat_id}
                                            onChange={(e) => form.setData('vat_id', e.target.value)}
                                            placeholder="GB123456789"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="country_code">Country (ISO2)</Label>
                                        <Input
                                            id="country_code"
                                            maxLength={2}
                                            value={form.data.country_code}
                                            onChange={(e) => form.setData('country_code', e.target.value.toUpperCase())}
                                            placeholder="US"
                                        />
                                        {form.errors.country_code && <p className="text-xs text-rose-500">{form.errors.country_code}</p>}
                                    </div>
                                </div>

                                <div className="space-y-1">
                                    <Label htmlFor="address_line1">Street Address</Label>
                                    <Input
                                        id="address_line1"
                                        value={form.data.address_line1}
                                        onChange={(e) => form.setData('address_line1', e.target.value)}
                                        placeholder="100 Market Street"
                                    />
                                </div>

                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="city">City</Label>
                                        <Input
                                            id="city"
                                            value={form.data.city}
                                            onChange={(e) => form.setData('city', e.target.value)}
                                            placeholder="London"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="postal_code">Postal Code</Label>
                                        <Input
                                            id="postal_code"
                                            value={form.data.postal_code}
                                            onChange={(e) => form.setData('postal_code', e.target.value)}
                                            placeholder="EC2A 4NE"
                                        />
                                    </div>
                                </div>

                                <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                    {form.processing ? 'Saving...' : 'Save Billing Profile'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    {/* Invoices List */}
                    <Card className="lg:col-span-8">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Receipt className="text-brand-500 size-5" />
                                Invoices &amp; Payment Receipts
                            </CardTitle>
                            <CardDescription>Immutable receipts generated upon every successful escrow payment.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {invoices.length > 0 ? (
                                <div className="divide-y rounded-lg border">
                                    {invoices.map((inv) => (
                                        <div key={inv.id} className="flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center">
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono text-xs font-bold">{inv.invoice_number}</span>
                                                    <WorkflowStatusBadge
                                                        status={inv.status}
                                                        label={inv.status_label}
                                                        className={INVOICE_TONES[inv.status]}
                                                    />
                                                    <Badge variant="outline" className="capitalize">
                                                        {inv.purpose}
                                                    </Badge>
                                                </div>
                                                <p className="text-muted-foreground text-xs">
                                                    Counterparty: <span className="text-foreground font-medium">{inv.counterparty_name}</span> ·
                                                    Issued {new Date(inv.issued_at).toLocaleDateString()}
                                                </p>
                                            </div>

                                            <div className="flex items-center gap-3">
                                                <div className="text-right">
                                                    <p className="font-display font-bold">{formatUsd(inv.total_cents)}</p>
                                                    {!isBaseUsd && (
                                                        <p className="text-muted-foreground text-[11px]">≈ {formatDisplayMoney(inv.total_cents)}</p>
                                                    )}
                                                </div>
                                                <Button size="sm" variant="outline" asChild>
                                                    <Link href={inv.view_url}>
                                                        <Eye className="size-3.5" />
                                                        View
                                                    </Link>
                                                </Button>
                                                <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                                    <a href={inv.download_url}>
                                                        <Download className="size-3.5" />
                                                        PDF
                                                    </a>
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="border-dashed py-10 text-center text-sm">
                                    <Receipt className="text-muted-foreground/50 mx-auto mb-2 size-8" />
                                    <p className="font-medium">No invoices issued yet</p>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        Order a gig, fund a contract milestone, or purchase Connects to receive your first PDF tax invoice.
                                    </p>
                                </div>
                            )}

                            <PaginationBar pagination={pagination} />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
