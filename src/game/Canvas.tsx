import { useCallback, useLayoutEffect, useRef, useState } from 'react';

/** Points onto a canvas: nothing is loaded from an address and nothing read back, so no rule of the panel about pictures is touched. */
export interface Drawing { w: number; h: number; at: Uint8ClampedArray; /** Called again and again while it is seen: what it looks like now. */ moves?: (millis: number) => Uint8ClampedArray }

const moving = new Map<HTMLCanvasElement, () => void>();
const seen = new Set<HTMLCanvasElement>();
let watch: IntersectionObserver | undefined;
let last = 0;
let asked = 0;
function tick(now: number) {
    asked = 0;
    if (moving.size === 0) return;
    // Fifteen times a second is as smooth as the game's own slow shimmer needs, and leaves the page alone in between.
    if (now - last >= 66) {
        last = now;
        for (const canvas of seen) moving.get(canvas)?.();
    }
    asked = requestAnimationFrame(tick);
}
function move(canvas: HTMLCanvasElement, paint: () => void) {
    watch ??= new IntersectionObserver((all) => all.forEach((one) => (one.isIntersecting ? seen.add(one.target as HTMLCanvasElement) : seen.delete(one.target as HTMLCanvasElement))));
    moving.set(canvas, paint);
    watch.observe(canvas);
    asked ||= requestAnimationFrame(tick);
    return () => { moving.delete(canvas); seen.delete(canvas); watch?.unobserve(canvas); };
}

const sizes = new Map<Element, (wide: number) => void>();
let measure: ResizeObserver | undefined;

/**
 * A field of so many of the game's points, as large as its box allows in whole steps of the screen's own points: a point of the game is always a
 * whole square, on every screen, and never blurred.
 */
export function Canvas({ wide, high, draw, name, className }: { wide: number; high: number; draw: (step: number) => Drawing | null; name?: string; className?: string }) {
    const box = useRef<HTMLSpanElement>(null);
    const canvas = useRef<HTMLCanvasElement>(null);
    const [step, setStep] = useState(0);
    const fit = useCallback((room: number) => setStep(Math.max(1, Math.floor((room * window.devicePixelRatio + 0.01) / wide))), [wide]);
    useLayoutEffect(() => {
        const at = box.current!;
        measure ??= new ResizeObserver((all) => all.forEach((one) => sizes.get(one.target)?.(one.contentRect.width)));
        sizes.set(at, fit);
        fit(at.clientWidth);
        measure.observe(at);
        // Another screen, or the page made larger: the box keeps its size in the page, but not on the screen.
        const again = () => fit(at.clientWidth);
        window.addEventListener('resize', again);
        return () => { sizes.delete(at); measure?.unobserve(at); window.removeEventListener('resize', again); };
    }, [fit]);
    useLayoutEffect(() => {
        if (step === 0) return;
        const at = canvas.current!;
        const drawing = draw(step);
        at.width = wide * step;
        at.height = high * step;
        const pen = at.getContext('2d');
        if (!drawing || !pen) return;
        const data = new ImageData(drawing.at as Uint8ClampedArray<ArrayBuffer>, drawing.w, drawing.h);
        pen.putImageData(data, 0, 0);
        const { moves } = drawing;
        if (!moves || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        return move(at, () => pen.putImageData(new ImageData(moves(performance.now()) as Uint8ClampedArray<ArrayBuffer>, drawing.w, drawing.h), 0, 0));
    }, [draw, step, wide, high]);
    const ratio = typeof window === 'undefined' ? 1 : window.devicePixelRatio;
    return (
        <span ref={box} className={className} role={name ? 'img' : undefined} aria-label={name} aria-hidden={name ? undefined : true}>
            <canvas ref={canvas} style={{ width: (wide * step) / ratio, height: (high * step) / ratio }} />
        </span>
    );
}
