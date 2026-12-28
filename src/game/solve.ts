import { being, type Special } from './beings.ts';
import { oldTint, potionColour, starColour } from './colours.ts';
import { oldModel } from './old.ts';
import { mist, short, type Def, type Element, type Face, type Look, type Model, type Pack, type Texture, type Thing, type Turned } from './pack.ts';
import { after, degrees, facing, move, point, quaternion, size, still, turn, type Matrix } from './space.ts';

/** One flat piece: four corners from above left, down, and round, in blocks; which part of a texture lies on it (0 to 1); where it looks. */
export interface Surface { corners: number[][]; uv: number[][]; out: number[]; texture: Texture; tint?: number }
/** What is drawn as one: its pieces, how it is turned for the bag, and whether light falls on it from the front or as on a block. */
export interface Layer { surfaces: Surface[]; gui: Matrix; light: 'front' | 'side' | 'old'; culls: boolean }

const upright = after(turn('x', degrees(30)), turn('y', degrees(225)), size(0.625));

/** The layers of a thing in a bag, the lowest first; none when this version has no picture for it. */
export function solve(pack: Pack, thing: Thing, faces?: (skin: string) => Texture | null, today = new Date()): Layer[] {
    const id = short(thing.id);
    // A model somebody chose: when it is one of the game. Those of a resource pack are not here, and then it is the plain thing.
    const other = thing.look?.model && !thing.look.model.includes(':') ? thing.look.model : undefined;
    const def = (other && pack.defs[other]) || pack.defs[id];
    if (def) return define(pack, thing, def, still, { faces, today });
    const name = pack.old ? oldModel(pack, thing) : `item/${id}`;
    if (!name || !pack.models[name]) return [];
    return [layer(pack, thing, override(pack, thing, name), (n) => oldTint(pack, thing, n), still, { faces, today })].filter((one) => one.surfaces.length > 0);
}

interface With { faces?: (skin: string) => Texture | null; today: Date }

/** The files that say it themselves, since 1.21.4. */
function define(pack: Pack, thing: Thing, def: Def, at: Matrix, more: With): Layer[] {
    const here = def.transformation ? after(at, placed(def.transformation as Placed)) : at;
    const go = (next: unknown) => (next && typeof next === 'object' ? define(pack, thing, next as Def, here, more) : []);
    switch (short(def.type ?? '')) {
        case 'model': {
            const tints = (def.tints ?? []) as (Def & { default?: number; value?: number })[];
            return [layer(pack, thing, short(String(def.model)), (n) => (tints[n] ? tint(pack, thing, tints[n]) : null), here, more)];
        }
        case 'composite': return ((def.models ?? []) as unknown[]).flatMap(go);
        case 'condition': return go(is(thing, def) ? def.on_true : def.on_false);
        case 'select': {
            const value = chosen(thing, def, more.today);
            const found = ((def.cases ?? []) as { when: string | string[]; model: unknown }[]).find((one) => value !== undefined && [one.when].flat().map((two) => short(String(two))).includes(value));
            return go(found ? found.model : def.fallback);
        }
        case 'range_dispatch': {
            const value = (short(String(def.property)) === 'count' ? (thing.count ?? 1) / (def.normalize === false ? 1 : 64) : short(String(def.property)) === 'damage' && def.normalize === false ? (thing.damage ?? 0) : 0) * Number(def.scale ?? 1);
            const found = ((def.entries ?? []) as { threshold: number; model: unknown }[]).filter((one) => one.threshold <= value).sort((a, b) => b.threshold - a.threshold)[0];
            return go(found ? found.model : def.fallback);
        }
        case 'special': {
            const what = def.model as Def & { texture?: string; kind?: string; color?: string; pose?: string };
            const base = shape(pack, short(String(def.base)));
            const name = what.texture ?? what.kind ?? what.color;
            // Those that need to be put in their place before they are drawn say so in the files since 26.1.
            const said = pack.data >= 4700;
            return [{ surfaces: placedAt(being(pack, thing, { type: String(what.type), name, pose: what.pose }, said, more.faces), here), gui: gui(pack, base), light: base.light ?? 'side', culls: false }].filter((one) => one.surfaces.length > 0);
        }
        default: return [];
    }
}

