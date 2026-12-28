import { short, type Look, type Pack, type Thing } from './pack.ts';

/** Colours the game keeps in its code and not in its files. */
export const DYES = ['white', 'orange', 'magenta', 'light_blue', 'yellow', 'lime', 'pink', 'gray', 'light_gray', 'cyan', 'purple', 'blue', 'brown', 'green', 'red', 'black'];
const dyes = [0xf9fffe, 0xf9801d, 0xc74ebd, 0x3ab3da, 0xfed83d, 0x80c71f, 0xf38baa, 0x474f52, 0x9d9d97, 0x169c9c, 0x8932b8, 0x3c44aa, 0x835432, 0x5e7c16, 0xb02e26, 0x1d1d21];
/** Until 1.11 banners had the colours of a map. */
const mapped = [0xffffff, 0xd87f33, 0xb24cd8, 0x6699d8, 0xe5e533, 0x7fcc19, 0xf27fa5, 0x4c4c4c, 0x999999, 0x4c7f99, 0x7f3fb2, 0x334cb2, 0x664c33, 0x667f33, 0x993333, 0x191919];
export const dyeOf = (pack: Pack, n: number) => (pack.old && !pack.texture('entity/shulker/shulker_white') ? mapped : dyes)[n] ?? 0xffffff;

export const WATER = 0x385dc6;
/** Effect => colour until 1.19.3, and since then where it changed. The numbers are those effects had until 1.20.1. */
const effects: Record<string, [number, number, number?]> = {
    speed: [1, 0x7cafc6, 0x33ebff], slowness: [2, 0x5a6c81, 0x8bafe0], haste: [3, 0xd9c043], mining_fatigue: [4, 0x4a4217], strength: [5, 0x932423, 0xffc700], instant_health: [6, 0xf82423], instant_damage: [7, 0x430a09, 0xa9656a],
    jump_boost: [8, 0x22ff4c, 0xfdff84], nausea: [9, 0x551d4a], regeneration: [10, 0xcd5cab], resistance: [11, 0x99453a, 0x9146f0], fire_resistance: [12, 0xe49a3a, 0xff9900], water_breathing: [13, 0x2e5299, 0x98dac0], invisibility: [14, 0x7f8392, 0xf6f6f6],
    blindness: [15, 0x1f1f23], night_vision: [16, 0x1f1fa1, 0xc2ff66], hunger: [17, 0x587653], weakness: [18, 0x484d48], poison: [19, 0x4e9331, 0x87a363], wither: [20, 0x352a27, 0x736156], health_boost: [21, 0xf87d23], absorption: [22, 0x2552a5],
    saturation: [23, 0xf82423], glowing: [24, 0x94a061], levitation: [25, 0xceffff], luck: [26, 0x339900, 0x59c106], unluck: [27, 0xc0a44d], slow_falling: [28, 0xffefd1, 0xf3cfb9], conduit_power: [29, 0x1dc2d1], dolphins_grace: [30, 0x88a3be],
    bad_omen: [31, 0x0b6138], hero_of_the_village: [32, 0x44ff44], darkness: [33, 0x292721], trial_omen: [0, 0x16a6a6], raid_omen: [0, 0xde4058], wind_charged: [0, 0xbdc9ff], weaving: [0, 0x78695a], oozing: [0, 0x99ffa3], infested: [0, 0x8c9b8c],
    breath_of_the_nautilus: [0, 0x00ffee], freezing: [0, 0x9eeeee],
};
const numbered = new Map(Object.entries(effects).filter(([, one]) => one[0]).map(([name, one]) => [one[0], name]));
/** Potion => its effects; "long_" and "strong_" have the same, only the master's turtle is a mixture that changes. */
const potions: Record<string, [string, number][]> = {
    swiftness: [['speed', 0]], leaping: [['jump_boost', 0]], healing: [['instant_health', 0]], harming: [['instant_damage', 0]], turtle_master: [['slowness', 3], ['resistance', 2]], strong_turtle_master: [['slowness', 5], ['resistance', 3]],
};
/** Before 1.9 the kind of a potion stood in the number beside its id. */
const numberedPotions = ['', 'regeneration', 'swiftness', 'fire_resistance', 'poison', 'healing', 'night_vision', '', 'weakness', 'strength', 'slowness', 'leaping', 'harming', 'water_breathing', 'invisibility', ''];

export const effectName = (id: string) => (/^\d+$/.test(id) ? (numbered.get(Number(id)) ?? id) : short(id));

