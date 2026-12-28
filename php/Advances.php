<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/** What somebody has reached in the game. It is kept in a file of its own that the server writes when it saves or when the person leaves. */
final class Advances
{
    private const int LARGEST = 4_000_000;

    /** So many go to the page. Data packs can bring thousands. */
    private const int MOST = 1500;

    /** Seconds in which what was just done counts more than the file: the server saves every five minutes. */
    private const int FRESH = 330;

    /** The game's own, by group, with the version (its number) they came with. */
    private const array OWN = [
        'story' => [1139 => 'root mine_stone upgrade_tools smelt_iron obtain_armor lava_bucket iron_tools deflect_arrow form_obsidian mine_diamond enter_the_nether shiny_gear enchant_item cure_zombie_villager follow_ender_eye enter_the_end'],
        'nether' => [1139 => 'root return_to_sender find_fortress fast_travel uneasy_alliance get_wither_skull obtain_blaze_rod summon_wither brew_potion create_beacon all_potions create_full_beacon all_effects',
            2566 => 'find_bastion obtain_ancient_debris obtain_crying_obsidian distract_piglin ride_strider loot_bastion use_lodestone netherite_armor charge_respawn_anchor explore_nether', 2860 => 'ride_strider_in_overworld_lava'],
        'end' => [1139 => 'root kill_dragon dragon_egg enter_end_gateway respawn_dragon dragon_breath find_end_city elytra levitate'],
        'adventure' => [1139 => 'root kill_a_mob trade sleep_in_bed throw_trident shoot_arrow kill_all_mobs totem_of_undying summon_iron_golem adventuring_time sniper_duel', 1519 => 'very_very_frightening',
            1952 => 'voluntary_exile ol_betsy honey_block_slide whos_the_pillager_now arbalistic two_birds_one_arrow hero_of_the_village', 2566 => 'bullseye',
            2724 => 'walk_on_powder_snow_with_leather_boots lightning_rod_with_villager_no_fire spyglass_at_parrot spyglass_at_ghast spyglass_at_dragon', 2860 => 'fall_from_world_height trade_at_world_height play_jukebox_in_meadows',
            3105 => 'avoid_vibration kill_mob_near_sculk_catalyst', 3463 => 'trim_with_any_armor_pattern trim_with_all_exclusive_armor_patterns read_power_of_chiseled_bookshelf craft_decorated_pot_using_only_sherds salvage_sherd',
            3837 => 'brush_armadillo', 3953 => 'minecraft_trials_edition under_lock_and_key revaulting blowback crafters_crafting_crafters lighten_up who_needs_rockets overoverkill', 4189 => 'heart_transplanter'],
        'husbandry' => [1139 => 'root breed_an_animal tame_an_animal plant_seed bred_all_animals fishy_business balanced_diet tactical_fishing', 1519 => 'complete_catalogue', 2225 => 'safely_harvest_honey silk_touch_nest',
            2566 => 'obtain_netherite_hoe', 2724 => 'wax_on wax_off axolotl_in_a_bucket kill_axolotl_target make_a_sign_glow ride_a_boat_with_a_goat', 3105 => 'allay_deliver_cake_to_note_block allay_deliver_item_to_player tadpole_in_a_bucket leash_all_frog_variants froglights',
            3463 => 'obtain_sniffer_egg feed_snifflet plant_any_sniffer_seed', 3837 => 'remove_wolf_armor repair_wolf_armor whole_pack', 4435 => 'place_dried_ghast_in_water'],
    ];

    public function __construct(private readonly Server $server, private readonly Game $game, private readonly string $id) {}

    /** @return array{groups: array<string, int>, list: list<array{id: string, group: string, name: string|null, done: bool, at: string|null, steps: int}>, cut: bool}|null null: nothing was saved yet */
    public function read(int $version): ?array
    {
        $file = (new Files($this->server))->newest($this->game->folders('advancements'), "$this->id.json", self::LARGEST);
        $had = $file === null ? [] : json_decode($file, true, 16);
        if (! is_array($had)) {
            throw new Refused('broken', 409, 'advancements');
        }

        return self::of($had, $version, (array) Cache::get($this->key(), []));
    }