type Placed = { left_rotation?: number[]; right_rotation?: number[]; scale?: number[]; translation?: number[] } | number[];
function placed(how: Placed): Matrix {
    if (Array.isArray(how)) return how.slice(0, 12);
    const [x, y, z] = how.translation ?? [0, 0, 0];
    const [a, b, c] = how.scale ?? [1, 1, 1];
    return after(move(x, y, z), how.left_rotation ? quaternion(how.left_rotation) : still, size(a, b, c), how.right_rotation ? quaternion(how.right_rotation) : still);
}
const placedAt = (all: Surface[], at: Matrix) => (at === still ? all : all.map((one) => ({ ...one, corners: one.corners.map((two) => point(at, two)), out: facing(at, one.out) })));

const broken = (thing: Thing) => short(thing.id) === 'elytra' && (thing.damage ?? 0) >= (thing.look?.most ?? 432) - 1;

function is(thing: Thing, def: Def): boolean {
    switch (short(String(def.property))) {
        case 'has_component': return short(String(def.component)) === 'lodestone_tracker' && thing.look?.lodestone === true;
        case 'broken': return broken(thing);
        case 'damaged': return (thing.damage ?? 0) > 0;
        default: return false;
    }
}

function chosen(thing: Thing, def: Def, today: Date): string | undefined {
    const look: Look = thing.look ?? {};
    switch (short(String(def.property))) {
        case 'display_context': return 'gui';
        case 'trim_material': return look.trim && short(look.trim);
        case 'charge_type': return look.loaded ?? 'none';
        case 'block_state': return look.state?.[String(def.block_state_property)];
        case 'context_dimension': return 'overworld';
        case 'main_hand': return 'right';
        // Chests are presents at Christmas, in a bag too.
        case 'local_time': return def.pattern === 'MM-dd' ? `${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}` : undefined;
        default: return undefined;
    }
}

function tint(pack: Pack, thing: Thing, how: Def & { default?: number; value?: number }): number | null {
    const look = thing.look ?? {};
    const plain = (value: number | number[] | undefined) => (value === undefined ? null : Array.isArray(value) ? value.reduce((all, one) => (all << 8) | Math.round(one * 255), 0) : value & 0xffffff);
    switch (short(how.type ?? '')) {
        case 'constant': return plain(how.value);
        // A wolf's armour without a dye has no such layer.
        case 'dye': return look.dye ?? (how.default === 0 ? -1 : plain(how.default));
        case 'potion': return look.potion || look.colour !== undefined || look.effects ? potionColour(pack, look) : plain(how.default);
        case 'firework': return look.stars?.length ? starColour(look) : plain(how.default);
        case 'map_color': return look.map ?? plain(how.default);
        case 'grass': return pack.grass;
        default: return plain(how.default);
    }
}

type Shape = { gui?: Turned; light?: 'front' | 'side'; textures: Record<string, string>; elements?: Element[]; root: string; name: string };

/** A model with everything it has from those it is made after. */
function shape(pack: Pack, name: string): Shape {
    const all: Model[] = [];
    let [at, root] = [name, ''];
    for (let n = 0; n < 24; n++) {
        const model = pack.models[at];
        if (!model) { root = at; break; }
        all.push(model);
        if (!model.parent) break;
        at = model.parent;
    }
    return { name, root, gui: all.find((one) => one.gui)?.gui, light: all.find((one) => one.light)?.light, elements: all.find((one) => one.elements)?.elements, textures: Object.assign({}, ...all.map((one) => ({ ...(one.particle ? { particle: one.particle } : {}), ...one.textures })).reverse()) };
}

const flat = (one: Shape) => /^builtin\/(generated|compass|clock)$/.test(one.root) && !one.elements;

/** How the bag turns it. Until 1.8 blocks were always turned the same way by the code, and the files only said what comes on top of it. */
function gui(pack: Pack, one: Shape): Matrix {
    const { rotation: [x, y, z] = [0, 0, 0], translation: [a, b, c] = [0, 0, 0], scale: [d, e, f] = [1, 1, 1] } = one.gui ?? {};
    const own = after(move(a / 16, b / 16, c / 16), turn('x', degrees(x)), turn('y', degrees(y)), turn('z', degrees(z)), size(d, e, f));
    const eight = pack.old && !pack.models['block/block'];
    return after(eight && !flat(one) ? after(upright, own, one.root === 'builtin/entity' ? turn('y', Math.PI) : still) : own, move(-0.5, -0.5, -0.5));
}

