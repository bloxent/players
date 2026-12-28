<?php

declare(strict_types=1);

namespace Players;

/** Which effects a version of the game has, and which somebody has now. Their names stand in resources/lang ("effect"). */
final class Effects
{
    /** The number before 1.13, and the version it came with. @var array<string, array{int, int}> */
    private const array JAVA = [
        'speed' => [1, 0], 'slowness' => [2, 0], 'haste' => [3, 0], 'mining_fatigue' => [4, 0], 'strength' => [5, 0], 'instant_health' => [6, 0], 'instant_damage' => [7, 0], 'jump_boost' => [8, 0],
        'nausea' => [9, 0], 'regeneration' => [10, 0], 'resistance' => [11, 0], 'fire_resistance' => [12, 0], 'water_breathing' => [13, 0], 'invisibility' => [14, 0], 'blindness' => [15, 0],
        'night_vision' => [16, 0], 'hunger' => [17, 0], 'weakness' => [18, 0], 'poison' => [19, 0], 'wither' => [20, 0], 'health_boost' => [21, 0], 'absorption' => [22, 0], 'saturation' => [23, 0],
        'glowing' => [24, 169], 'levitation' => [25, 169], 'luck' => [26, 169], 'unluck' => [27, 169], 'slow_falling' => [28, 1519], 'conduit_power' => [29, 1519], 'dolphins_grace' => [30, 1519],
        'bad_omen' => [31, 1952], 'hero_of_the_village' => [32, 1952], 'darkness' => [33, 3105], 'trial_omen' => [34, 3953], 'raid_omen' => [35, 3953], 'wind_charged' => [36, 3953], 'weaving' => [37, 3953],
        'oozing' => [38, 3953], 'infested' => [39, 3953], 'breath_of_the_nautilus' => [40, 4671],
    ];

    /** Bedrock has these besides, or calls them something else. */
    private const array BEDROCK = ['fatal_poison', 'village_hero'];

    private const array NOT_BEDROCK = ['glowing', 'luck', 'unluck', 'dolphins_grace', 'hero_of_the_village', 'breath_of_the_nautilus'];

    /** So many are shown at most: a plugin or a mod can give any number. */
    private const int MOST = 60;

    /** @return list<string> ids without "minecraft:" */
    public static function all(bool $bedrock, int $version): array
    {
        return $bedrock ? [...array_values(array_diff(array_keys(self::JAVA), self::NOT_BEDROCK)), ...self::BEDROCK]
            : array_keys(array_filter(self::JAVA, fn (array $one): bool => $one[1] <= $version));
    }

    /**
     * What somebody has now, out of their data.
     *
     * @param  array<string, mixed>  $tags
     * @return list<array{id: string, level: int, seconds: int|null}> seconds null: without an end
     */
    public static function on(array $tags): array
    {
        $found = [];
        foreach (array_slice((array) ($tags['active_effects'] ?? $tags['ActiveEffects'] ?? []), 0, self::MOST) as $one) {
            if (! is_array($one)) {
                continue;
            }
            $id = $one['id'] ?? $one['Id'] ?? null;
            // Numbers above 127 come back as negative ones.
            $id = is_int($id) ? array_find_key(self::JAVA, fn (array $known): bool => $known[0] === ($id & 255)) : $id;
            if (! is_string($id) || strlen($id) > 200 || preg_match('/^(?:[a-z0-9_.-]+:)?[a-z0-9_.\/-]+$/D', $id) !== 1) {
                continue;
            }
            [$level, $ticks] = [$one['amplifier'] ?? $one['Amplifier'] ?? 0, $one['duration'] ?? $one['Duration'] ?? 0];
            $found[] = ['id' => str_replace('minecraft:', '', $id), 'level' => (is_int($level) ? $level & 255 : 0) + 1, 'seconds' => is_int($ticks) && $ticks >= 0 ? intdiv($ticks, 20) : null];
        }

        return $found;
    }
}
