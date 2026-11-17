import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useForm } from '@inertiajs/react';
import { FileText, LoaderCircle, Phone, ShieldCheck, Upload } from 'lucide-react';
import { useState } from 'react';

export function PhoneVerificationDialog({
    open,
    onOpenChange,
    devOtp,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    devOtp?: string | null;
}) {
    const [otpSent, setOtpSent] = useState(false);

    const sendForm = useForm({
        country_dial_code: '+1',
        phone_number: '',
    });

    const verifyForm = useForm({
        code: '',
    });

    const handleSend = (e: React.FormEvent) => {
        e.preventDefault();
        sendForm.post(route('seller.verifications.phone.send'), {
            preserveScroll: true,
            onSuccess: () => setOtpSent(true),
        });
    };

    const handleVerify = (e: React.FormEvent) => {
        e.preventDefault();
        verifyForm.post(route('seller.verifications.phone.verify'), {
            preserveScroll: true,
            onSuccess: () => {
                verifyForm.reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Phone className="text-brand-500 size-5" />
                        Verify Phone Number
                    </DialogTitle>
                    <DialogDescription>We will send a 6-digit one-time code to protect your seller account.</DialogDescription>
                </DialogHeader>

                {!otpSent ? (
                    <form onSubmit={handleSend} className="space-y-4">
                        <div className="grid grid-cols-3 gap-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="dial_code">Code</Label>
                                <Input
                                    id="dial_code"
                                    value={sendForm.data.country_dial_code}
                                    onChange={(e) => sendForm.setData('country_dial_code', e.target.value)}
                                    placeholder="+880"
                                />
                            </div>
                            <div className="col-span-2 grid gap-1.5">
                                <Label htmlFor="phone_number">Phone Number</Label>
                                <Input
                                    id="phone_number"
                                    value={sendForm.data.phone_number}
                                    onChange={(e) => sendForm.setData('phone_number', e.target.value)}
                                    placeholder="1712345678"
                                />
                            </div>
                        </div>
                        <InputError message={sendForm.errors.country_dial_code || sendForm.errors.phone_number} />

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={sendForm.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                {sendForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                Send OTP Code
                            </Button>
                        </DialogFooter>
                    </form>
                ) : (
                    <form onSubmit={handleVerify} className="space-y-4">
                        {devOtp && (
                            <div className="border-brand-500/30 bg-brand-500/10 rounded-lg border px-3 py-2 text-xs">
                                Local Dev SMS Code: <strong className="font-mono text-sm">{devOtp}</strong>
                            </div>
                        )}
                        <div className="grid gap-1.5">
                            <Label htmlFor="otp_code">Enter 6-digit code</Label>
                            <Input
                                id="otp_code"
                                maxLength={6}
                                value={verifyForm.data.code}
                                onChange={(e) => verifyForm.setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                                placeholder="000000"
                                className="text-center font-mono text-lg tracking-widest"
                            />
                            <InputError message={verifyForm.errors.code} />
                        </div>

                        <DialogFooter className="gap-2 sm:justify-between">
                            <Button type="button" variant="ghost" size="sm" onClick={() => setOtpSent(false)}>
                                Change number
                            </Button>
                            <Button type="submit" disabled={verifyForm.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                {verifyForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                Verify Code
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

export function KycSubmissionDialog({
    open,
    onOpenChange,
    defaultCountry = 'US',
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    defaultCountry?: string;
}) {
    const form = useForm<{
        document_type: 'passport' | 'national_id' | 'drivers_license';
        document_number: string;
        country_code: string;
        front: File | null;
        back: File | null;
        selfie: File | null;
    }>({
        document_type: 'passport',
        document_number: '',
        country_code: defaultCountry,
        front: null,
        back: null,
        selfie: null,
    });

    const requiresBack = form.data.document_type !== 'passport';

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('seller.verifications.kyc'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <ShieldCheck className="text-brand-500 size-5" />
                        Identity Verification (KYC)
                    </DialogTitle>
                    <DialogDescription>
                        Documents are stored encrypted on private storage and only accessible to authorized verification moderators.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label>Document Type</Label>
                            <Select
                                value={form.data.document_type}
                                onValueChange={(v) => form.setData('document_type', v as 'passport' | 'national_id' | 'drivers_license')}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="passport">Passport</SelectItem>
                                    <SelectItem value="national_id">National ID Card</SelectItem>
                                    <SelectItem value="drivers_license">Driver&apos;s License</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.document_type} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="kyc_country">Issuing Country (ISO-2)</Label>
                            <Input
                                id="kyc_country"
                                maxLength={2}
                                value={form.data.country_code}
                                onChange={(e) => form.setData('country_code', e.target.value.toUpperCase())}
                                placeholder="US"
                            />
                            <InputError message={form.errors.country_code} />
                        </div>
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="kyc_number">Document Number</Label>
                        <Input
                            id="kyc_number"
                            value={form.data.document_number}
                            onChange={(e) => form.setData('document_number', e.target.value)}
                            placeholder="Passport or ID number"
                        />
                        <InputError message={form.errors.document_number} />
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="kyc_front">Front Side (JPG/PNG/PDF)</Label>
                            <label
                                htmlFor="kyc_front"
                                className="border-border hover:border-brand-500/50 flex cursor-pointer items-center gap-2 rounded-lg border border-dashed px-3 py-2.5 text-xs"
                            >
                                <Upload className="text-brand-500 size-4 shrink-0" />
                                <span className="truncate">{form.data.front ? form.data.front.name : 'Choose front file'}</span>
                            </label>
                            <input
                                id="kyc_front"
                                type="file"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                className="hidden"
                                onChange={(e) => form.setData('front', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={form.errors.front} />
                        </div>

                        {requiresBack && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="kyc_back">Back Side</Label>
                                <label
                                    htmlFor="kyc_back"
                                    className="border-border hover:border-brand-500/50 flex cursor-pointer items-center gap-2 rounded-lg border border-dashed px-3 py-2.5 text-xs"
                                >
                                    <Upload className="text-brand-500 size-4 shrink-0" />
                                    <span className="truncate">{form.data.back ? form.data.back.name : 'Choose back file'}</span>
                                </label>
                                <input
                                    id="kyc_back"
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf"
                                    className="hidden"
                                    onChange={(e) => form.setData('back', e.target.files?.[0] ?? null)}
                                />
                                <InputError message={form.errors.back} />
                            </div>
                        )}
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="kyc_selfie">Selfie holding ID (JPG/PNG)</Label>
                        <label
                            htmlFor="kyc_selfie"
                            className="border-border hover:border-brand-500/50 flex cursor-pointer items-center gap-2 rounded-lg border border-dashed px-3 py-2.5 text-xs"
                        >
                            <Upload className="text-brand-500 size-4 shrink-0" />
                            <span className="truncate">{form.data.selfie ? form.data.selfie.name : 'Upload selfie photo'}</span>
                        </label>
                        <input
                            id="kyc_selfie"
                            type="file"
                            accept=".jpg,.jpeg,.png,.webp"
                            className="hidden"
                            onChange={(e) => form.setData('selfie', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={form.errors.selfie} />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            Submit for Review
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function TaxProfileDialog({
    open,
    onOpenChange,
    defaultName = '',
    defaultCountry = 'US',
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    defaultName?: string;
    defaultCountry?: string;
}) {
    const form = useForm({
        tax_classification: 'individual' as 'individual' | 'business',
        legal_name: defaultName,
        country_code: defaultCountry,
        tax_id: '',
        address_line1: '',
        city: '',
        postal_code: '',
        is_us_person: false as boolean,
        certify_w8: false as boolean,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('seller.verifications.tax'), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <FileText className="text-brand-500 size-5" />
                        Tax Information (W-8BEN / W-9)
                    </DialogTitle>
                    <DialogDescription>Required for international payout compliance. Tax ID is encrypted at rest.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-3.5">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label>Classification</Label>
                            <Select
                                value={form.data.tax_classification}
                                onValueChange={(v) => form.setData('tax_classification', v as 'individual' | 'business')}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="individual">Individual / Sole Proprietor</SelectItem>
                                    <SelectItem value="business">Registered Business</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="tax_country">Country (ISO-2)</Label>
                            <Input
                                id="tax_country"
                                maxLength={2}
                                value={form.data.country_code}
                                onChange={(e) => form.setData('country_code', e.target.value.toUpperCase())}
                            />
                            <InputError message={form.errors.country_code} />
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="tax_legal_name">Legal Name</Label>
                            <Input id="tax_legal_name" value={form.data.legal_name} onChange={(e) => form.setData('legal_name', e.target.value)} />
                            <InputError message={form.errors.legal_name} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="tax_id">Tax ID / TIN / NID</Label>
                            <Input id="tax_id" value={form.data.tax_id} onChange={(e) => form.setData('tax_id', e.target.value)} />
                            <InputError message={form.errors.tax_id} />
                        </div>
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="tax_addr">Street Address</Label>
                        <Input id="tax_addr" value={form.data.address_line1} onChange={(e) => form.setData('address_line1', e.target.value)} />
                        <InputError message={form.errors.address_line1} />
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="tax_city">City</Label>
                            <Input id="tax_city" value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} />
                            <InputError message={form.errors.city} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="tax_postal">Postal Code</Label>
                            <Input id="tax_postal" value={form.data.postal_code} onChange={(e) => form.setData('postal_code', e.target.value)} />
                            <InputError message={form.errors.postal_code} />
                        </div>
                    </div>

                    <div className="space-y-2 pt-1">
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="tax_us"
                                checked={form.data.is_us_person}
                                onCheckedChange={(v) => form.setData('is_us_person', v === true)}
                            />
                            <Label htmlFor="tax_us" className="text-xs font-normal">
                                I am a U.S. citizen or U.S. tax resident
                            </Label>
                        </div>

                        <div className="flex items-start gap-2">
                            <Checkbox
                                id="tax_certify"
                                checked={form.data.certify_w8}
                                onCheckedChange={(v) => form.setData('certify_w8', v === true)}
                            />
                            <Label htmlFor="tax_certify" className="text-xs leading-snug font-normal">
                                Under penalties of perjury, I certify that the tax details provided are accurate.
                            </Label>
                        </div>
                        <InputError message={form.errors.certify_w8} />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save Tax Info
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function KycBadge({ status }: { status: 'none' | 'pending' | 'approved' | 'rejected' }) {
    if (status === 'approved') {
        return <Badge className="bg-emerald-600 text-white">Verified</Badge>;
    }
    if (status === 'pending') {
        return <Badge className="bg-amber-500 text-white">Under Review</Badge>;
    }
    if (status === 'rejected') {
        return <Badge variant="destructive">Rejected</Badge>;
    }
    return <Badge variant="secondary">Not Submitted</Badge>;
}