    /**
     * @param  array<mixed>  $had  the file
     * @param  array<string, array{done: bool, at: int}>  $fresh  what was done from here a moment ago
     * @return array<string, mixed>
     */
    public static function of(array $had, int $version, array $fresh = []): array
    {
        $all = array_fill_keys(self::own($version), null);
        foreach ($had as $id => $one) {
            // Each recipe somebody knows is one, too. Nobody means those.
            if (is_string($id) && is_array($one) && preg_match('/^[a-z0-9_.-]+:(?!recipes\/)[a-z0-9_.\/-]{1,150}$/D', $id) === 1) {
                $all[$id] = $one;
            }
        }
        $list = [];
        $groups = [];
        $gone = $fresh['*'] ?? null;
        foreach ($all as $id => $one) {
            [$from, $path] = explode(':', $id, 2);
            $steps = is_array($one['criteria'] ?? null) ? array_filter($one['criteria'], is_string(...)) : [];
            $done = ($one['done'] ?? false) === true;
            $now = $fresh[$id] ?? null;
            if ($gone !== null && ($now === null || $now['at'] < $gone['at'])) {
                $now = $gone;
            }
            if ($now !== null && $now['done'] !== $done) {
                $done = $now['done'];
                $steps = [];
            }
            $group = $from === 'minecraft' && isset(self::OWN[strtok($path, '/')]) ? (string) strtok($path, '/') : $from;
            $at = $steps === [] ? null : (string) max($steps);
            $list[] = ['id' => $id, 'group' => $group, 'name' => self::name($path), 'done' => $done, 'at' => $done && $at !== null && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d [+-]\d{4}$/D', $at) === 1 ? $at : null, 'steps' => count($steps)];
            $done && $groups[$group] = ($groups[$group] ?? 0) + 1;
        }

        return ['groups' => $groups, 'list' => array_slice($list, 0, self::MOST), 'cut' => count($list) > self::MOST];
    }

    /** @return list<string> the game's own in this version */
    public static function own(int $version): array
    {
        $all = [];
        foreach (self::OWN as $group => $since) {
            foreach ($since as $from => $names) {
                $from <= $version && array_push($all, ...array_map(fn (string $name): string => "minecraft:$group/$name", explode(' ', $names)));
            }
        }

        return $all;
    }

    /** "story/mine_stone" is "Mine stone", the beginning of a group is its name. */
    private static function name(string $path): ?string
    {
        $parts = explode('/', $path);
        $last = (string) end($parts);

        return Items::name($last === 'root' && count($parts) > 1 ? $parts[count($parts) - 2] : $last);
    }

    /** By command it is done, but the file says so only at the next save. */
    public function done(string $id, bool $done): void
    {
        $fresh = (array) Cache::get($this->key(), []);
        $id === '*' && $fresh = [];
        $fresh[$id] = ['done' => $done, 'at' => microtime(true)];
        Cache::put($this->key(), array_slice($fresh, -200, null, true), self::FRESH);
    }

    /**
     * Takes one away, or all, from somebody who is not on.
     *
     * @return bool whether they stayed away all the time
     */
    public function revoke(string $id, Away $away): bool
    {
        return Cache::lock("players:{$this->server->uuid}:write", 60)->block(15, function () use ($id, $away): bool {
            $files = new Files($this->server);
            foreach ($this->game->folders('advancements') as $folder) {
                $path = "$folder/$this->id.json";
                $old = $files->read($path, self::LARGEST);
                if ($old === null || $old === '') {
                    continue;
                }
                // Objects stay objects: an empty one must not come back as a list.
                $all = json_decode($old, false, 16);
                $all instanceof \stdClass || throw new Refused('broken', 409, 'advancements');
                $mine = array_filter(array_keys(get_object_vars($all)), fn (string|int $one): bool => $one !== 'DataVersion' && ($id === '*' || $one === $id));
                if ($mine === []) {
                    throw new Refused('has_it_not', 409);
                }
                foreach ($mine as $one) {
                    unset($all->{$one});
                }
                $away->sure();
                $files->replace($path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $old, $away->sure(...));
                Cache::forget($this->key());

                return $away->still();
            }
            throw new Refused('has_it_not', 409);
        });
    }

    private function key(): string
    {
        return "players:{$this->server->uuid}:advances:$this->id";
    }
}
