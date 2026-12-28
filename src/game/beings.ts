import type { Pack, Texture, Thing } from './pack.ts';
import { short } from './pack.ts';
import { dyeOf, DYES } from './colours.ts';
import type { Surface } from './solve.ts';
import { after, degrees, facing, move, point, size, still, turn, type Matrix } from './space.ts';

/**
 * Things the game draws with code of its own and not with a model: chests, beds, heads, banners, shields and so on. Each is a few boxes with a
 * place in a texture of a being. The measures are those of the game, in sixteenths of a block.
 */
type Box = [u: number, v: number, x: number, y: number, z: number, w: number, h: number, d: number, more?: { grow?: number; mirror?: boolean; only?: string }];
const n16 = (m: Matrix): Matrix => m.map((one, n) => (n % 4 === 3 ? one / 16 : one));
const pose = (x: number, y: number, z: number, xr = 0, yr = 0, zr = 0): Matrix => after(move(x, y, z), turn('z', zr), turn('y', yr), turn('x', xr));

function box(at: Matrix, texture: Texture, wide: number, high: number, [u, v, x, y, z, w, h, d, { grow = 0, mirror = false, only } = {}]: Box, tint?: number): Surface[] {
    let [x0, x1] = [x - grow, x + w + grow];
    if (mirror) [x0, x1] = [x1, x0];
    const [y0, y1, z0, z1] = [y - grow, y + h + grow, z - grow, z + d + grow];
    const [a, b, c, e] = [[x0, y0, z0], [x1, y0, z0], [x1, y1, z0], [x0, y1, z0]];
    const [f, g, i, j] = [[x0, y0, z1], [x1, y0, z1], [x1, y1, z1], [x0, y1, z1]];
    const side = mirror ? -1 : 1;
    const all: [string, number[][], number, number, number, number, number[]][] = [
        ['down', [g, f, a, b], u + d, v, u + d + w, v + d, [0, -1, 0]], ['up', [c, e, j, i], u + d + w, v + d, u + d + w + w, v, [0, 1, 0]], ['west', [a, f, j, e], u, v + d, u + d, v + d + h, [-side, 0, 0]],
        ['north', [b, a, e, c], u + d, v + d, u + d + w, v + d + h, [0, 0, -1]], ['east', [g, b, c, i], u + d + w, v + d, u + d + w + d, v + d + h, [side, 0, 0]], ['south', [f, g, i, j], u + d + w + d, v + d, u + d + w + d + w, v + d + h, [0, 0, 1]],
    ];
    const m = n16(at);
    return all.filter(([name]) => !only || only === name).map(([, corners, u1, v1, u2, v2, out]) => ({
        corners: corners.map((one) => point(m, one.map((n) => n / 16))), uv: [[u2 / wide, v1 / high], [u1 / wide, v1 / high], [u1 / wide, v2 / high], [u2 / wide, v2 / high]], out: facing(at, out), texture, tint,
    }));
}

/** What the game does with each before it draws it, where the files of the version do not say it (before 26.1). */
const headed = after(move(8, 0, 8), size(1, -1, -1));
const usual: Record<string, Matrix> = {
    shulker_box: after(move(8, 1.4995 * 16, 8), size(0.9995, -0.9995, -0.9995)), banner: after(move(8, 0, 8), size(2 / 3, -2 / 3, -2 / 3)), conduit: move(8, 8, 8), shield: size(1, -1, -1), head: headed, player_head: headed,
    copper_golem_statue: after(move(8, 0, 8), size(1, 1, 1)),
};

export type Special = { type: string; name?: string; pose?: string };

