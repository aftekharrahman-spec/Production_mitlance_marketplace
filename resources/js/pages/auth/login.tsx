import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Sparkles } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface DemoAccount {
    role: string;
    email: string;
    badge: string;
}

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    error?: string;
    canResetPassword: boolean;
    googleOAuthEnabled?: boolean;
    demoAccounts?: DemoAccount[];
}

export default function Login({ status, error, canResetPassword, googleOAuthEnabled = false, demoAccounts = [] }: LoginProps) {
    const [googleNotice, setGoogleNotice] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    const fillDemo = (email: string) => {
        setData({
            email,
            password: 'password',
            remember: true,
        });
    };

    return (
        <AuthLayout title="Welcome back" description="Sign in to access your Mitlance workspace">
            <Head title="Log in" />

            {status && (
                <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-center text-sm font-medium text-emerald-700 dark:text-emerald-300">
                    {status}
                </div>
            )}

            {error && (
                <div className="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-center text-sm font-medium text-rose-700 dark:text-rose-300">
                    {error}
                </div>
            )}

            <div className="space-y-4">
                {googleOAuthEnabled ? (
                    <Button
                        type="button"
                        variant="outline"
                        className="border-border/80 bg-background hover:bg-accent/60 h-10 w-full justify-center gap-2.5 font-semibold shadow-xs transition"
                        asChild
                    >
                        <a href={route('auth.google.redirect')}>
                            <svg className="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                                <path
                                    fill="#4285F4"
                                    d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"
                                />
                                <path
                                    fill="#34A853"
                                    d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"
                                />
                                <path
                                    fill="#FBBC05"
                                    d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"
                                />
                                <path
                                    fill="#EA4335"
                                    d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"
                                />
                            </svg>
                            Continue with Google
                        </a>
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setGoogleNotice(true)}
                        className="border-border/80 bg-background hover:bg-accent/60 h-10 w-full justify-center gap-2.5 font-semibold shadow-xs transition"
                    >
                        <svg className="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                fill="#4285F4"
                                d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"
                            />
                            <path
                                fill="#34A853"
                                d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"
                            />
                            <path
                                fill="#FBBC05"
                                d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"
                            />
                            <path
                                fill="#EA4335"
                                d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"
                            />
                        </svg>
                        Continue with Google
                    </Button>
                )}

                {googleNotice && !googleOAuthEnabled && (
                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-200">
                        Google Sign-In needs Admin Google Client ID &amp; Secret inside{' '}
                        <strong>Admin → Settings → Registration &amp; Google OAuth</strong>. Sign in with your email and password below meanwhile.
                    </div>
                )}

                <div className="relative flex items-center">
                    <span className="w-full border-t" />
                    <span className="bg-background text-muted-foreground shrink-0 px-3 text-[11px] uppercase">or sign in with email</span>
                    <span className="w-full border-t" />
                </div>
            </div>

            <form className="flex flex-col gap-5" onSubmit={submit}>
                <div className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="name@company.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <div className="flex items-center">
                            <Label htmlFor="password">Password</Label>
                            {canResetPassword && (
                                <TextLink href={route('password.request')} className="ms-auto text-xs" tabIndex={5}>
                                    Forgot password?
                                </TextLink>
                            )}
                        </div>
                        <Input
                            id="password"
                            type="password"
                            required
                            tabIndex={2}
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder="Enter your password"
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="flex items-center space-x-2.5">
                        <Checkbox
                            id="remember"
                            name="remember"
                            checked={data.remember}
                            onCheckedChange={(checked) => setData('remember', checked === true)}
                            tabIndex={3}
                        />
                        <Label htmlFor="remember" className="cursor-pointer text-sm font-normal">
                            Keep me signed in
                        </Label>
                    </div>

                    <Button
                        type="submit"
                        className="bg-brand-600 hover:bg-brand-700 shadow-glow mt-1 w-full text-white"
                        tabIndex={4}
                        disabled={processing}
                    >
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Sign in
                    </Button>
                </div>

                {demoAccounts.length > 0 && (
                    <div className="border-border/80 bg-muted/40 rounded-xl border p-3.5">
                        <div className="mb-2 flex items-center justify-between">
                            <span className="text-muted-foreground inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-wider uppercase">
                                <Sparkles className="text-brand-500 size-3" />
                                Local Demo Accounts
                            </span>
                            <span className="text-muted-foreground text-[11px]">pass: password</span>
                        </div>
                        <div className="flex flex-wrap gap-1.5">
                            {demoAccounts.map((acc) => (
                                <button
                                    key={acc.email}
                                    type="button"
                                    onClick={() => fillDemo(acc.email)}
                                    className="border-border bg-background hover:border-brand-500/50 hover:bg-accent inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium transition"
                                >
                                    <span>{acc.role}</span>
                                    <Badge variant="secondary" className="px-1 py-0 text-[10px]">
                                        {acc.badge}
                                    </Badge>
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                <div className="text-muted-foreground text-center text-sm">
                    New to Mitlance?{' '}
                    <TextLink href={route('register')} tabIndex={6}>
                        Create an account
                    </TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}
