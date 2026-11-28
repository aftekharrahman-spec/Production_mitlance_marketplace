import { Reveal } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { Head, router } from '@inertiajs/react';
import { CheckCircle2, CreditCard, Lock, ShieldCheck, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
    sandboxAllowed?: boolean;
    order: {
        id: number;
        order_number: string;
        gig_title: string;
        package_name: string;
        package_tier: string;
        cover_url: string | null;
        seller: { name: string; username: string | null };
        subtotal_cents: number;
        buyer_fee_cents: number;
        total_cents: number;
        currency: string;
        delivery_days: number;
        has_requirements: boolean;
        gateway: string;
    };
}

function money(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function OrderPay({ order, sandboxAllowed = true }: Props) {
    const [processing, setProcessing] = useState(false);

    const confirmSandboxPayment = () => {
        if (processing) return;
        setProcessing(true);
        router.post(route('orders.pay.sandbox', order.id), {}, { onFinish: () => setProcessing(false) });
    };

    const cancelUnpaid = () => {
        if (processing) return;
        setProcessing(true);
        router.post(route('orders.cancel-unpaid', order.id), {}, { onFinish: () => setProcessing(false) });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Orders', href: route('orders.index') },
                { title: order.order_number, href: route('orders.show', order.id) },
                { title: 'Pay & Fund Escrow', href: '#' },
            ]}
            panel="member"
        >
            <Head title={`Pay ${order.order_number}`} />

            <div className="mx-auto w-full max-w-3xl p-6">
                <Reveal>
                    <Card className="border-border/80 shadow-soft overflow-hidden">
                        <CardHeader className="bg-muted/20 border-b">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <Badge variant="secondary" className="mb-2">
                                        {order.order_number}
                                    </Badge>
                                    <CardTitle className="font-display text-xl">Confirm Escrow Payment</CardTitle>
                                    <CardDescription>
                                        Authorize {money(order.total_cents)} {order.currency} to lock this order in Mitlance Escrow.
                                    </CardDescription>
                                </div>
                                <Lock className="size-6 text-emerald-500" />
                            </div>
                        </CardHeader>

                        <CardContent className="space-y-6 p-6">
                            {/* Gig summary */}
                            <div className="flex items-center gap-4 rounded-xl border p-4">
                                {order.cover_url && <img src={order.cover_url} alt={order.gig_title} className="size-16 rounded-lg object-cover" />}
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-semibold">{order.gig_title}</p>
                                    <p className="text-muted-foreground text-xs">
                                        Seller: {order.seller.name} · Package: {order.package_name} · {order.delivery_days}-day delivery
                                    </p>
                                </div>
                                <div className="text-right">
                                    <p className="font-display text-lg font-extrabold">{money(order.total_cents)}</p>
                                    <p className="text-muted-foreground text-[11px]">
                                        Subtotal {money(order.subtotal_cents)} + Fee {money(order.buyer_fee_cents)}
                                    </p>
                                </div>
                            </div>

                            {/* Sandbox card visualization */}
                            <div className="border-brand-500/30 rounded-xl border bg-gradient-to-br from-slate-900 to-indigo-950 p-5 text-white shadow-md">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-semibold tracking-widest text-indigo-200 uppercase">Sandbox Test Card</span>
                                    <CreditCard className="size-5 text-indigo-300" />
                                </div>
                                <p className="mt-4 font-mono text-lg tracking-widest">•••• •••• •••• 4242</p>
                                <div className="mt-4 flex items-center justify-between text-xs text-indigo-200">
                                    <span>ESCROW AUTHORIZED</span>
                                    <span>EXP 12/30</span>
                                </div>
                            </div>

                            <div className="text-muted-foreground bg-muted/40 flex items-start gap-2.5 rounded-xl p-3.5 text-xs">
                                <ShieldCheck className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                                <span>
                                    {order.has_requirements
                                        ? 'Immediately after confirming payment, you will be asked to submit the seller’s intake requirements before the delivery countdown begins.'
                                        : 'This gig requires no intake questionnaire — the delivery timer starts immediately upon escrow capture.'}
                                </span>
                            </div>

                            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                                <Button type="button" variant="outline" disabled={processing} onClick={cancelUnpaid}>
                                    <XCircle className="size-4" /> Cancel Unpaid Order
                                </Button>
                                {sandboxAllowed && order.gateway === 'sandbox' && (
                                    <Button
                                        type="button"
                                        disabled={processing}
                                        onClick={confirmSandboxPayment}
                                        className="bg-brand-600 hover:bg-brand-700 text-white"
                                    >
                                        <CheckCircle2 className="size-4" />
                                        {processing ? 'Capturing into Escrow...' : `Pay ${money(order.total_cents)} & Fund Escrow`}
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </Reveal>
            </div>
        </AppLayout>
    );
}
