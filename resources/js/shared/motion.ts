import type { Transition } from 'motion/react';

/**
 * Unico punto in cui sono definiti i tempi delle pagine React: 150-220 ms, solo
 * transform e opacity. Con prefers-reduced-motion ci pensa <MotionConfig
 * reducedMotion="user"> nei vari main.tsx: gli spostamenti spariscono, resta la
 * sola dissolvenza.
 */
const ease = [0.16, 1, 0.3, 1] as const;

export const FAST: Transition = { duration: 0.15, ease };
export const BASE: Transition = { duration: 0.18, ease };
export const PANEL: Transition = { duration: 0.22, ease };

/** Pressione dei pulsanti, in CSS: nessun costo JavaScript. */
export const PRESS =
    'transition-transform duration-150 active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100';
