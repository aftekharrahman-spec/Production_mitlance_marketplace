import { BrandWordmark, LogoMark } from '@/components/app-logo';
import { Badge } from '@/components/ui/badge';
import { ease, spring } from '@/lib/motion';
import { Link } from '@inertiajs/react';
import { CheckCircle2, Globe2, Lock, Star } from 'lucide-react';
import { motion } from 'motion/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    title?: string;
    description?: string;
}

const highlights = [
    { icon: Lock, text: 'Escrow-protected payments on every gig & milestone' },
    { icon: Globe2, text: 'Hire or sell in 140+ countries with multi-currency display' },
    { icon: CheckCircle2, text: 'Verified talent, real-time chat & 24/7 dispute support' },
];

export default function AuthSplitLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="bg-background relative grid min-h-dvh lg:grid-cols-2">
            {/* Left Showcase Column */}
            <div className="bg-brand-950 relative hidden flex-col justify-between overflow-hidden p-10 text-white lg:flex">
                {/* Animated aurora backdrop */}
                <div className="pointer-events-none absolute inset-0 overflow-hidden">
                    <div className="animate-aurora bg-brand-600/35 absolute -top-32 -left-24 size-[520px] rounded-full blur-3xl" />
                    <div className="animate-aurora absolute right-[-120px] bottom-[-80px] size-[460px] rounded-full bg-fuchsia-600/25 blur-3xl [animation-delay:-6s]" />
                    <div className="bg-grid absolute inset-0 opacity-20" />
                </div>

                <Link href={route('home')} className="relative z-10 flex w-fit items-center gap-3">
                    <LogoMark className="size-9" />
                    <div className="leading-tight">
                        <BrandWordmark lightText className="block text-xl" />
                        <span className="block text-[9px] font-semibold tracking-[0.2em] text-cyan-200/80 uppercase">
                            Connect. Collaborate. Create.
                        </span>
                    </div>
                </Link>

                <div className="relative z-10 my-auto max-w-md space-y-6">
                    <motion.div
                        initial={{ opacity: 0, y: 16 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.6, ease: ease.out }}
                        className="space-y-3"
                    >
                        <Badge className="border-white/15 bg-white/10 text-white backdrop-blur-md">Fiverr + Upwork Hybrid Platform</Badge>
                        <h2 className="font-display text-3xl leading-tight font-bold">
                            Where top global freelancers and ambitious clients ship great work.
                        </h2>
                    </motion.div>

                    {/* Floating glass preview card */}
                    <motion.div
                        initial={{ opacity: 0, y: 20, scale: 0.96 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        transition={{ delay: 0.15, ...spring.soft }}
                        className="rounded-2xl border border-white/15 bg-white/10 p-5 shadow-2xl backdrop-blur-xl"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <p className="text-brand-200 text-xs font-medium">Escrow Milestone Funded</p>
                                <p className="font-display mt-0.5 text-lg font-bold">$2,400.00 USD</p>
                            </div>
                            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 px-2.5 py-1 text-xs font-semibold text-emerald-300 ring-1 ring-emerald-400/30">
                                <CheckCircle2 className="size-3.5" /> Protected
                            </span>
                        </div>
                        <div className="mt-4 flex items-center justify-between border-t border-white/10 pt-3 text-xs text-white/75">
                            <span>Full-Stack SaaS MVP · Phase 2</span>
                            <span className="inline-flex items-center gap-1 text-amber-300">
                                <Star className="size-3.5 fill-amber-300" /> 5.0
                            </span>
                        </div>
                    </motion.div>

                    <ul className="space-y-3 pt-2">
                        {highlights.map(({ icon: Icon, text }) => (
                            <li key={text} className="flex items-center gap-3 text-sm text-white/80">
                                <span className="text-brand-300 flex size-7 shrink-0 items-center justify-center rounded-lg bg-white/10">
                                    <Icon className="size-4" />
                                </span>
                                <span>{text}</span>
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="relative z-10 text-xs text-white/60">&copy; {new Date().getFullYear()} Mitlance · Connect. Collaborate. Create.</p>
            </div>

            {/* Right Form Column */}
            <div className="flex items-center justify-center p-6 sm:p-10">
                <motion.div
                    initial={{ opacity: 0, y: 12 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.45, ease: ease.out }}
                    className="w-full max-w-[420px] space-y-6"
                >
                    <Link href={route('home')} className="flex items-center justify-center gap-2.5 lg:hidden">
                        <LogoMark className="size-9" />
                        <BrandWordmark className="text-lg" />
                    </Link>

                    <div className="space-y-1.5 text-center lg:text-left">
                        <h1 className="font-display text-2xl font-bold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground text-sm">{description}</p>
                    </div>

                    {children}
                </motion.div>
            </div>
        </div>
    );
}
