import type { Pack, Texture, Thing } from './pack.ts';
import type { Picture } from './draw.ts';

/** Puts the game's flat signs, its digits and its bars onto a field of points, in whole steps, so that every point of them stays square. */
export interface Field { w: number; h: number; at: Uint8ClampedArray }
export const field = (w: number, h: number): Field => ({ w, h, at: new Uint8ClampedArray(w * h * 4) });

export interface Part { texture: Texture; x: number; y: number; w: number; h: number }
const part = (texture: Texture | null, x = 0, y = 0, w = texture?.w ?? 0, h = texture?.h ?? 0): Part | null => (texture && x + w <= texture.w && y + h <= texture.h ? { texture, x, y, w, h } : null);

/** The first of these pictures this version has. */
export function sign(pack: Pack, ...names: (string | [string, number, number, number, number])[]): Part | null {
    for (const one of names) {
        const found = typeof one === 'string' ? part(pack.texture(one)) : part(pack.texture(one[0]), one[1], one[2], one[3], one[4]);
        if (found) return found;
    }
    return null;
}

/** x and y in points of the game, s: how many points of the field one of them is. With "only" the shape is filled with the colour. */
export function put(to: Field, one: Part | null, x: number, y: number, s: number, { colour, wide = one?.w ?? 0, only = false }: { colour?: number; wide?: number; only?: boolean } = {}): void {
    if (!one) return;
    const { texture } = one;
    for (let row = 0; row < one.h * s; row++) {
        for (let column = 0; column < wide * s; column++) {
            const [tx, ty] = [Math.round(x * s) + column, Math.round(y * s) + row];
            if (tx < 0 || ty < 0 || tx >= to.w || ty >= to.h) continue;
            const from = ((one.y + Math.floor(row / s)) * texture.w + one.x + Math.floor(column / s)) * 4;
            const alpha = texture.at[from + 3] / 255;
            if (alpha === 0) continue;
            const at = (ty * to.w + tx) * 4;
            const under = (to.at[at + 3] / 255) * (1 - alpha);
            for (let c = 0; c < 3; c++) {
                const value = (only ? 255 : texture.at[from + c]) * (colour === undefined ? 1 : ((colour >> (16 - c * 8)) & 255) / 255);
                to.at[at + c] = (value * alpha + to.at[at + c] * under) / (alpha + under);
            }
            to.at[at + 3] = (alpha + under) * 255;
        }
    }
}

export function fill(to: Field, x: number, y: number, w: number, h: number, s: number, colour: number): void {
    for (let row = y * s; row < (y + h) * s; row++) {
        for (let column = x * s; column < (x + w) * s; column++) {
            if (column >= 0 && row >= 0 && column < to.w && row < to.h) to.at.set([(colour >> 16) & 255, (colour >> 8) & 255, colour & 255, 255], (row * to.w + column) * 4);
        }
    }
}

/** A number in the letters of the game. Every digit is five points wide, and one is left free. */
export function digits(pack: Pack, to: Field, number: number, x: number, y: number, s: number, colour: number): void {
    [...String(number)].forEach((one, n) => put(to, sign(pack, ['font/ascii', Number(one) * 8, 24, 8, 8]), x + n * 6, y, s, { colour }));
}
export const wide = (number: number) => String(number).length * 6 - 1;

/** What the game writes over a thing in a bag: how many there are, and how far it is worn. */
export function over(pack: Pack, to: Field, { count = 1, damage = 0 }: Thing, most: number | undefined, s: number): void {
    // The thing itself begins one point inside its place.
    if (damage > 0 && most) {
        const left = Math.max(0, (most - damage) / most);
        const long = Math.max(0, Math.min(13, Math.round(13 - (damage * 13) / most)));
        // From green over yellow to red, at full strength.
        const colour = left > 0.5 ? (Math.round(255 * (2 - left * 2)) << 16) | 0xff00 : 0xff0000 | (Math.round(255 * left * 2) << 8);
        fill(to, 3, 14, 13, 2, s, 0);
        fill(to, 3, 14, long, 1, s, colour);
    }
    if (count > 1) {
        const x = 18 - String(count).length * 6;
        // The game has its shadow on one side only, on grey. On a light page white digits need an edge all around.
        for (const [a, b] of [[-1, 0], [0, -1], [1, 0], [0, 1], [1, 1]] as const) digits(pack, to, count, x + a, 10 + b, s, 0x3f3f3f);
        digits(pack, to, count, x, 10, s, 0xffffff);
    }
}

/**
 * The shimmer of enchanted things: a picture of streaks, laid over the thing far too large and slowly moving, added to its colours.
 * Until 1.14 it was two such pictures in purple, one against the other.
 */
export function shimmer(pack: Pack, picture: Picture, to: Field, left: number, top: number, millis: number): void {
    const { shimmer: at, size } = picture;
    const old = pack.data < 2225;
    const streaks = pack.texture('misc/enchanted_glint_item') ?? pack.texture('misc/enchanted_item_glint');
    if (!at || !streaks) return;
    const t = millis * (old ? 1 : 4);
    // Which part of the streaks a point sees: turned, eight times as large as the whole sheet of pictures, on which a thing takes a 64th.
    const ways = old
        ? [{ turn: (-50 * Math.PI) / 180, x: (t % 3000) / 3000, y: 0 }, { turn: (10 * Math.PI) / 180, x: -(t % 4873) / 4873, y: 0 }]
        : [{ turn: Math.PI / 18, x: -(t % 110_000) / 110_000, y: (t % 30_000) / 30_000 }];
    const strong = pack.data >= 3337 ? 0.75 : 1;
    const tint = old ? [128 / 255, 64 / 255, 204 / 255] : [strong, strong, strong];
    const { w, h, at: points } = streaks;
    for (const way of ways) {
        const [cos, sin] = [Math.cos(way.turn), Math.sin(way.turn)];
        for (let n = 0; n < size * size; n++) {
            const u = at[n * 2];
            if (u < 0) continue;
            const [a, b] = [u / 8, at[n * 2 + 1] / 8];
            const x = (cos * a - sin * b + way.x) * w - 0.5;
            const y = (sin * a + cos * b + way.y) * h - 0.5;
            const [x0, y0] = [Math.floor(x), Math.floor(y)];
            const [fx, fy] = [x - x0, y - y0];
            const goal = ((top + Math.floor(n / size)) * to.w + left + (n % size)) * 4;
            const [l, r] = [((x0 % w) + w) % w, (((x0 + 1) % w) + w) % w];
            const [o, d] = [((y0 % h) + h) % h, (((y0 + 1) % h) + h) % h];
            for (let c = 0; c < 3; c++) {
                const streak = ((points[(o * w + l) * 4 + c] * (1 - fx) + points[(o * w + r) * 4 + c] * fx) * (1 - fy) + (points[(d * w + l) * 4 + c] * (1 - fx) + points[(d * w + r) * 4 + c] * fx) * fy) / 255 * tint[c];
                to.at[goal + c] += streak * streak * 255;
            }
        }
    }
}
