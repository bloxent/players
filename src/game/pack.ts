/** What the panel took out of the game's own file: models, what says which thing has which, and the points of the textures. php/Pictures/Jar.php writes it. */

export type Three = [number, number, number];
export interface Face { uv?: [number, number, number, number]; texture?: string; rotation?: number; tintindex?: number; cullface?: string }
export interface Element { from: Three; to: Three; rotation?: { origin?: Three; axis?: 'x' | 'y' | 'z'; angle?: number; rescale?: boolean; x?: number; y?: number; z?: number }; faces: Record<string, Face> }
export interface Turned { rotation?: Three; translation?: Three; scale?: Three }
export interface Model { parent?: string; light?: 'front' | 'side'; gui?: Turned; textures?: Record<string, string>; particle?: string; elements?: Element[]; overrides?: [Record<string, number>, string][] }
export type Def = Record<string, unknown> & { type?: string };

/** What of a thing changes how it looks. php/Pictures/Look.php writes it. */
export interface Look {
    data?: number; dye?: number; potion?: string; colour?: number; effects?: [string, number][]; base?: number; patterns?: [string, number][]; skin?: string; who?: string; trim?: string; loaded?: 'arrow' | 'rocket';
    stars?: number[]; map?: number; state?: Record<string, string>; lodestone?: boolean; sherds?: (string | null)[]; being?: string; model?: string; most?: number; glint?: number;
}
export interface Thing { id: string; count?: number; damage?: number; enchantments?: unknown[]; look?: Look }

/** Points of a texture: four bytes each, from the top. */
export interface Texture { w: number; h: number; at: Uint8Array | Uint8ClampedArray }

export interface Pack {
    version: string;
    /** The number of the version's data; 0 before 1.14. */
    data: number;
    things: string[];
    defs: Record<string, Def>;
    models: Record<string, Model>;
    trims: { from: string; of: Record<string, string> } | null;
    advances: Record<string, { icon: { id: string; look?: Look }; frame: string }>;
    grass: number;
    /** Before 1.13: a number beside the id said which kind it is. */
    old: boolean;
    texture: (name: string) => Texture | null;
}

export const FORMAT = 1;

export function open(bytes: Uint8Array): Pack {
    const long = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength).getUint32(4, true);
    if (String.fromCharCode(...bytes.subarray(0, 4)) !== 'PLRP' || 8 + long > bytes.length) throw new Error('Not a pack');
    const head = JSON.parse(new TextDecoder().decode(bytes.subarray(8, 8 + long)));
    const points = bytes.subarray(8 + long);
    const textures = new Map<string, [number, number, number]>(Object.entries(head.textures));
    const made = new Map<string, Texture | null>();
    const texture = (name: string): Texture | null => {
        let found = made.get(name);
        if (found === undefined) {
            const at = textures.get(name);
            found = at ? { w: at[0], h: at[1], at: points.subarray(at[2], at[2] + at[0] * at[1] * 4) } : trimmed(name, head.trims, texture);
            made.set(name, found);
        }
        return found;
    };
    return { ...head, old: head.things.length === 0, texture };
}

/** "trims/items/helmet_trim_quartz" is no file: the greys of "helmet_trim" are exchanged for the colours of quartz. */
function trimmed(name: string, trims: Pack['trims'], texture: (name: string) => Texture | null): Texture | null {
    if (!trims || !name.startsWith('trims/items/')) return null;
    const of = Object.keys(trims.of).filter((one) => name.endsWith(`_${one}`)).sort((a, b) => b.length - a.length)[0];
    const [plain, from, to] = of ? [texture(name.slice(0, -of.length - 1)), texture(trims.from), texture(trims.of[of])] : [];
    if (!plain || !from || !to) return null;
    const at = new Uint8Array(plain.at);
    for (let n = 0; n < at.length; n += 4) {
        if (at[n + 3] === 0) continue;
        for (let c = 0; c < from.w * from.h; c++) {
            if (from.at[c * 4] === at[n] && from.at[c * 4 + 1] === at[n + 1] && from.at[c * 4 + 2] === at[n + 2]) {
                at.set(to.at.subarray(c * 4, c * 4 + 3), n);
                break;
            }
        }
    }
    return { w: plain.w, h: plain.h, at };
}

export const short = (id: string) => id.replace(/^minecraft:/, '');

const misty = new WeakMap<object, boolean>();
/** Whether some points let a part of what is behind them through. */
export function mist(texture: Texture): boolean {
    let found = misty.get(texture);
    if (found === undefined) {
        found = false;
        for (let n = 3; n < texture.at.length && !found; n += 4) found = texture.at[n] > 25 && texture.at[n] < 250;
        misty.set(texture, found);
    }
    return found;
}
