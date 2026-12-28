import { mist, type Pack, type Texture, type Thing } from './pack.ts';
import { solve, type Layer } from './solve.ts';
import { after, facing, point, size, turn, type Matrix } from './space.ts';

/**
 * Draws a thing as the game draws it in a bag: seen from straight ahead without perspective, one point of a texture never mixed with the next,
 * nearer points before further ones, light from two sides. Points in, points out: no canvas is needed, so the same code is tried in the tests.
 */
export interface Picture { size: number; at: Uint8ClampedArray; /** Where on the shimmer each point lies, two numbers; only for things that shimmer. */ shimmer?: Float32Array }

const long = ([x, y, z]: number[]) => { const all = Math.hypot(x, y, z); return [x / all, y / all, z / all]; };
const lamps = [long([0.2, 1, -0.7]), long([-0.2, 1, 0.7])];
const lit = (m: Matrix) => lamps.map((one) => facing(m, one));
/** The game's own two ways of holding its lamps before a bag. */
const lights = {
    side: lit(after(size(1, -1, 1), turn('y', 1.0821041), turn('x', 3.2375858), turn('y', -Math.PI / 8), turn('x', (Math.PI * 3) / 4))),
    front: lit(after(turn('y', -Math.PI / 8), turn('x', (Math.PI * 3) / 4))),
    /** Until 1.14 it was one way for all, and flat things were not lit at all. */
    old: lit(after(turn('y', -Math.PI / 6), turn('x', (Math.PI * 165) / 180))),
};
const dot = (a: number[], b: number[]) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
export const bright = (out: number[], light: 'front' | 'side' | 'old') => Math.min(1, (Math.max(0, dot(lights[light][0], out)) + Math.max(0, dot(lights[light][1], out))) * 0.6 + 0.4);

export function draw(pack: Pack, thing: Thing, wide: number, shimmers = false, faces?: (skin: string) => Texture | null, today?: Date): Picture | null {
    const layers = solve(pack, thing, faces, today);
    return layers.length ? paint(layers, wide, shimmers) : null;
}

export function paint(layers: Layer[], wide: number, shimmers: boolean): Picture {
    const at = new Uint8ClampedArray(wide * wide * 4);
    const deep = new Float32Array(wide * wide);
    const shimmer = shimmers ? new Float32Array(wide * wide * 2).fill(-1) : undefined;
    for (const layer of layers) {
        // Each layer lies on those before it, as if it were nearer.
        deep.fill(-1e9);
        const screen = after(size(wide, -wide, wide), layer.gui);
        const all = layer.surfaces.map((one) => {
            const corners = one.corners.map((two) => point(screen, two).map((n, axis) => (axis < 2 ? n + wide / 2 : n)));
            return { ...one, corners, mean: corners[0][2] + corners[2][2], light: bright(facing(screen, one.out), layer.light), mist: mist(one.texture) };
        });
        // What light goes through is drawn from the back to the front.
        if (all.some((one) => one.mist)) all.sort((a, b) => (Math.abs(a.mean - b.mean) < 1e-3 ? 0 : a.mean - b.mean));
        for (const { corners: [a, b, , d], uv: [ua, ub, , ud], texture, tint = 0xffffff, light, mist: thin } of all) {
            // Down along one edge, across along the other: every point is a + s (d - a) + t (b - a).
            const [sx, sy, tx, ty] = [d[0] - a[0], d[1] - a[1], b[0] - a[0], b[1] - a[1]];
            const area = sx * ty - sy * tx;
            if (Math.abs(area) < 1e-6 || (layer.culls && area < 0)) continue;
            const xs = [a[0], b[0], d[0], b[0] + sx];
            const ys = [a[1], b[1], d[1], b[1] + sy];
            const [r, g, l] = [((tint >> 16) & 255) * light / 255, ((tint >> 8) & 255) * light / 255, (tint & 255) * light / 255];
            for (let y = Math.max(0, Math.ceil(Math.min(...ys) - 0.5)); y <= Math.min(wide - 1, Math.floor(Math.max(...ys) - 0.5)); y++) {
                for (let x = Math.max(0, Math.ceil(Math.min(...xs) - 0.5)); x <= Math.min(wide - 1, Math.floor(Math.max(...xs) - 0.5)); x++) {
                    const [px, py] = [x + 0.5 - a[0], y + 0.5 - a[1]];
                    const s = (px * ty - py * tx) / area;
                    const t = (sx * py - sy * px) / area;
                    if (s < -1e-5 || s > 1 + 1e-5 || t < -1e-5 || t > 1 + 1e-5) continue;
                    const n = y * wide + x;
                    const z = a[2] + s * (d[2] - a[2]) + t * (b[2] - a[2]);
                    if (z < deep[n] - 1e-3) continue;
                    const [u, v] = [ua[0] + s * (ud[0] - ua[0]) + t * (ub[0] - ua[0]), ua[1] + s * (ud[1] - ua[1]) + t * (ub[1] - ua[1])];
                    // At the very edge the last point of the part counts, not the first one behind it.
                    const tu = Math.min(texture.w - 1, Math.max(0, Math.floor(u * texture.w + (s > 0.5 ? -1e-4 : 1e-4) * Math.sign(ud[0] - ua[0]) + (t > 0.5 ? -1e-4 : 1e-4) * Math.sign(ub[0] - ua[0]))));
                    const tv = Math.min(texture.h - 1, Math.max(0, Math.floor(v * texture.h + (s > 0.5 ? -1e-4 : 1e-4) * Math.sign(ud[1] - ua[1]) + (t > 0.5 ? -1e-4 : 1e-4) * Math.sign(ub[1] - ua[1]))));
                    const from = (tv * texture.w + tu) * 4;
                    const alpha = texture.at[from + 3] / 255;
                    if (alpha < 0.1) continue;
                    deep[n] = z;
                    const to = n * 4;
                    const cover = thin ? alpha : 1;
                    const under = (at[to + 3] / 255) * (1 - cover);
                    const whole = cover + under;
                    at[to] = (texture.at[from] * r * cover + at[to] * under) / whole;
                    at[to + 1] = (texture.at[from + 1] * g * cover + at[to + 1] * under) / whole;
                    at[to + 2] = (texture.at[from + 2] * l * cover + at[to + 2] * under) / whole;
                    at[to + 3] = whole * 255;
                    if (shimmer) [shimmer[n * 2], shimmer[n * 2 + 1]] = [u, v];
                }
            }
        }
    }
    return { size: wide, at, shimmer };
}
