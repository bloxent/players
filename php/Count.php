<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Players\Others\Profiles;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * How many are on, for the first page of a server and for the list of servers. It never writes into a console: what the page Players found a moment ago
 * counts, then the answer the game gives to everybody who has it in their server list, then what the extension Insights counted last.
 */
final class Count
{
    /** Seconds one answer of a game is good for, and one that did not come. */
    private const int GOOD = 55;

    private const int SILENT = 180;

    /** Seconds a list of servers may take for asking. What is left comes with the next look. */
    private const float TIME = 1.5;

    /** @return array{count: int, max: int|null, names: list<string>}|null null: not known */
    public static function of(Server $server, bool $ask = true): ?array
    {
        $known = Online::known($server);
        if ($known !== null && $known['source'] !== 'off') {
            return ['count' => $known['count'], 'max' => $known['max'], 'names' => array_column($known['people'], 'name')];
        }

        return self::asked($server, $ask) ?? self::counted($server);
    }

    /**
     * The answer of the game itself.
     *
     * @return array{count: int, max: int|null, names: list<string>}|null
     */
    private static function asked(Server $server, bool $ask): ?array
    {
        $kind = self::kind($server);
        if ($kind === null || $server->allocation === null) {
            return null;
        }
        $key = "players:$server->uuid:count";
        $last = Cache::get($key);
        if ($last !== null || ! $ask) {
            return $last ?: null;
        }
        // Whoever asks in the same moment does not ask again.
        Cache::put($key, false, 10);
        $start = microtime(true);
        $found = Online::ping($server, $kind === 'bedrock');
        $quick = microtime(true) - $start < Online::QUICK;
        $found = $found === null ? null : ['count' => $found['count'], 'max' => $found['max'], 'names' => count($found['people']) === $found['count'] ? array_column($found['people'], 'name') : []];
        Cache::put($key, $found ?? false, $found !== null ? self::GOOD : ($quick ? 20 : self::SILENT));

        return $found;
    }

    /**
     * What Insights counted, up to three minutes ago: only for a game that was not asked or does not answer.
     *
     * @return array{count: int, max: null, names: array{}}|null
     */
    private static function counted(Server $server): ?array
    {
        if (! Extensions::isAvailable('insights') || ! class_exists(\Insights\Insights::class)) {
            return null;
        }
        $now = rescue(fn (): ?array => \Insights\Insights::now($server), report: false);
        // A server that is off has nobody to count.
        $said = ($now['state'] ?? null) === 'running' ? $now['players'] ?? null : null;

        return is_int($said) ? ['count' => $said, 'max' => null, 'names' => []] : null;
    }

    /**
     * One answer for a whole list of servers.
     *
     * @param  list<string>  $uuids
     * @return array<string, array{count: int, max: int|null}>
     */
    public static function several(User $user, array $uuids): array
    {
        $until = microtime(true) + self::TIME;
        $all = [];
        foreach (Server::query()->whereIn('uuid', $uuids)->with(['egg', 'allocation', 'node', 'subusers'])->get() as $server) {
            if (! $user->root_admin && $server->owner_id !== $user->id && ! $server->subusers->contains('user_id', $user->id)) {
                continue;
            }
            if ($server->status !== null || ! Allowed::open($server) || ! Rights::sees($user, $server)) {
                continue;
            }
            $found = self::of($server, microtime(true) < $until);
            if ($found !== null) {
                $all[$server->uuid] = ['count' => $found['count'], 'max' => $found['max']];
            }
        }

        return $all;
    }

    /** Without asking the node: from what the page found before, else from the egg. */
    private static function kind(Server $server): ?string
    {
        if (Profiles::of($server) !== null) {
            return null;
        }
        $known = Cache::get("players:$server->uuid:game")[0] ?? null;
        if (is_string($known)) {
            return $known;
        }

        return match (true) {
            in_array('eula', (array) ($server->egg?->inherit_features ?? []), true) => 'java',
            preg_match('/bedrock/i', (string) $server->egg?->name) === 1 => 'bedrock',
            default => null,
        };
    }
}