/** @param said whether the version's own files say where it stands, so that nothing is done twice */
export function being(pack: Pack, thing: Thing, what: Special, said: boolean, faces?: (skin: string) => Texture | null): Surface[] {
    const type = short(what.type);
    const at = said ? still : (usual[type] ?? still);
    const look = thing.look ?? {};
    const find = (...names: string[]) => names.map((one) => pack.texture(one)).find(Boolean) ?? null;
    const boxes = (texture: Texture | null, wide: number, high: number, where: Matrix, ...all: Box[]) => (texture ? all.flatMap((one) => box(after(at, where), texture, wide, high, one)) : []);
    const steve = () => (look.skin && faces?.(look.skin)) || (look.who && faces?.(look.who)) || find('entity/player/slim/steve', 'entity/steve');

    switch (type) {
        case 'chest': {
            const texture = find(`entity/chest/${short(what.name ?? 'normal')}`);
            if (pack.data >= 2225) return [...boxes(texture, 64, 64, still, [0, 19, 1, 0, 1, 14, 10, 14]), ...boxes(texture, 64, 64, move(0, 9, 1), [0, 0, 1, 0, 0, 14, 5, 14], [0, 0, 7, -2, 14, 2, 4, 1])];
            // Until 1.14 it stood on its head in its picture.
            const down = after(move(0, 16, 16), size(1, -1, -1));
            return [...boxes(texture, 64, 64, after(down, move(1, 6, 1)), [0, 19, 0, 0, 0, 14, 10, 14]), ...boxes(texture, 64, 64, after(down, move(1, 7, 15)), [0, 0, 0, -5, -14, 14, 5, 14]), ...boxes(texture, 64, 64, after(down, move(8, 7, 15)), [0, 0, -1, -2, -15, 2, 4, 1])];
        }
        case 'shulker_box': return boxes(find(`entity/shulker/${short(what.name ?? 'shulker')}`), 64, 64, move(0, 24, 0), [0, 0, -8, -16, -8, 16, 12, 16], [0, 28, -8, -8, -8, 16, 8, 16]);
        case 'bed': {
            const texture = find(`entity/bed/${short(what.name ?? 'red')}`);
            const half = (z: number) => after(move(0, 9, z), turn('x', degrees(90)), move(8, 8, 8), turn('z', degrees(180)), move(-8, -8, -8));
            const legs = (where: Matrix, all: [number, number, number, number, number][]) => all.flatMap(([v, x, z, xr, zr]) => boxes(texture, 64, 64, after(where, pose(0, 0, 0, degrees(xr), 0, degrees(zr))), [50, v, x, 6, z, 3, 3, 3]));
            return [
                ...boxes(texture, 64, 64, half(0), [0, 0, 0, 0, 0, 16, 16, 6]), ...legs(half(0), [[6, 0, 0, 90, 90], [18, -16, 0, 90, 180]]),
                ...boxes(texture, 64, 64, half(-16), [0, 22, 0, 0, 0, 16, 16, 6]), ...legs(half(-16), [[0, 0, -16, 90, 0], [12, -16, -16, 90, 270]]),
            ];
        }
        case 'conduit': return boxes(find('entity/conduit/base'), 32, 16, still, [0, 0, -3, -3, -3, 6, 6, 6]);
        case 'banner': {
            const base = find('entity/banner_base', 'entity/banner/banner_base');
            const flag = pose(0, -44, 0, -0.0025 * Math.PI);
            const cloth: Box = [0, 0, -10, 0, -2, 20, 40, 1];
            return [...boxes(base, 64, 64, still, [44, 0, -1, -42, -1, 2, 42, 2], [0, 42, -10, -44, -1, 20, 2, 2]), ...boxes(base, 64, 64, flag, cloth), ...patterned(pack, 'banner', DYES.indexOf(what.name ?? 'white'), look.patterns, base).flatMap(([texture, tint]) => box(after(at, flag), texture, 64, 64, cloth, tint))];
        }
        case 'shield': {
            const own = look.base !== undefined || (look.patterns?.length ?? 0) > 0;
            const base = own ? find('entity/shield_base', 'entity/shield/shield_base') : find('entity/shield_base_nopattern', 'entity/shield/shield_base_nopattern');
            const plate: Box = [0, 0, -6, -11, -2, 12, 22, 1];
            return [...boxes(base, 64, 64, still, plate, [26, 0, -1, -3, -1, 2, 6, 6]), ...(own ? patterned(pack, 'shield', look.base ?? 0, look.patterns, base).flatMap(([texture, tint]) => box(at, texture, 64, 64, plate, tint)) : [])];
        }
        case 'decorated_pot': {
            const base = find('entity/decorated_pot/decorated_pot_base');
            const sides = (look.sherds ?? []).map((one) => (one && short(one) !== 'brick' ? find(`entity/decorated_pot/${short(one).replace(/_sherd$/, '_pattern')}`) : null));
            const plain = find('entity/decorated_pot/decorated_pot_side');
            const side: Box = [1, 0, 0, 0, 0, 14, 16, 0, { only: 'north' }];
            return [
                ...boxes(base, 32, 32, pose(0, 37, 16, Math.PI), [0, 0, 4, 17, 4, 8, 3, 8, { grow: -0.1 }], [0, 5, 5, 20, 5, 6, 1, 6, { grow: 0.2 }]),
                ...boxes(base, 32, 32, move(1, 16, 1), [-14, 13, 0, 0, 0, 14, 0, 14]), ...boxes(base, 32, 32, move(1, 0, 1), [-14, 13, 0, 0, 0, 14, 0, 14]),
                ...boxes(sides[0] ?? plain, 16, 16, pose(15, 16, 1, 0, 0, Math.PI), side), ...boxes(sides[1] ?? plain, 16, 16, pose(1, 16, 1, 0, -Math.PI / 2, Math.PI), side),
                ...boxes(sides[2] ?? plain, 16, 16, pose(15, 16, 15, 0, Math.PI / 2, Math.PI), side), ...boxes(sides[3] ?? plain, 16, 16, pose(1, 16, 15, Math.PI), side),
            ];
        }
        case 'player_head': return boxes(steve(), 64, 64, still, [0, 0, -4, -8, -4, 8, 8, 8], [32, 0, -4, -8, -4, 8, 8, 8, { grow: 0.25 }]);
        case 'head': {
            const kind = short(what.name ?? 'skeleton');
            const head: Box = [0, 0, -4, -8, -4, 8, 8, 8];
            if (kind === 'player') return being(pack, thing, { type: 'player_head' }, said, faces);
            if (kind === 'zombie') return boxes(find('entity/zombie/zombie'), 64, 64, still, head, [32, 0, -4, -8, -4, 8, 8, 8, { grow: 0.25 }]);
            if (kind === 'piglin') {
                const texture = find('entity/piglin/piglin');
                return [...boxes(texture, 64, 64, still, [0, 0, -5, -8, -4, 10, 8, 8], [31, 1, -2, -4, -5, 4, 4, 1], [2, 4, 2, -2, -5, 1, 2, 1], [2, 0, -3, -2, -5, 1, 2, 1]), ...boxes(texture, 64, 64, pose(4.5, -6, 0, 0, 0, -0.7), [51, 6, 0, 0, -2, 1, 5, 4]), ...boxes(texture, 64, 64, pose(-4.5, -6, 0, 0, 0, 0.7), [39, 6, -1, 0, -2, 1, 5, 4])];
            }
            if (kind === 'dragon') {
                const texture = find('entity/enderdragon/dragon');
                const all = after(move(0, -7.986666 * 0.75, 0), size(0.75));
                return [
                    ...boxes(texture, 256, 256, all, [176, 44, -6, -1, -24, 12, 5, 16], [112, 30, -8, -8, -10, 16, 16, 16], [0, 0, -5, -12, -4, 2, 4, 6, { mirror: true }], [112, 0, -5, -3, -22, 2, 2, 4, { mirror: true }], [0, 0, 3, -12, -4, 2, 4, 6], [112, 0, 3, -3, -22, 2, 2, 4]),
                    ...boxes(texture, 256, 256, after(all, pose(0, 4, -8, 0.2)), [176, 65, -6, 0, -16, 12, 4, 16]),
                ];
            }
            return boxes(find(kind === 'creeper' ? 'entity/creeper/creeper' : `entity/skeleton/${kind}`), 64, 32, still, head);
        }
        case 'copper_golem_statue': {
            const texture = find(short(what.name ?? 'textures/entity/copper_golem/copper_golem.png').replace(/^textures\/|\.png$/g, ''));
            return (statues[what.pose ?? 'standing'] ?? statues.standing).flatMap(([where, ...all]) => boxes(texture, 64, 64, after(turn('z', Math.PI), where), ...all));
        }
        default: return [];
    }
}

