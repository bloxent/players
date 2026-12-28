import { useCallback } from 'react';
import type { Item } from '../api';
import { Canvas, type Drawing } from './Canvas';
import { effectName } from './colours.ts';
import { digits, field, put, sign, wide } from './lay.ts';
import { short, type Pack } from './pack.ts';
import { draw as paint } from './draw.ts';
import { useGame } from './state';

const hud = (name: string) => `gui/sprites/hud/${name}`;
const icons = (x: number, y: number): [string, number, number, number, number] => ['gui/icons', x, y, 9, 9];
/** Kinds of a row of ten: what is always there, and what lies over it, whole and half. */
type Kind = { under: [string, number, number]; full: [string, number, number]; half: [string, number, number] };
const hearts = (name: string, x: number): Kind => ({ under: ['heart/container', 16, 0], full: [`heart/${name}full`, x, 0], half: [`heart/${name}half`, x + 9, 0] });
const kinds: Record<string, Kind> = {
    heart: hearts('', 52), poisoned: hearts('poisoned_', 88), withered: hearts('withered_', 124),
    food: { under: ['food_empty', 16, 27], full: ['food_full', 52, 27], half: ['food_half', 61, 27] }, hunger: { under: ['food_empty_hunger', 133, 27], full: ['food_full_hunger', 88, 27], half: ['food_half_hunger', 97, 27] },
    armour: { under: ['armor_empty', 16, 9], full: ['armor_full', 34, 9], half: ['armor_half', 25, 9] },
};

/** The game's own row of signs, each for two points, ten beside each other. The number stands beside it for everybody who cannot see it. */
export function Row({ kind, value, most }: { kind: keyof typeof kinds; value: number; most: number }) {
    const game = useGame();
    const pack = game.state === 'ready' ? game.pack : null;
    const many = Math.min(40, Math.max(1, Math.ceil(most / 2)));
    const points = Math.ceil(value * (most > 80 ? 80 / most : 1));
    const lines = Math.ceil(many / 10);
    const draw = useCallback((step: number): Drawing => {
        const to = field(81 * step, (lines * 10 - 1) * step);
        if (!pack) return to;
        const [under, full, half] = (['under', 'full', 'half'] as const).map((one) => { const [name, x, y] = kinds[kind][one]; return sign(pack, hud(name), icons(x, y)); });
        const food = kind === 'food' || kind === 'hunger';
        for (let n = 0; n < many; n++) {
            // Food is eaten away from the left, hearts from the right. More hearts stand above.
            const x = (food ? 9 - (n % 10) : n % 10) * 8;
            const y = (lines - 1 - Math.floor(n / 10)) * 10;
            // A row with armour shows either the empty, the half or the whole sign, never one over the other.
            const left = points - n * 2;
            if (kind !== 'armour' || left <= 0) put(to, under, x, y, step);
            if (left >= 2) put(to, full, x, y, step);
            else if (left === 1) put(to, half, x, y, step);
        }
        return to;
    }, [pack, kind, many, points, lines]);
    return <Canvas className='plrs-row-drawn' wide={81} high={lines * 10 - 1} draw={draw} />;
}

/** The bar of experience with the level over it. */
export function Experience({ level, bar }: { level: number; bar: number }) {
    const game = useGame();
    const pack = game.state === 'ready' ? game.pack : null;
    const draw = useCallback((step: number): Drawing => {
        const to = field(182 * step, 12 * step);
        if (!pack) return to;
        put(to, sign(pack, hud('experience_bar_background'), ['gui/icons', 0, 64, 182, 5]), 0, 7, step);
        put(to, sign(pack, hud('experience_bar_progress'), ['gui/icons', 0, 69, 182, 5]), 0, 7, step, { wide: Math.min(182, Math.floor(bar * 183)) });
        if (level > 0) {
            const x = Math.floor((182 - wide(level)) / 2);
            for (const [a, b] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) digits(pack, to, level, x + a, 1 + b, step, 0);
            digits(pack, to, level, x, 1, step, 0x80ff20);
        }
        return to;
    }, [pack, level, bar]);
    return <Canvas className='plrs-xp-drawn' wide={182} high={12} draw={draw} />;
}