function override(pack: Pack, thing: Thing, name: string): string {
    const look = thing.look ?? {};
    const materials = ['quartz', 'iron', 'netherite', 'redstone', 'copper', 'gold', 'emerald', 'diamond', 'lapis', 'amethyst', 'resin'];
    const state = (key: string) => Number(look.state?.[key] ?? 0);
    const values: Record<string, number> = {
        charged: look.loaded ? 1 : 0, firework: look.loaded === 'rocket' ? 1 : 0, broken: broken(thing) ? 1 : 0, damaged: thing.damage ? 1 : 0, damage: 0, trim_type: look.trim ? (materials.indexOf(short(look.trim)) + 1) / 10 : 0,
        level: state('level') / 16, honey_level: state('honey_level') / 5, filled: 0, time: 0, angle: 0, lefthanded: 0,
    };
    // Without a number of its own a light is the brightest one.
    if (look.state?.level === undefined) values.level = 1;
    const found = (pack.models[name].overrides ?? []).filter(([when]) => Object.entries(when).every(([key, value]) => (values[key] ?? 0) >= value - 1e-6));
    return found.length ? found[found.length - 1][1] : name;
}

function layer(pack: Pack, thing: Thing, name: string, tints: (n: number) => number | null, at: Matrix, more: With): Layer {
    const one = shape(pack, name);
    const texture = (key = '') => {
        for (let n = 0; key.startsWith('#') && n < 16; n++) key = one.textures[key.slice(1)] ?? '';
        return key ? pack.texture(key) : null;
    };
    const surfaces: Surface[] = [];
    if (one.elements) {
        const faces = one.elements.flatMap((element) => sides.filter((side) => element.faces[side]).map((side) => ({ element, side, face: element.faces[side] })));
        // The game takes the sides in a fixed order, whatever the file says, and draws first what a neighbour could hide.
        for (const side of [...sides, undefined]) {
            for (const { element, side: own, face } of faces) {
                if ((face.cullface && sides.includes(face.cullface) ? face.cullface : undefined) !== side) continue;
                const found = texture(face.texture?.startsWith('#') ? face.texture : `#${face.texture}`);
                const colour = face.tintindex !== undefined && face.tintindex >= 0 ? tints(face.tintindex) : null;
                if (found && colour !== -1) surfaces.push(surface(element, own, face, found, colour ?? undefined));
            }
        }
    } else if (flat(one)) {
        for (let n = 0; one.textures[`layer${n}`]; n++) {
            const found = texture(`#layer${n}`);
            const colour = tints(n);
            if (found && colour !== -1) surfaces.push({ corners: [[0, 1, 0.53125], [0, 0, 0.53125], [1, 0, 0.53125], [1, 1, 0.53125]], uv: [[0, 0], [0, 1], [1, 1], [1, 0]], out: [0, 0, 1], texture: found, tint: colour ?? undefined });
        }
    } else if (one.root === 'builtin/entity') {
        surfaces.push(...being(pack, thing, coded(pack, name.replace(/^item\//, ''), thing), false, more.faces));
        if (pack.old && !pack.models['block/block'] && /skull_/.test(name)) return { surfaces: placedAt(surfaces, after(move(-0.5, 0, -0.5), size(2), move(0.5, 0, 0.5), turn('y', Math.PI), move(-0.5, 0, -0.5))), gui: gui(pack, one), light: 'old', culls: false };
    }
    // Between 1.15 and 1.21 the back of a face was drawn too, which is seen through the holes of leaves, but not that of glass.
    return { surfaces: placedAt(surfaces, at), gui: gui(pack, one), light: pack.data < 2225 && !flat(one) ? 'old' : (one.light ?? (flat(one) ? 'front' : 'side')), culls: pack.data < 2225 || pack.data >= 4700 || surfaces.some((two) => mist(two.texture)) };
}

/** Which being an old model means that only says "the code does it". */
function coded(pack: Pack, name: string, thing: Thing): Special {
    if (/chest$/.test(name)) return { type: 'chest', name: { ender_chest: 'ender', trapped_chest: 'trapped' }[name] ?? 'normal' };
    if (/shulker_box$/.test(name)) return { type: 'shulker_box', name: name === 'shulker_box' ? 'shulker' : `shulker_${name.replace(/_?shulker_box$/, '')}` };
    if (name === 'bed') return { type: 'bed', name: ['white', 'orange', 'magenta', 'light_blue', 'yellow', 'lime', 'pink', 'gray', 'silver', 'cyan', 'purple', 'blue', 'brown', 'green', 'red', 'black'][thing.look?.data ?? 0] ?? 'red' };
    if (/_bed$/.test(name)) return { type: 'bed', name: name.slice(0, -4) };
    if (name === 'banner') return { type: 'banner', name: ['black', 'red', 'green', 'brown', 'blue', 'purple', 'cyan', 'light_gray', 'gray', 'pink', 'lime', 'yellow', 'light_blue', 'magenta', 'orange', 'white'][thing.look?.data ?? 0] };
    if (/_banner$/.test(name)) return { type: 'banner', name: name.slice(0, -7) };
    if (/^skull_/.test(name)) return { type: 'head', name: { char: 'player', wither: 'wither_skeleton' }[name.slice(6)] ?? name.slice(6) };
    if (/_(head|skull)$/.test(name)) return { type: name === 'player_head' ? 'player_head' : 'head', name: name.replace(/_(head|skull)$/, '') };
    return { type: name.startsWith('shield') ? 'shield' : name, name: undefined };
}

const sides = ['down', 'up', 'north', 'south', 'west', 'east'];
const outs: Record<string, number[]> = { down: [0, -1, 0], up: [0, 1, 0], north: [0, 0, -1], south: [0, 0, 1], west: [-1, 0, 0], east: [1, 0, 0] };

/** One side of a box of a model. The corners stand in the game's own order, which is what the texture is laid on by. */
function surface({ from: [x0, y0, z0], to: [x1, y1, z1], rotation }: Element, side: string, face: Face, texture: Texture, tint?: number): Surface {
    const corners = ({
        down: [[x0, y0, z1], [x0, y0, z0], [x1, y0, z0], [x1, y0, z1]], up: [[x0, y1, z0], [x0, y1, z1], [x1, y1, z1], [x1, y1, z0]], north: [[x1, y1, z0], [x1, y0, z0], [x0, y0, z0], [x0, y1, z0]],
        south: [[x0, y1, z1], [x0, y0, z1], [x1, y0, z1], [x1, y1, z1]], west: [[x0, y1, z0], [x0, y0, z0], [x0, y0, z1], [x0, y1, z1]], east: [[x1, y1, z1], [x1, y0, z1], [x1, y0, z0], [x1, y1, z0]],
    } as Record<string, number[][]>)[side];
    const [u1, v1, u2, v2] = face.uv ?? ({ down: [x0, 16 - z1, x1, 16 - z0], up: [x0, z0, x1, z1], north: [16 - x1, 16 - y1, 16 - x0, 16 - y0], south: [x0, 16 - y1, x1, 16 - y0], west: [z0, 16 - y1, z1, 16 - y0], east: [16 - z1, 16 - y1, 16 - z0, 16 - y0] } as Record<string, number[]>)[side];
    const uv = [0, 1, 2, 3].map((n) => (n + (face.rotation ?? 0) / 90) % 4).map((n) => [(n < 2 ? u1 : u2) / 16, (n === 0 || n === 3 ? v1 : v2) / 16]);
    let turned = still;
    let out = outs[side];
    if (rotation) {
        const [x, y, z] = rotation.origin ?? [8, 8, 8];
        const { axis, angle = 0 } = rotation;
        const wide = 1 / Math.cos(degrees(angle));
        const own = axis ? turn(axis, degrees(angle)) : after(turn('z', degrees(rotation.z ?? 0)), turn('y', degrees(rotation.y ?? 0)), turn('x', degrees(rotation.x ?? 0)));
        turned = after(move(x, y, z), own, rotation.rescale && axis ? size(axis === 'x' ? 1 : wide, axis === 'y' ? 1 : wide, axis === 'z' ? 1 : wide) : still, move(-x, -y, -z));
        // Light falls on a slanted face as on the nearest straight one.
        const real = facing(turned, out);
        out = Object.values(outs).reduce((best, one) => (one[0] * real[0] + one[1] * real[1] + one[2] * real[2] > best[0] * real[0] + best[1] * real[1] + best[2] * real[2] + 1e-4 ? one : best));
    }
    return { corners: corners.map((one) => point(turned, one).map((n) => n / 16)), uv, out, texture, tint };
}
