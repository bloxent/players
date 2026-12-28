import { short, type Pack, type Thing } from './pack.ts';

/** Until 1.12 a thing was an id and a number beside it, and the model had a name of its own. Which belongs to which stands in the game's code only. */
const woods = 'oak spruce birch jungle acacia dark_oak'.split(' ');
const cloth = 'white orange magenta light_blue yellow lime pink gray silver cyan purple blue brown green red black'.split(' ');
const dyed = (end: string) => cloth.map((one) => `${one}_${end}`);

const kinds: Record<string, string[]> = {
    stone: ['stone', 'granite', 'granite_smooth', 'diorite', 'diorite_smooth', 'andesite', 'andesite_smooth'],
    dirt: ['dirt', 'coarse_dirt', 'podzol'],
    planks: woods.map((one) => `${one}_planks`),
    sapling: woods.map((one) => `${one}_sapling`),
    sand: ['sand', 'red_sand'],
    log: woods.slice(0, 4).map((one) => `${one}_log`),
    log2: woods.slice(4).map((one) => `${one}_log`),
    leaves: woods.slice(0, 4).map((one) => `${one}_leaves`),
    leaves2: woods.slice(4).map((one) => `${one}_leaves`),
    sponge: ['sponge', 'sponge_wet'],
    sandstone: ['sandstone', 'chiseled_sandstone', 'smooth_sandstone'],
    red_sandstone: ['red_sandstone', 'chiseled_red_sandstone', 'smooth_red_sandstone'],
    tallgrass: ['dead_bush', 'tall_grass', 'fern'],
    wool: dyed('wool'), carpet: dyed('carpet'), stained_glass: dyed('stained_glass'), stained_glass_pane: dyed('stained_glass_pane'), stained_hardened_clay: dyed('stained_hardened_clay'), concrete: dyed('concrete'), concrete_powder: dyed('concrete_powder'),
    red_flower: ['poppy', 'blue_orchid', 'allium', 'houstonia', 'red_tulip', 'orange_tulip', 'white_tulip', 'pink_tulip', 'oxeye_daisy'],
    yellow_flower: ['dandelion'],
    stone_slab: ['stone_slab', 'sandstone_slab', 'old_wood_slab|oak_slab', 'cobblestone_slab', 'brick_slab', 'stone_brick_slab', 'nether_brick_slab', 'quartz_slab'],
    stone_slab2: ['red_sandstone_slab'],
    wooden_slab: woods.map((one) => `${one}_slab`),
    monster_egg: ['stone_monster_egg', 'cobblestone_monster_egg', 'stone_brick_monster_egg', 'mossy_brick_monster_egg', 'cracked_brick_monster_egg', 'chiseled_brick_monster_egg'],
    stonebrick: ['stonebrick', 'mossy_stonebrick', 'cracked_stonebrick', 'chiseled_stonebrick'],
    cobblestone_wall: ['cobblestone_wall', 'mossy_cobblestone_wall'],
    anvil: ['anvil_intact', 'anvil_slightly_damaged', 'anvil_very_damaged'],
    quartz_block: ['quartz_block', 'chiseled_quartz_block', 'quartz_column'],
    double_plant: ['sunflower', 'syringa', 'double_grass', 'double_fern', 'double_rose', 'paeonia'],
    prismarine: ['prismarine', 'prismarine_bricks', 'dark_prismarine'],
    coal: ['coal', 'charcoal'],
    dye: [...cloth].reverse().map((one) => `dye_${one}`),
    fish: ['cod', 'salmon', 'clownfish', 'pufferfish'],
    cooked_fish: ['cooked_cod', 'cooked_salmon'],
    skull: ['skull_skeleton', 'skull_wither', 'skull_zombie', 'skull_char', 'skull_creeper', 'skull_dragon'],
    golden_apple: ['golden_apple', 'golden_apple'],
};
/** One kind only, but the model is called otherwise. */
const others: Record<string, string> = {
    fence: 'oak_fence', fence_gate: 'oak_fence_gate', snow_layer: 'snow_layer', deadbush: 'dead_bush', trapdoor: 'trapdoor', wooden_door: 'oak_door', bed: 'bed', boat: 'oak_boat|boat', chorus_fruit_popped: 'chorus_fruit_popped',
    potion: 'bottle_drinkable', splash_potion: 'bottle_splash', lingering_potion: 'bottle_lingering', firework_charge: 'firework_charge', totem_of_undying: 'totem', magma: 'magma',
};
/** What has a number for something that does not change the picture, or that nobody can have. */
const plain = ('grass cobblestone bedrock gravel gold_ore iron_ore coal_ore glass lapis_ore lapis_block dispenser noteblock golden_rail detector_rail sticky_piston web piston brown_mushroom red_mushroom gold_block iron_block brick_block tnt bookshelf mossy_cobblestone obsidian torch '
    + 'mob_spawner oak_stairs chest diamond_ore diamond_block crafting_table farmland furnace lit_furnace ladder rail stone_stairs lever stone_pressure_plate wooden_pressure_plate redstone_ore redstone_torch stone_button snow_layer ice snow cactus clay jukebox fence spruce_fence birch_fence jungle_fence '
    + 'dark_oak_fence acacia_fence pumpkin netherrack soul_sand glowstone lit_pumpkin trapdoor brown_mushroom_block red_mushroom_block iron_bars glass_pane melon_block vine fence_gate spruce_fence_gate birch_fence_gate jungle_fence_gate dark_oak_fence_gate acacia_fence_gate brick_stairs stone_brick_stairs '
    + 'mycelium waterlily nether_brick nether_brick_fence nether_brick_stairs enchanting_table end_portal_frame end_stone dragon_egg redstone_lamp sandstone_stairs emerald_ore ender_chest tripwire_hook emerald_block spruce_stairs birch_stairs jungle_stairs command_block beacon wooden_button '
    + 'trapped_chest light_weighted_pressure_plate heavy_weighted_pressure_plate daylight_detector redstone_block quartz_ore hopper quartz_stairs activator_rail dropper hay_block hardened_clay coal_block packed_ice acacia_stairs dark_oak_stairs slime barrier iron_trapdoor sea_lantern red_sandstone_stairs '
    + 'deadbush purpur_block purpur_pillar purpur_stairs purpur_slab end_rod chorus_plant chorus_flower end_bricks grass_path repeating_command_block chain_command_block magma nether_wart_block red_nether_brick bone_block structure_void observer structure_block '
    + 'iron_shovel iron_pickaxe iron_axe flint_and_steel apple bow arrow diamond iron_ingot gold_ingot iron_sword wooden_sword wooden_shovel wooden_pickaxe wooden_axe stone_sword stone_shovel stone_pickaxe stone_axe diamond_sword diamond_shovel diamond_pickaxe diamond_axe stick bowl mushroom_stew '
    + 'golden_sword golden_shovel golden_pickaxe golden_axe string feather gunpowder wooden_hoe stone_hoe iron_hoe diamond_hoe golden_hoe wheat_seeds wheat bread leather_helmet leather_chestplate leather_leggings leather_boots chainmail_helmet chainmail_chestplate chainmail_leggings chainmail_boots '
    + 'iron_helmet iron_chestplate iron_leggings iron_boots diamond_helmet diamond_chestplate diamond_leggings diamond_boots golden_helmet golden_chestplate golden_leggings golden_boots flint porkchop cooked_porkchop painting sign wooden_door spruce_door birch_door jungle_door acacia_door dark_oak_door '
    + 'bucket water_bucket lava_bucket minecart saddle iron_door redstone snowball boat spruce_boat birch_boat jungle_boat acacia_boat dark_oak_boat leather milk_bucket brick clay_ball reeds paper book slime_ball chest_minecart furnace_minecart egg compass fishing_rod clock glowstone_dust bone sugar cake '
    + 'bed repeater cookie filled_map shears melon pumpkin_seeds melon_seeds beef cooked_beef chicken cooked_chicken rotten_flesh ender_pearl blaze_rod ghast_tear gold_nugget nether_wart potion splash_potion lingering_potion glass_bottle spider_eye fermented_spider_eye blaze_powder magma_cream brewing_stand cauldron '
    + 'ender_eye speckled_melon spawn_egg experience_bottle fire_charge writable_book written_book emerald item_frame flower_pot carrot potato baked_potato poisonous_potato map golden_carrot carrot_on_a_stick nether_star pumpkin_pie fireworks firework_charge enchanted_book comparator netherbrick quartz '
    + 'tnt_minecart hopper_minecart prismarine_shard prismarine_crystals rabbit cooked_rabbit rabbit_stew rabbit_foot rabbit_hide armor_stand iron_horse_armor golden_horse_armor diamond_horse_armor lead name_tag command_block_minecart mutton cooked_mutton banner end_crystal chorus_fruit chorus_fruit_popped '
    + 'beetroot beetroot_seeds beetroot_soup dragon_breath spectral_arrow tipped_arrow shield elytra totem_of_undying shulker_shell iron_nugget knowledge_book record_13 record_cat record_blocks record_chirp record_far record_mall record_mellohi record_stal record_strad record_ward record_11 record_wait').split(' ');
