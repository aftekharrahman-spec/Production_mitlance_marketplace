import type { Transition, Variants } from 'motion/react';

/**
 * Hirely motion language. Keep durations short (150–450ms) and prefer springs for
 * interactive feedback. Reduced-motion users get instant transitions via <MotionConfig reducedMotion="user">.
 */
export const ease = {
    out: [0.16, 1, 0.3, 1] as const, // expo-out: confident, premium deceleration
    inOut: [0.65, 0, 0.35, 1] as const,
};

export const spring = {
    snappy: { type: 'spring', stiffness: 420, damping: 32, mass: 0.8 } satisfies Transition,
    soft: { type: 'spring', stiffness: 220, damping: 26 } satisfies Transition,
    bouncy: { type: 'spring', stiffness: 380, damping: 18 } satisfies Transition,
};

export const fadeUp: Variants = {
    hidden: { opacity: 0, y: 18, filter: 'blur(6px)' },
    show: { opacity: 1, y: 0, filter: 'blur(0px)', transition: { duration: 0.6, ease: ease.out } },
};

export const fadeIn: Variants = {
    hidden: { opacity: 0 },
    show: { opacity: 1, transition: { duration: 0.5, ease: ease.out } },
};

export const scaleIn: Variants = {
    hidden: { opacity: 0, scale: 0.94 },
    show: { opacity: 1, scale: 1, transition: { duration: 0.5, ease: ease.out } },
};

export const stagger = (staggerChildren = 0.07, delayChildren = 0): Variants => ({
    hidden: {},
    show: { transition: { staggerChildren, delayChildren } },
});
