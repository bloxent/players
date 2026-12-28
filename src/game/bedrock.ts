/**
 * Where a thing of Bedrock has another id than in Java, whose pictures are shown for both: Java => Bedrock.
 * Checked against the list of Bedrock's ids in the Minecraft Wiki; everything that is not here has the same id in both.
 */
const other: Record<string, string> = {};
for (const pair of ('note_block noteblock|powered_rail golden_rail|cobweb web|dead_bush deadbush|bricks brick_block|spawner mob_spawner|oak_door wooden_door|cobblestone_stairs stone_stairs|oak_pressure_plate wooden_pressure_plate|snow snow_layer'
    + '|snow_block snow|oak_trapdoor trapdoor|melon melon_block|oak_fence_gate fence_gate|lily_pad waterlily|nether_bricks nether_brick|nether_brick netherbrick|oak_button wooden_button|nether_quartz_ore quartz_ore|slime_block slime|terracotta hardened_clay'
    + '|dirt_path grass_path|item_frame frame|glow_item_frame glow_frame|shulker_box undyed_shulker_box|end_stone_bricks end_bricks|magma_block magma|red_nether_bricks red_nether_brick|light_gray_glazed_terracotta silver_glazed_terracotta'
    + '|prismarine_brick_stairs prismarine_bricks_stairs|end_stone_brick_stairs end_brick_stairs|stone_stairs normal_stone_stairs|stone_slab normal_stone_slab|stonecutter stonecutter_block|rooted_dirt dirt_with_roots'
    + '|flowering_azalea_leaves azalea_leaves_flowered|small_dripleaf small_dripleaf_block|waxed_copper_block waxed_copper|frogspawn frog_spawn|light light_block_15|zombified_piglin_spawn_egg zombie_pigman_spawn_egg|map empty_map').split('|')) {
    const [java, bedrock] = pair.split(' ');
    other[java] = bedrock;
}
/** What only Java has. */
const missing = /^(debug_stick|spectral_arrow|tipped_arrow|knowledge_book|petrified_oak_slab|furnace_minecart|filled_map|test_block|test_instance_block|air)$/;

/** The id a Bedrock server knows this thing by. Null: it has no such thing. */
export const bedrockOf = (java: string): string | null => (missing.test(java) ? null : (other[java] ?? java));
