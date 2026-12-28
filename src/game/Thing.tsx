import { useCallback } from 'react';
import { useUuid } from '../api';
import { signOf, Sign } from '../things';
import { useWords } from '../words';
import { Canvas, type Drawing } from './Canvas';
import { shimmers } from './colours.ts';
import { draw as paint, type Picture } from './draw.ts';
import { field, over, put, shimmer, sign } from './lay.ts';
import { oldModel } from './old.ts';
import { short, type Pack, type Thing as Told } from './pack.ts';
import { head, useGame, useHeads, type Why } from './state';

/** Pictures that were drawn once, for this version and in this size. */
const drawn = new Map<string, Picture | null>();
function picture(pack: Pack, thing: Told, size: number, shines: boolean, uuid: string, heads: number): Picture | null {
    const look = thing.look;
    const key = [pack.version, size, shines, thing.id, thing.damage && look?.most ? thing.damage >= look.most - 1 : '', look ? JSON.stringify(look) : '', look?.skin || look?.who ? heads : ''].join('|');
    let found = drawn.get(key);
    if (found === undefined) {
        if (drawn.size > 500) drawn.delete(drawn.keys().next().value!);
        found = paint(pack, thing, size, shines, (skin) => head(uuid, skin));
    } else {
        drawn.delete(key);
    }
    drawn.set(key, found);
    return found;
}

/** Whether this version of the game has a picture for it. Things of mods have none. */
export const known = (pack: Pack, thing: Told) => (pack.old ? oldModel(pack, thing) !== null && pack.models[oldModel(pack, thing)!] !== undefined : short(thing.id) in pack.defs || `item/${short(thing.id)}` in pack.models) && (!thing.id.includes(':') || thing.id.startsWith('minecraft:') || /^\d+$/.test(thing.id));

/** One thing as it lies in a bag. In a place of a bag ("slot") the game writes the number and the wear over it. */
export function Thing({ thing, slot = false, name, most }: { thing: Told; slot?: boolean; name?: string; most?: number }) {
    const game = useGame();
    const uuid = useUuid();
    const heads = useHeads();
    const pack = game.state === 'ready' ? game.pack : null;
    const has = pack !== null && known(pack, thing);
    const told = JSON.stringify([thing.id, thing.count, thing.damage, thing.enchantments?.length, thing.look]);
    const draw = useCallback((step: number): Drawing | null => {
        const [id, count, damage, magic, look] = JSON.parse(told) as [string, number | undefined, number | undefined, number | undefined, Told['look']];
        const one: Told = { id, count, damage, look, enchantments: magic ? Array(magic).fill(null) : undefined };
        if (!pack) return null;
        const shines = shimmers(pack, one);
        const edge = slot ? step : 0;
        const wide = (slot ? 18 : 16) * step;
        const made = picture(pack, one, 16 * step, shines, uuid, heads);
        if (!made) return null;
        const whole = (millis: number | null) => {
            const to = field(wide, wide);
            for (let row = 0; row < made.size; row++) to.at.set(made.at.subarray(row * made.size * 4, (row + 1) * made.size * 4), ((row + edge) * wide + edge) * 4);
            if (millis !== null) shimmer(pack, made, to, edge, edge, millis);
            if (slot) over(pack, to, one, look?.most ?? most, step);
            return to.at;
        };
        return { w: wide, h: wide, at: whole(shines ? performance.now() : null), moves: shines ? whole : undefined };
    }, [pack, told, slot, uuid, heads, most]);
    if (game.state === 'waiting') return <span className='plrs-thing' data-waits title={name} />;
    if (!has) return <Sign id={thing.id} />;
    return <Canvas className='plrs-thing plrs-drawn' wide={slot ? 18 : 16} high={slot ? 18 : 16} draw={draw} name={name} />;
}

const outlines: Record<string, string[]> = { 'armor.head': ['helmet', 'iron_helmet'], 'armor.chest': ['chestplate', 'iron_chestplate'], 'armor.legs': ['leggings', 'iron_leggings'], 'armor.feet': ['boots', 'iron_boots'], 'weapon.offhand': ['shield', 'shield'] };
/** What belongs into an empty place, in outline. */
export function Outline({ place }: { place: string }) {
    const game = useGame();
    const pack = game.state === 'ready' ? game.pack : null;
    const [name, own] = outlines[place];
    const found = pack && sign(pack, `gui/sprites/container/slot/${name}`, `item/empty_armor_slot_${name}`, `items/empty_armor_slot_${name}`);
    const draw = useCallback((step: number): Drawing => {
        const to = field(18 * step, 18 * step);
        // The game's dark outline is made for its grey bag. This grey is seen on light and on dark cards.
        put(to, found, 1, 1, step, { colour: 0x8b8b8b, only: true });
        return to;
    }, [found]);
    if (game.state === 'waiting') return null;
    // Minecraft 1.8 had no such place for the other hand, and no picture for it.
    return found ? <Canvas className='plrs-thing plrs-drawn plrs-outline' wide={18} high={18} draw={draw} /> : pack ? null : <Sign id={own} />;
}

/** In one quiet sentence why some or all things are drawn signs. */
export function WhySigns({ things }: { things: Told[] }) {
    const { t } = useWords();
    const game = useGame();
    const why: Why | 'waiting' | 'mod' | null = game.state === 'off' ? game.why : game.state === 'waiting' ? 'waiting' : things.some((one) => !known(game.pack, one)) ? 'mod' : null;
    return why && things.length > 0 ? <p className='plrs-quiet plrs-why-signs' role={why === 'waiting' ? 'status' : undefined}>{t(`pictures_${why}`)}</p> : null;
}

export const unknown = (id: string) => signOf(id).sign === 'unknown';
