import { Reveal } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ArrowRight, BadgeDollarSign, CheckCircle2, Globe2, ShieldCheck, Sparkles } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Become a Seller', href: '/become-a-seller' }];

const benefits = [
    { icon: Globe2, title: 'Global Buyer Reach', desc: 'Get discovered by international clients looking for fixed Gigs and custom Contracts.' },
    { icon: ShieldCheck, title: 'Guaranteed Escrow', desc: 'Every order is funded upfront before you begin work, with dispute mediation.' },
    { icon: BadgeDollarSign, title: 'Flexible Withdrawals', desc: 'Track clearing balances and cash out cleanly once clearance completes.' },
];

export default function ActivateSeller() {
    const [submitting, setSubmitting] = useState(false);

    const handleActivate = () => {
        setSubmitting(true);
        router.post(route('seller.activate'), {}, { onFinish: () => setSubmitting(false) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Become a Seller" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col justify-center gap-6 p-6">
                <Reveal onView={false}>
                    <Card className="border-border/80 overflow-hidden">
                        <div className="bg-brand-950 relative p-8 text-white sm:p-10">
                            <div className="animate-aurora bg-brand-600/35 pointer-events-none absolute -top-20 -right-16 size-72 rounded-full blur-3xl" />
                            <div className="relative space-y-3">
                                <Badge className="border-white/15 bg-white/10 text-white">
                                    <Sparkles className="text-brand-300 mr-1.5 size-3.5" />
                                    Seller Activation
                                </Badge>
                                <h1 className="font-display text-3xl font-bold">Start selling your skills on Mitlance</h1>
                                <p className="max-w-xl text-sm text-white/75">
                                    Enabling Seller Mode lets you switch anytime between buying and selling using the toggle in your sidebar.
                                </p>
                            </div>
                        </div>

                        <CardContent className="space-y-6 p-8">
                            <div className="grid gap-4 sm:grid-cols-3">
                                {benefits.map((b) => {
                                    const Icon = b.icon;
                                    return (
                                        <div key={b.title} className="border-border/70 bg-muted/30 space-y-2 rounded-xl border p-4">
                                            <Icon className="text-brand-600 dark:text-brand-400 size-5" />
                                            <h3 className="font-semibold">{b.title}</h3>
                                            <p className="text-muted-foreground text-xs leading-relaxed">{b.desc}</p>
                                        </div>
                                    );
                                })}
                            </div>

                            <div className="border-border/70 bg-muted/20 flex flex-col items-start justify-between gap-4 rounded-xl border p-4 sm:flex-row sm:items-center">
                                <div className="flex items-center gap-2.5 text-sm">
                                    <CheckCircle2 className="size-5 shrink-0 text-emerald-500" />
                                    <span>Your buyer history, saved items, and account credentials remain intact.</span>
                                </div>
                                <Button
                                    onClick={handleActivate}
                                    disabled={submitting}
                                    className="bg-brand-600 hover:bg-brand-700 shadow-glow shrink-0 text-white"
                                >
                                    {submitting ? 'Activating...' : 'Activate Seller Mode'}
                                    <ArrowRight className="size-4" />
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </Reveal>
            </div>
        </AppLayout>
    );
}