/** The colour of what is in a bottle or on an arrow. */
export function potionColour(pack: Pack, look: Look = {}): number {
    if (look.colour !== undefined) return look.colour;
    const kind = short(look.potion ?? (pack.old && look.data ? numberedPotions[look.data & 15] : ''));
    const plain = kind.replace(/^(long|strong)_/, '');
    const all = [...(potions[kind] ?? potions[plain] ?? (effects[plain] ? [[plain, 0] as [string, number]] : [])), ...(look.effects ?? [])];
    let [r, g, b, parts] = [0, 0, 0, 0];
    for (const [id, stronger] of all) {
        const one = effects[effectName(id)];
        if (!one) continue;
        const colour = (pack.data >= 3337 ? one[2] : undefined) ?? one[1];
        r += (colour >> 16) * (stronger + 1);
        g += ((colour >> 8) & 255) * (stronger + 1);
        b += (colour & 255) * (stronger + 1);
        parts += stronger + 1;
    }
    return parts ? (Math.floor(r / parts) << 16) | (Math.floor(g / parts) << 8) | Math.floor(b / parts) : WATER;
}

export function starColour(look: Look = {}): number {
    const all = look.stars ?? [];
    if (!all.length) return 0x8a8a8a;
    const mean = (shift: number) => Math.floor(all.reduce((sum, one) => sum + ((one >> shift) & 255), 0) / all.length);
    return (mean(16) << 16) | (mean(8) << 8) | mean(0);
}

/** Being => the two colours of its egg, until eggs had pictures of their own in 1.21.5. */
const eggs: Record<string, [number, number]> = {};
for (const line of ('allay 00daff 00adff|armadillo ad716d 824848|axolotl fbc1e3 a62d74|bat 4c3e30 0f0f0f|bee edc343 43241b|blaze f6b201 fff87e|bogged 8a9c72 314d1b|breeze af94df 9166df|camel fcc369 cb9337|cat efc88e 957256|cave_spider 0c424e a80e0e|chicken a1a1a1 ff0000|cod c1a76a e5c48b'
    + '|cow 443626 a1a1a1|creaking 5f5f5f fc7812|creeper 0da70b 000000|dolphin 223b4d f9f9f9|donkey 534539 867566|drowned 8ff1d7 799c65|elder_guardian ceccba 747693|ender_dragon 1c1c1c e079fa|enderman 161616 000000|endermite 161616 6e6e6e|evoker 959b9b 1e1c1a|fox d5b69f cc6920|frog d07444 ffc77c'
    + '|ghast f9f9f9 bcbcbc|glow_squid 095656 85f1bc|goat a5947c 55493e|guardian 5a8272 f17d30|hoglin c66e55 5f6464|horse c09e7d eee500|husk 797061 e6cc94|iron_golem dbcdc2 74a332|llama c09e7d 995f40|magma_cube 340000 fcfc00|mooshroom a00f10 b7b7b7|mule 1b0200 51331d|ocelot efde7d 564434|panda e7e7e7 1b1b22'
    + '|parrot 0da70b ff0000|phantom 43518a 88ff00|pig f0a5a2 db635f|piglin 995f40 f9f3a4|piglin_brute 592a10 f9f3a4|pillager 532f36 959b9b|polar_bear eeeede d5d6cd|pufferfish f6b201 37c3f2|rabbit 995f40 734831|ravager 757470 5b5049|salmon a00f10 0e8474|sheep e7e7e7 ffb5b5|shulker 946794 4d3852'
    + '|silverfish 6e6e6e 303030|skeleton c1c1c1 494949|skeleton_horse 68684f e5e5d8|slime 51a03e 7ebf6e|sniffer 871e09 25ab70|snow_golem d9f2f2 81a4a4|spider 342d27 a80e0e|squid 223b4d 708899|stray 617677 ddeaea|strider 9c3436 4d494d|tadpole 6d533d 160a00|trader_llama eaa430 456296|tropical_fish ef6915 fff9ef'
    + '|turtle e7e7e7 00afaf|vex 7a90a4 e8edf1|villager 563c33 bd8b72|vindicator 959b9b 275e61|wandering_trader 456296 eaa430|warden 0f4649 39d6e0|witch 340000 51a03e|wither 141414 4d72a0|wither_skeleton 141414 474d4d|wolf d7d3d3 ceaf96|zoglin c66e55 e6e6e6|zombie 00afaf 799c65|zombie_horse 315234 97c284'
    + '|zombie_villager 563c33 799c65|zombified_piglin ea9393 4c7129').split('|')) {
    const [name, a, b] = line.split(' ');
    eggs[name] = [parseInt(a, 16), parseInt(b, 16)];
}
/** Until 1.10 the number beside the id of an egg said what is in it. Until 1.12 some had other names. */
const eggNumbers: Record<number, string> = { 50: 'creeper', 51: 'skeleton', 52: 'spider', 54: 'zombie', 55: 'slime', 56: 'ghast', 57: 'zombified_piglin', 58: 'enderman', 59: 'cave_spider', 60: 'silverfish', 61: 'blaze', 62: 'magma_cube', 65: 'bat', 66: 'witch', 67: 'endermite', 68: 'guardian', 90: 'pig', 91: 'sheep', 92: 'cow', 93: 'chicken', 94: 'squid', 95: 'wolf', 96: 'mooshroom', 98: 'ocelot', 100: 'horse', 101: 'rabbit', 120: 'villager' };
const eggNames: Record<string, string> = { zombie_pigman: 'zombified_piglin', pigzombie: 'zombified_piglin', evocation_illager: 'evoker', vindication_illager: 'vindicator', lavaslime: 'magma_cube', mushroomcow: 'mooshroom', cavespider: 'cave_spider', ozelot: 'ocelot', entityhorse: 'horse' };

