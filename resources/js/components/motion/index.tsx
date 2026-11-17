import { fadeUp, stagger as staggerVariants } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { animate, motion, useInView, useMotionValue, useTransform, type HTMLMotionProps, type Variants } from 'motion/react';
import { useEffect, useRef } from 'react';

type RevealProps = HTMLMotionProps<'div'> & {
    variants?: Variants;
    delay?: number;
    /** Animate when scrolled into view (default) or immediately on mount. */
    onView?: boolean;
};

/** Fades + lifts its content in, either on mount or when scrolled into view. */
export function Reveal({ variants = fadeUp, delay = 0, onView = true, className, children, ...props }: RevealProps) {
    return (
        <motion.div
            variants={variants}
            initial="hidden"
            {...(onView ? { whileInView: 'show', viewport: { once: true, margin: '-60px' } } : { animate: 'show' })}
            transition={delay ? { delay } : undefined}
            className={className}
            {...props}
        >
            {children}
        </motion.div>
    );
}

type StaggerProps = HTMLMotionProps<'div'> & { gap?: number; delay?: number; onView?: boolean };

/** Parent that staggers its <StaggerItem> children. */
export function Stagger({ gap = 0.07, delay = 0, onView = true, className, children, ...props }: StaggerProps) {
    return (
        <motion.div
            variants={staggerVariants(gap, delay)}
            initial="hidden"
            {...(onView ? { whileInView: 'show', viewport: { once: true, margin: '-60px' } } : { animate: 'show' })}
            className={className}
            {...props}
        >
            {children}
        </motion.div>
    );
}

export function StaggerItem({ variants = fadeUp, className, children, ...props }: HTMLMotionProps<'div'> & { variants?: Variants }) {
    return (
        <motion.div variants={variants} className={className} {...props}>
            {children}
        </motion.div>
    );
}

/** Counts up to `value` when scrolled into view. */
export function AnimatedNumber({
    value,
    duration = 1.4,
    format = (n) => Math.round(n).toLocaleString(),
    className,
}: {
    value: number;
    duration?: number;
    format?: (n: number) => string;
    className?: string;
}) {
    const ref = useRef<HTMLSpanElement>(null);
    const inView = useInView(ref, { once: true });
    const mv = useMotionValue(0);
    const text = useTransform(mv, format);

    useEffect(() => {
        if (!inView) return;
        const controls = animate(mv, value, { duration, ease: [0.16, 1, 0.3, 1] });
        return () => controls.stop();
    }, [inView, value, duration, mv]);

    return (
        <motion.span ref={ref} className={cn('tabular-nums', className)}>
            {text}
        </motion.span>
    );
}

/** Content wrapper for authenticated pages: subtle enter animation on every visit. */
export function PageTransition({ className, children }: { className?: string; children: React.ReactNode }) {
    return (
        <motion.div
            initial={{ opacity: 0, y: 10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.45, ease: [0.16, 1, 0.3, 1] }}
            className={className}
        >
            {children}
        </motion.div>
    );
}