const apart = [...cloth.map((one) => `${one}_shulker_box`), ...cloth.map((one) => `${one}_glazed_terracotta`)];

/** Before 1.8 there were only numbers. Blocks from 0, things from 256; "-" is one nobody can have. */
const numbers: Record<number, string> = {};
('- stone grass dirt cobblestone planks sapling bedrock - - - - sand gravel gold_ore iron_ore coal_ore log leaves sponge glass lapis_ore lapis_block dispenser sandstone noteblock bed golden_rail detector_rail sticky_piston web tallgrass deadbush piston - wool - yellow_flower red_flower brown_mushroom red_mushroom gold_block iron_block stone_slab stone_slab brick_block tnt bookshelf mossy_cobblestone obsidian torch - '
    + 'mob_spawner oak_stairs chest redstone diamond_ore diamond_block crafting_table wheat farmland furnace furnace sign wooden_door ladder rail stone_stairs sign lever stone_pressure_plate iron_door wooden_pressure_plate redstone_ore redstone_ore redstone_torch redstone_torch stone_button snow_layer ice snow cactus clay reeds jukebox fence pumpkin netherrack soul_sand glowstone - lit_pumpkin cake repeater repeater '
    + 'stained_glass trapdoor monster_egg stonebrick brown_mushroom_block red_mushroom_block iron_bars glass_pane melon_block - - vine fence_gate brick_stairs stone_brick_stairs mycelium waterlily nether_brick nether_brick_fence nether_brick_stairs nether_wart enchanting_table brewing_stand cauldron - end_portal_frame end_stone dragon_egg redstone_lamp redstone_lamp wooden_slab wooden_slab - sandstone_stairs '
    + 'emerald_ore ender_chest tripwire_hook - emerald_block spruce_stairs birch_stairs jungle_stairs command_block beacon cobblestone_wall flower_pot carrot potato wooden_button skull anvil trapped_chest light_weighted_pressure_plate heavy_weighted_pressure_plate comparator comparator daylight_detector redstone_block quartz_ore hopper quartz_block quartz_stairs activator_rail dropper stained_hardened_clay '
    + 'stained_glass_pane leaves2 log2 acacia_stairs dark_oak_stairs slime barrier iron_trapdoor prismarine sea_lantern hay_block carpet hardened_clay coal_block packed_ice double_plant').split(' ').forEach((one, n) => { if (one !== '-') numbers[n] = one; });
