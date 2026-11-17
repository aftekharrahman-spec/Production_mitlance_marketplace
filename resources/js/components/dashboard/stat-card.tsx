import { AnimatedNumber } from '@/components/motion';
import { Card, CardContent } from '@/components/ui/card';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { LucideIcon } from 'lucide-react';
import { motion } from 'motion/react';

interface StatCardProps {
    label: string;
    value: number | null;
    prefix?: string;
    suffix?: string;
    hint?: string;
    icon: LucideIcon;
    accent?: 'brand' | 'emerald' | 'amber' | 'rose';
    format?: (n: number) => string;
}

const accentStyles: Record<NonNullable<StatCardProps['accent']>, string> = {
    brand: 'bg-brand-500/10 text-brand-600 dark:text-brand-300 ring-brand-500/20',
    emerald: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300 ring-emerald-500/20',
    amber: 'bg-amber-500/10 text-amber-600 dark:text-amber-300 ring-amber-500/20',
    rose: 'bg-rose-500/10 text-rose-600 dark:text-rose-300 ring-rose-500/20',
};

export function StatCard({ label, value, prefix = '', suffix = '', hint, icon: Icon, accent = 'brand', format }: StatCardProps) {
    return (
        <motion.div whileHover={{ y: -3 }} transition={spring.snappy}>
            <Card className="border-border/70 hover:border-brand-500/30 hover:shadow-soft transition-colors">
                <CardContent className="p-5">
                    <div className="flex items-start justify-between gap-3">
                        <div className="space-y-1">
                            <p className="text-muted-foreground text-xs font-medium">{label}</p>
                            <p className="font-display text-2xl font-bold tracking-tight">
                                {value === null ? (
                                    <span className="text-muted-foreground">—</span>
                                ) : (
                                    <>
                                        {prefix}
                                        <AnimatedNumber value={value} duration={0.9} format={format} />
                                        {suffix}
                                    </>
                                )}
                            </p>
                            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
                        </div>
                        <div className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl ring-1', accentStyles[accent])}>
                            <Icon className="size-5" />
                        </div>
                    </div>
                </CardContent>
            </Card>
        </motion.div>
    );
}
