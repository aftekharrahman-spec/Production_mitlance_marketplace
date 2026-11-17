import InputError from '@/components/input-error';
import { KycBadge, KycSubmissionDialog, PhoneVerificationDialog, TaxProfileDialog } from '@/components/seller/verification-modals';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import type { GigWizardData, VerificationChecklist } from '@/types/gig';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock, Eye, FileText, LoaderCircle, Mail, Phone, Rocket, ShieldCheck, XCircle } from 'lucide-react';
import { useState } from 'react';

export function Step6Publish({
    gig,
    verifications,
    devOtp,
    onBack,
}: {
    gig: GigWizardData;
    verifications: VerificationChecklist;
    devOtp?: string | null;
    onBack: () => void;
}) {
    const { user } = useAuth();
    const [phoneModal, setPhoneModal] = useState(false);
    const [kycModal, setKycModal] = useState(false);
    const [taxModal, setTaxModal] = useState(false);

    const form = useForm({});

    const allStepsComplete = [1, 2, 3, 4, 5].every((s) => gig.completed_steps.includes(s));
    const readyToPublish = allStepsComplete && verifications.can_publish;

    const handlePublish = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('seller.gigs.publish', gig.id));
    };

    const cover = gig.media.find((m) => m.type === 'image');
    const basicPrice = gig.packages.basic?.price_dollars;

    return (
        <>
            <form onSubmit={handlePublish} className="space-y-6">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Rocket className="text-brand-500 size-5" />
                            Verification Gate &amp; Publish
                        </CardTitle>
                        <CardDescription>Confirm your seller verifications, preview your buyer listing, and submit for launch.</CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-6">
                        {/* Verification Checklist */}
                        <div className="space-y-3">
                            <p className="text-sm font-semibold">Required Verifications</p>

                            <div className="grid gap-3 sm:grid-cols-2">
                                {/* Email */}
                                <div className="border-border/70 flex items-center justify-between rounded-xl border p-3.5">
                                    <div className="flex items-center gap-2.5 text-sm">
                                        <Mail className="text-brand-500 size-4" />
                                        <span>Email Verified</span>
                                    </div>
                                    {verifications.email_verified ? (
                                        <Badge className="bg-emerald-600 text-white">Passed</Badge>
                                    ) : (
                                        <Badge variant="destructive">Required</Badge>
                                    )}
                                </div>

                                {/* Phone */}
                                <div className="border-border/70 flex items-center justify-between rounded-xl border p-3.5">
                                    <div className="flex items-center gap-2.5 text-sm">
                                        <Phone className="text-brand-500 size-4" />
                                        <span>Phone Number</span>
                                    </div>
                                    {verifications.phone_verified ? (
                                        <Badge className="bg-emerald-600 text-white">Verified</Badge>
                                    ) : (
                                        <Button type="button" size="sm" variant="outline" onClick={() => setPhoneModal(true)}>
                                            Complete now
                                        </Button>
                                    )}
                                </div>

                                {/* KYC */}
                                <div className="border-border/70 flex items-center justify-between rounded-xl border p-3.5">
                                    <div className="flex items-center gap-2.5 text-sm">
                                        <ShieldCheck className="text-brand-500 size-4" />
                                        <div>
                                            <span>ID Verification (KYC)</span>
                                            {verifications.kyc_status === 'pending' && (
                                                <p className="text-muted-foreground text-[11px]">Awaiting admin approval</p>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <KycBadge status={verifications.kyc_status} />
                                        {(verifications.kyc_status === 'none' || verifications.kyc_status === 'rejected') && (
                                            <Button type="button" size="sm" variant="outline" onClick={() => setKycModal(true)}>
                                                Complete now
                                            </Button>
                                        )}
                                    </div>
                                </div>

                                {/* Tax */}
                                <div className="border-border/70 flex items-center justify-between rounded-xl border p-3.5">
                                    <div className="flex items-center gap-2.5 text-sm">
                                        <FileText className="text-brand-500 size-4" />
                                        <span>Tax Information</span>
                                    </div>
                                    {verifications.tax_completed ? (
                                        <Badge className="bg-emerald-600 text-white">Completed</Badge>
                                    ) : (
                                        <Button type="button" size="sm" variant="outline" onClick={() => setTaxModal(true)}>
                                            Complete now
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Preview Card */}
                        <div className="border-border/80 bg-muted/20 flex flex-col justify-between gap-4 rounded-2xl border p-4 sm:flex-row sm:items-center">
                            <div className="flex items-center gap-4">
                                {cover ? (
                                    <img
                                        src={cover.thumbnail_url ?? cover.url}
                                        alt={gig.title}
                                        className="aspect-[1280/769] w-28 shrink-0 rounded-lg object-cover"
                                    />
                                ) : (
                                    <div className="bg-muted aspect-[1280/769] w-28 shrink-0 rounded-lg" />
                                )}
                                <div className="space-y-1">
                                    <p className="font-display line-clamp-2 font-bold">{gig.title}</p>
                                    <div className="text-muted-foreground flex flex-wrap items-center gap-2 text-xs">
                                        <span>{gig.has_three_packages ? '3 Packages' : '1 Package'}</span>
                                        {basicPrice && <span>· Starting at ${basicPrice}</span>}
                                        <span>· {gig.tags.length} tags</span>
                                        <span>· {gig.requirements.length} requirements</span>
                                    </div>
                                </div>
                            </div>

                            <Button type="button" variant="outline" asChild className="shrink-0">
                                <Link href={route('seller.gigs.preview', gig.id)}>
                                    <Eye className="size-4" />
                                    Preview as Buyer
                                </Link>
                            </Button>
                        </div>

                        {/* Status summary */}
                        <div className="rounded-xl border px-4 py-3 text-xs">
                            {readyToPublish ? (
                                <div className="flex items-center gap-2 font-medium text-emerald-600 dark:text-emerald-400">
                                    <CheckCircle2 className="size-4 shrink-0" />
                                    <span>
                                        Everything checks out! Click <strong>Publish Gig</strong> to submit for moderation review.
                                    </span>
                                </div>
                            ) : !allStepsComplete ? (
                                <div className="text-destructive flex items-center gap-2 font-medium">
                                    <XCircle className="size-4 shrink-0" />
                                    <span>Complete Steps 1–5 before publishing your gig.</span>
                                </div>
                            ) : (
                                <div className="flex items-center gap-2 font-medium text-amber-700 dark:text-amber-300">
                                    <Clock className="size-4 shrink-0" />
                                    <span>Your draft is saved. Complete or await admin approval on the required verifications above to publish.</span>
                                </div>
                            )}
                            <InputError message={(form.errors as Record<string, string | undefined>).publish} className="mt-1" />
                        </div>

                        <div className="flex justify-between border-t pt-4">
                            <Button type="button" variant="outline" onClick={onBack}>
                                <ArrowLeft className="size-4" /> Back
                            </Button>
                            <Button
                                type="submit"
                                disabled={!readyToPublish || form.processing}
                                className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white"
                            >
                                {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                                <Rocket className="size-4" />
                                Publish Gig
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </form>

            <PhoneVerificationDialog open={phoneModal} onOpenChange={setPhoneModal} devOtp={devOtp} />
            <KycSubmissionDialog open={kycModal} onOpenChange={setKycModal} />
            <TaxProfileDialog open={taxModal} onOpenChange={setTaxModal} defaultName={user.name} />
        </>
    );
}