('iron_shovel iron_pickaxe iron_axe flint_and_steel apple bow arrow coal diamond iron_ingot gold_ingot iron_sword wooden_sword wooden_shovel wooden_pickaxe wooden_axe stone_sword stone_shovel stone_pickaxe stone_axe diamond_sword diamond_shovel diamond_pickaxe diamond_axe stick bowl mushroom_stew golden_sword golden_shovel golden_pickaxe golden_axe string feather gunpowder wooden_hoe stone_hoe iron_hoe diamond_hoe '
    + 'golden_hoe wheat_seeds wheat bread leather_helmet leather_chestplate leather_leggings leather_boots chainmail_helmet chainmail_chestplate chainmail_leggings chainmail_boots iron_helmet iron_chestplate iron_leggings iron_boots diamond_helmet diamond_chestplate diamond_leggings diamond_boots golden_helmet golden_chestplate golden_leggings golden_boots flint porkchop cooked_porkchop painting golden_apple sign '
    + 'wooden_door bucket water_bucket lava_bucket minecart saddle iron_door redstone snowball boat leather milk_bucket brick clay_ball reeds paper book slime_ball chest_minecart furnace_minecart egg compass fishing_rod clock glowstone_dust fish cooked_fish dye bone sugar cake bed repeater cookie filled_map shears melon pumpkin_seeds melon_seeds beef cooked_beef chicken cooked_chicken rotten_flesh ender_pearl blaze_rod '
    + 'ghast_tear gold_nugget nether_wart potion glass_bottle spider_eye fermented_spider_eye blaze_powder magma_cream brewing_stand cauldron ender_eye speckled_melon spawn_egg experience_bottle fire_charge writable_book written_book emerald item_frame flower_pot carrot potato baked_potato poisonous_potato map golden_carrot skull carrot_on_a_stick nether_star pumpkin_pie fireworks firework_charge enchanted_book comparator '
    + 'netherbrick quartz tnt_minecart hopper_minecart - - - - - - - - iron_horse_armor golden_horse_armor diamond_horse_armor lead name_tag command_block_minecart - - banner').split(' ').forEach((one, n) => { if (one !== '-') numbers[256 + n] = one; });
