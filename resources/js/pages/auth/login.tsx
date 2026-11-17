import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Sparkles } from 'lucide-react';
import { FormEventHandler } from 'react';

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
    canResetPassword: boolean;
    demoAccounts?: DemoAccount[];
}

export default function Login({ status, canResetPassword, demoAccounts = [] }: LoginProps) {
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
