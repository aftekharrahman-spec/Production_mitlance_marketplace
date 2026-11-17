import { Head, useForm } from '@inertiajs/react';
import { Briefcase, LoaderCircle, Sparkles } from 'lucide-react';
import { motion } from 'motion/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { AccountMode } from '@/types';

type RegisterForm = {
    name: string;
    username: string;
    email: string;
    password: string;
    password_confirmation: string;
    intent: AccountMode;
};

const intents: { value: AccountMode; title: string; subtitle: string; icon: typeof Briefcase }[] = [
    { value: 'buyer', title: 'Hire Talent', subtitle: 'Buy gigs & post jobs', icon: Briefcase },
    { value: 'seller', title: 'Sell Services', subtitle: 'Offer gigs & bid', icon: Sparkles },
];

export default function Register() {
    const { data, setData, post, processing, errors, reset } = useForm<RegisterForm>({
        name: '',
        username: '',
        email: '',
        password: '',
        password_confirmation: '',
        intent: 'buyer',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('register'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    const sanitizeUsername = (raw: string) =>
        raw
            .toLowerCase()
            .replace(/[^a-z0-9_]/g, '')
            .slice(0, 30);

    return (
        <AuthLayout title="Create your Mitlance account" description="One account gives you access to both buying and selling">
            <Head title="Register" />
            <form className="flex flex-col gap-5" onSubmit={submit}>
                {/* Intent selector */}
                <div className="grid gap-2">
                    <Label>I want to</Label>
                    <div className="grid grid-cols-2 gap-2.5">
                        {intents.map((item) => {
                            const active = data.intent === item.value;
                            const Icon = item.icon;
                            return (
                                <button
                                    key={item.value}
                                    type="button"
                                    onClick={() => setData('intent', item.value)}
                                    className={cn(
                                        'relative flex flex-col items-start gap-1 rounded-xl border p-3 text-left transition-colors',
                                        active
                                            ? 'border-brand-500 text-foreground'
                                            : 'border-border text-muted-foreground hover:border-brand-500/40 hover:text-foreground',
                                    )}
                                >
                                    {active && (
                                        <motion.span
                                            layoutId="register-intent-highlight"
                                            transition={spring.snappy}
                                            className="bg-brand-500/8 ring-brand-500/30 pointer-events-none absolute inset-0 rounded-[inherit] ring-1"
                                        />
                                    )}
                                    <div className="flex items-center gap-2">
                                        <Icon className={cn('size-4', active ? 'text-brand-600 dark:text-brand-400' : 'text-muted-foreground')} />
                                        <span className="text-sm font-semibold">{item.title}</span>
                                    </div>
                                    <span className="text-muted-foreground text-xs">{item.subtitle}</span>
                                </button>
                            );
                        })}
                    </div>
                    <InputError message={errors.intent} />
                </div>

                <div className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Full name</Label>
                        <Input
                            id="name"
                            type="text"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            disabled={processing}
                            placeholder="Sofia Rahman"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="username">Public username</Label>
                        <div className="relative">
                            <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">@</span>
                            <Input
                                id="username"
                                type="text"
                                required
                                tabIndex={2}
                                autoComplete="username"
                                className="pl-7"
                                value={data.username}
                                onChange={(e) => setData('username', sanitizeUsername(e.target.value))}
                                disabled={processing}
                                placeholder="sofia_studio"
                            />
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Profile URL: <span className="text-foreground font-medium">hirely.com/@{data.username || 'username'}</span>
                        </p>
                        <InputError message={errors.username} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            tabIndex={3}
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            disabled={processing}
                            placeholder="sofia@example.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <Input
                                id="password"
                                type="password"
                                required
                                tabIndex={4}
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                disabled={processing}
                                placeholder="Min. 8 characters"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">Confirm</Label>
                            <Input
                                id="password_confirmation"
                                type="password"
                                required
                                tabIndex={5}
                                autoComplete="new-password"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                disabled={processing}
                                placeholder="Repeat password"
                            />
                            <InputError message={errors.password_confirmation} />
                        </div>
                    </div>

                    <Button
                        type="submit"
                        className="bg-brand-600 hover:bg-brand-700 shadow-glow mt-2 w-full text-white"
                        tabIndex={6}
                        disabled={processing}
                    >
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Create account
                    </Button>
                </div>

                <div className="text-muted-foreground text-center text-sm">
                    Already have an account?{' '}
                    <TextLink href={route('login')} tabIndex={7}>
                        Sign in
                    </TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}