/** The colour of one layer, before the game's files said it themselves (1.21.4). Null: as it is. */
export function oldTint(pack: Pack, thing: Thing, layer: number): number | null {
    const id = short(thing.id);
    const look = thing.look ?? {};
    const data = look.data ?? 0;
    if (id === 'spawn_egg' || id.endsWith('_spawn_egg')) {
        const being = id === 'spawn_egg' ? short(look.being ?? eggNumbers[data] ?? '').toLowerCase() : id.slice(0, -10);
        return eggs[eggNames[being] ?? being]?.[layer] ?? null;
    }
    if (/^leather_(helmet|chestplate|leggings|boots|horse_armor)$/.test(id)) return layer === 0 ? (look.dye ?? 0xa06540) : null;
    if (/^(splash_|lingering_)?potion$|^tipped_arrow$/.test(id)) return layer === 0 ? potionColour(pack, look) : null;
    if (id === 'firework_star' || id === 'firework_charge') return layer === 1 ? starColour(look) : null;
    if (id === 'filled_map') return layer === 1 ? (look.map ?? 0x46402e) : null;
    if (/^(grass_block|short_grass|grass|tall_grass|fern|large_fern|potted_fern|tallgrass|double_plant)$/.test(id)) return pack.old && ((id === 'tallgrass' && data === 0) || (id === 'double_plant' && data !== 2 && data !== 3)) ? null : pack.grass;
    if (id === 'lily_pad' || id === 'waterlily') return 0x71c35c;
    if (id === 'vine') return 0x48b518;
    if (pack.old && id === 'leaves') return [0x48b518, 0x619961, 0x80a755, 0x48b518][data & 3];
    if (pack.old && id === 'leaves2') return 0x48b518;
    const tree = /^(oak|jungle|acacia|dark_oak|birch|spruce|mangrove)_leaves$/.exec(id)?.[1];
    return tree ? (({ birch: 0x80a755, spruce: 0x619961, mangrove: 0x92c648 }) as Record<string, number>)[tree] ?? 0x48b518 : null;
}

/** Things that always shimmer. */
export const shimmers = (pack: Pack, thing: Thing): boolean => {
    if (thing.look?.glint !== undefined) return thing.look.glint === 1;
    const id = short(thing.id);
    if (thing.enchantments?.length || /^(enchanted_golden_apple|nether_star|experience_bottle|enchanted_book|written_book|end_crystal|debug_stick)$/.test(id)) return true;
    if (id === 'golden_apple' && pack.old) return thing.look?.data === 1;
    if (id === 'compass') return thing.look?.lodestone === true;
    // Until 1.19.3 bottles shimmered when something was in them.
    return /^(splash_|lingering_)?potion$/.test(id) && pack.data < 3337 && !(pack.old && pack.version.startsWith('1.8') ? !((thing.look?.data ?? 0) & 15) : !thing.look?.potion || /^(water|mundane|thick|awkward)$/.test(thing.look.potion)) ;
};
