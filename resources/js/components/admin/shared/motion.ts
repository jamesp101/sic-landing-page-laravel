/**
 * Duration of an editor transition: `ms`, or 0 when the system asks for reduced motion. Svelte transitions run through
 * the Web Animations API, which the stylesheet's `prefers-reduced-motion` rule does not reach, so they ask here.
 */
export function motion(ms: number): number {
    return typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : ms;
}
