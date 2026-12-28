<?php

declare(strict_types=1);

namespace Players;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The world around somebody, from above. The extension Worlds (1.1 and newer) reads and draws the world; here a piece is cut out of what it kept.
 * Nothing of the world is read for this. Without Worlds, or without the right to see it, there is no map and nothing says that one is missing.
 */
final class Around
{
    /** Blocks from side to side. */
    public const array WIDE = [256, 512, 1024];

    /** Blocks along one side of what Worlds keeps as one picture, and the points of it: one for every four blocks. */
    private const int SIDE = 512;

    private const int POINTS = 128;

    private const array NAMES = ['minecraft:overworld' => 'overworld', 'minecraft:the_end' => 'end'];

    /** Whether this person can see maps of this server. */
    public static function here(User $user, Server $server): bool
    {
        return Extensions::isAvailable('worlds') && class_exists(\Worlds\Place::class) && class_exists(\Worlds\Colours::class)
            && method_exists(\Worlds\Place::class, 'of') && method_exists(\Worlds\Colours::class, 'png')
            && $user->can('ext.worlds.view', $server) && $user->can('file.read', $server) && self::open($server);
    }

    /** @return array{why: string|null, picture: string|null, left: int, top: int, wide: int, at: int|null} why: nether, unread */
    public static function of(Server $server, Game $game, string $world, int $x, int $z, int $wide): array
    {
        $size = intdiv(self::SIDE, self::POINTS);
        [$left, $top] = array_map(fn (int $middle): int => (int) floor(($middle - intdiv($wide, 2)) / $size) * $size, [$x, $z]);
        $none = ['picture' => null, 'left' => $left, 'top' => $top, 'wide' => $wide, 'at' => null];
        // From above there is only its roof.
        if ($world === 'minecraft:the_nether') {
            return ['why' => 'nether'] + $none;
        }
        $most = intdiv($wide, $size);
        $rows = array_fill(0, $most, str_repeat("\0", $most));
        $at = null;
        $places = [];
        foreach (self::where(ltrim($game->world(), '/'), $world) as [$folder, $dimension]) {
            $places = \Worlds\Place::of($server, $folder, $dimension)->whereNotNull('picture')
                ->whereBetween('x', [self::region($left), self::region($left + $wide - 1)])->whereBetween('z', [self::region($top), self::region($top + $wide - 1)])->get()->all();
            if ($places !== []) {
                break;
            }
        }
        foreach ($places as $place) {
            $raw = @gzuncompress((string) $place->picture, self::POINTS ** 2);
            if ($raw === false || strlen($raw) !== self::POINTS ** 2) {
                continue;
            }
            $at = max($at ?? 0, (int) $place->changed);
            // From here on everything in points of the picture.
            [$west, $north] = [intdiv($place->x * self::SIDE - $left, $size), intdiv($place->z * self::SIDE - $top, $size)];
            [$from, $to] = [max(0, $west), min($most, $west + self::POINTS)];
            for ($line = max(0, $north), $end = min($most, $north + self::POINTS); $line < $end; $line++) {
                $rows[$line] = substr_replace($rows[$line], substr($raw, ($line - $north) * self::POINTS + $from - $west, $to - $from), $from, $to - $from);
            }
        }
        if ($at === null || trim(implode('', $rows), "\0") === '') {
            return ['why' => 'unread'] + $none;
        }

        return ['why' => null, 'picture' => 'data:image/png;base64,'.base64_encode(\Worlds\Colours::png($rows)), 'at' => $at] + $none;
    }

    /** What Worlds may call the place: folder and dimension. @return list<array{string, string}> */
    public static function where(string $first, string $world): array
    {
        if (isset(self::NAMES[$world])) {
            return [[$first, self::NAMES[$world]]];
        }

        // Before 26.1 a further world of a server with plugins is a folder of its own.
        return [[$first, $world], ...(str_starts_with($world, 'minecraft:') && ! str_contains($world, '/') ? [[substr($world, 10), 'overworld']] : [])];
    }

    private static function region(int $block): int
    {
        return (int) floor($block / self::SIDE);
    }

    private static function open(Server $server): bool
    {
        return (bool) rescue(fn (): bool => ! method_exists(\Worlds\Allowed::class, 'open') || \Worlds\Allowed::open($server), false, false);
    }
}