/** Where the sign of an effect stood on the one sheet there was until 1.13. */
const sheet: Record<string, number> = {
    speed: 0, slowness: 1, haste: 2, mining_fatigue: 3, strength: 4, weakness: 5, poison: 6, regeneration: 7, invisibility: 8, hunger: 9, jump_boost: 10, nausea: 11, night_vision: 12, blindness: 13, resistance: 14, fire_resistance: 15,
    water_breathing: 16, wither: 17, absorption: 18, levitation: 19, glowing: 20, luck: 21, unluck: 22, health_boost: 23,
};
const effectSign = (pack: Pack, id: string) => {
    const name = short(effectName(id));
    const n = sheet[name];
    return sign(pack, `mob_effect/${name}`, ...(n === undefined || pack.data >= 1900 ? [] : [['gui/container/inventory', (n % 8) * 18, 198 + Math.floor(n / 8) * 18, 18, 18] as [string, number, number, number, number]]));
};
export function EffectSign({ id }: { id: string }) {
    const game = useGame();
    const found = game.state === 'ready' ? effectSign(game.pack, id) : null;
    const draw = useCallback((step: number): Drawing => { const to = field(18 * step, 18 * step); put(to, found, 0, 0, step); return to; }, [found]);
    // Effects that are over at once have no sign, and those of mods none here.
    return game.state === 'off' ? null : <span className='plrs-effect-sign'>{found && <Canvas wide={18} high={18} draw={draw} />}</span>;
}

const frames: Record<string, number> = { task: 0, challenge: 26, goal: 52 };
/** The thing that stands for an advancement, in the game's frame. */
export function AdvanceSign({ id, done }: { id: string; done: boolean }) {
    const game = useGame();
    const pack = game.state === 'ready' ? game.pack : null;
    const one = pack?.advances[id];
    const draw = useCallback((step: number): Drawing => {
        const to = field(26 * step, 26 * step);
        if (!pack || !one) return to;
        put(to, sign(pack, `gui/sprites/advancements/${one.frame}_frame_${done ? '' : 'un'}obtained`, ['gui/advancements/widgets', frames[one.frame] ?? 0, done ? 128 : 154, 26, 26]), 0, 0, step);
        const icon = paint(pack, one.icon, 16 * step);
        icon && put(to, { texture: { w: icon.size, h: icon.size, at: icon.at }, x: 0, y: 0, w: icon.size, h: icon.size }, 5 * step, 5 * step, 1);
        return to;
    }, [pack, one, done]);
    return game.state === 'off' ? null : <span className='plrs-advance-sign'>{one && <Canvas wide={26} high={26} draw={draw} />}</span>;
}

/** How much of the game's armour somebody wears, up to 20. Null: something is worn that nobody here knows the worth of. */
const worth: Record<string, number[]> = { leather: [1, 3, 2, 1], copper: [2, 4, 3, 1], chainmail: [2, 5, 4, 1], iron: [2, 6, 5, 2], golden: [2, 5, 3, 1], diamond: [3, 8, 6, 3], netherite: [3, 8, 6, 3], turtle: [2, 0, 0, 0] };
export function armour(worn: Item[] = []): number | null {
    let all = 0;
    for (const { id } of worn.filter((item) => item.on !== 'offhand')) {
        if (/^minecraft:(elytra|carved_pumpkin|pumpkin|\w+_(head|skull)|skull)$/.test(id)) continue;
        const [, of, part] = /^minecraft:([a-z]+)_(helmet|chestplate|leggings|boots)$/.exec(id) ?? [];
        if (!worth[of]) return null;
        all += worth[of][['helmet', 'chestplate', 'leggings', 'boots'].indexOf(part)];
    }
    return Math.min(20, all);
}