'record_13 record_cat record_blocks record_chirp record_far record_mall record_mellohi record_stal record_strad record_ward record_11 record_wait'.split(' ').forEach((one, n) => { numbers[2256 + n] = one; });

export const named = (id: string) => (/^\d+$/.test(id) ? (numbers[Number(id)] ?? id) : short(id));

/** The model of a thing, "item/..."; null for one this version does not have. */
export function oldModel(pack: Pack, thing: Thing): string | null {
    const id = named(thing.id);
    const data = thing.look?.data ?? 0;
    let wanted = kinds[id]?.[data] ?? kinds[id]?.[0] ?? others[id] ?? id;
    if (id === 'potion' && data & 16384) wanted = 'bottle_splash';
    if (id === 'anvil') wanted = kinds.anvil[Math.min(2, data >> 2 || data)];
    if (id === 'purpur_slab') wanted = 'purpur_slab';
    return wanted.split('|').map((one) => `item/${one}`).find((one) => pack.models[one]) ?? null;
}

/** Every thing of such a version, each kind for itself. */
export function oldThings(pack: Pack): Thing[] {
    const all: Thing[] = [];
    for (const id of [...Object.keys(kinds), ...plain, ...apart]) {
        for (let data = 0; data < (kinds[id]?.length ?? 1); data++) {
            const thing: Thing = { id: `minecraft:${id}`, ...(data ? { look: { data } } : {}) };
            if (id === 'anvil' && data) thing.look = { data: data * 4 };
            // A kind that came later would be drawn as the first one.
            if (oldModel(pack, thing) && (!data || id === 'golden_apple' || kinds[id][data].split('|').some((one) => pack.models[`item/${one}`]))) all.push(thing);
        }
    }
    return all;
}