/** The cloth in its colour, and over it each pattern in its own. */
function patterned(pack: Pack, folder: 'banner' | 'shield', base: number, patterns: [string, number][] = [], under: Texture | null): [Texture, number][] {
    return [['base', base] as [string, number], ...patterns].flatMap(([name, dye]) => {
        const texture = pack.texture(`entity/${folder}/${short(name)}`);
        if (!texture) return [];
        return [[pack.data >= 2225 || !under ? texture : masked(texture, under), dyeOf(pack, dye)] as [Texture, number]];
    });
}

/** Until 1.14 the red of a pattern said how much of it is seen, and the cloth below gave the light and shade. */
function masked(pattern: Texture, under: Texture): Texture {
    const at = new Uint8Array(under.at.slice(0, under.w * under.h * 4));
    for (let y = 0; y < under.h; y++) {
        for (let x = 0; x < under.w; x++) {
            const from = (Math.floor((y * pattern.h) / under.h) * pattern.w + Math.floor((x * pattern.w) / under.w)) * 4;
            at[(y * under.w + x) * 4 + 3] = pattern.at[from + 3] ? pattern.at[from] : 0;
        }
    }
    return { w: under.w, h: under.h, at };
}

const thin = { grow: -0.015 };
const antenna: Box[] = [[37, 8, -1, -9, -1, 2, 4, 2, thin], [37, 0, -2, -13, -2, 4, 4, 4, thin]];
/** The four ways a copper golem can stand when it has become a statue. */
const statues: Record<string, [Matrix, ...Box[]][]> = {
    standing: [
        [move(0, -5, 0), [0, 15, -4, -6, -3, 8, 6, 6]], [move(0, -11, 0), [0, 0, -4, -5, -5, 8, 5, 10, { grow: 0.015 }], [56, 0, -1, -2, -6, 2, 3, 2], ...antenna],
        [move(-4, -11, 0), [36, 16, -3, -1, -2, 3, 10, 4]], [move(4, -11, 0), [50, 16, 0, -1, -2, 3, 10, 4]], [move(0, -5, 0), [0, 27, -4, 0, -2, 4, 5, 4], [16, 27, 0, 0, -2, 4, 5, 4]],
    ],
    running: [
        [after(move(-1.064, -5, 0), pose(1.1, 0.1, 0.7, 0.1204, -0.0064, -0.0779)), [0, 15, -4.02, -6.116, -3.5, 8, 6, 6]],
        [move(-0.364, -10.6, -1.8), [0, 0, -4, -5.1, -5, 8, 5, 10], [56, 0, -1.02, -2.1, -6, 2, 3, 2], [37, 8, -1.02, -9.1, -1, 2, 4, 2, thin], [37, 0, -2, -13.1, -2, 4, 4, 4, thin]],
        [after(move(-5.064, -11, 0), pose(0.7, -0.248, -1.62, 1.0036)), [36, 16, -3.052, -1.11, -2.036, 3, 10, 4]], [after(move(2.936, -11, 0), pose(0.732, 0, 0, -0.8715, -0.0535, -0.0449)), [50, 16, 0.032, -1.1, -2, 3, 10, 4]],
        [after(move(-3.064, -5, 0), pose(1.048, 0, -0.9, -0.8727)), [0, 27, -1.856, -0.1, -1.09, 4, 5, 4]], [after(move(0.936, -5, 0), pose(1, 0, 0, 0.7854)), [16, 27, -2.088, -0.1, -2, 4, 5, 4]],
    ],
    sitting: [
        [move(0, -3, 2.325), [3, 19, -3, -4, -4.525, 6, 1, 6], [0, 15, -4, -3, -3.525, 8, 6, 6]], [after(move(0, -3, 2.325), pose(0, -1, -4.325, 0, 0, -3.1416)), [3, 18, -4, -3, -2.2, 8, 6, 3]],
        [move(0, -9, 2.125), [37, 8, -1, -7, -3.3, 2, 4, 2, thin], [37, 0, -2, -11, -4.3, 4, 4, 4, thin], [0, 0, -4, -3, -7.325, 8, 5, 10], [56, 0, -1, 0, -8.325, 2, 3, 2]],
        [after(pose(-4, -8.6, 0.525, 0.4363), pose(0, 0.0893, 0.1198, -1.0472)), [36, 16, -3.075, -0.9733, -1.9966, 3, 10, 4]], [after(pose(4, -8.6, 0.625, 0.4363), pose(0, -0.0015, -0.0808, -1.0472)), [50, 16, 0.075, -1.0443, -1.8997, 3, 10, 4]],
        [after(move(-2.1, -2.1, -2.075), pose(0.05, -1.9, 1.075, -1.5708)), [0, 27, -2, 0.975, 0, 4, 5, 4]], [after(move(2, -2, -2.075), pose(0.05, -2, 1.075, -1.5708)), [16, 27, -2, 0.975, 0, 4, 5, 4]],
    ],
    star: [
        [move(0, -5, 0), [0, 15, -4, -6, -3, 8, 6, 6]], [move(0, -11, 0), [0, 0, -4, -5, -5, 8, 5, 10], [56, 0, -1, -2, -6, 2, 3, 2], ...antenna],
        [after(move(-4, -11, 0), pose(1, 1, 0, 0, 0, 1.9199)), [36, 16, -1.5, -5, -2, 3, 10, 4]], [after(move(4, -11, 0), pose(-1, 1, 0, 0, 0, -1.9199)), [50, 16, -1.5, -5, -2, 3, 10, 4]],
        [after(move(-3, -5, 0), pose(0.35, 2, 0.01, 0, 0, 0.2618)), [0, 27, -2, -2.5, -2, 4, 5, 4]], [after(move(1, -5, 0), pose(1.65, 2, 0, 0, 0, -0.2618)), [16, 27, -2, -2.5, -2, 4, 5, 4]],
    ],
};
