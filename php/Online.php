<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Throwable;

/** Who is there now. The server list answer is asked first, then the console, then the log; the page says which it was. */
final class Online
{
    /** Seconds within which a machine says that nobody listens there. */
    public const float QUICK = 0.5;

    /** @return array{source: string, count: int, max: int|null, whole: bool, people: list<array{name: string, id: string|null}>} */
    public static function of(Server $server, Game $game, string $state): array
    {
        if ($state !== 'running') {
            return ['source' => 'off', 'count' => 0, 'max' => null, 'whole' => true, 'people' => []];
        }

        // One question at a time, however many people look at the page.
        try {
            return Cache::lock("players:$server->uuid:asking", 30)->block(12, fn (): array => Cache::remember("players:$server->uuid:online", 25, fn (): array => self::ask($server, $game)));
        } catch (LockTimeoutException) {
            return ['source' => 'log', 'count' => 0, 'max' => null, 'whole' => false, 'people' => []];
        }
    }

    /** What the last question found, without asking and without waiting. @return array{people: list<array{name: string, id: string|null}>, ...}|null */
    public static function known(Server $server): ?array
    {
        return Cache::get("players:$server->uuid:online");
    }

    public static function forget(Server $server): void
    {
        Cache::forget("players:$server->uuid:online");
    }

    /** @return array{source: string, count: int, max: int|null, whole: bool, people: list<array{name: string, id: string|null}>} */
    private static function ask(Server $server, Game $game): array
    {
        $ping = $game->bedrock() ? null : self::ping($server);
        // The answer holds twelve people at most, and an owner can hide them.
        if ($ping && count($ping['people']) === $ping['count']) {
            return ['source' => 'ping', 'whole' => true] + $ping;
        }
        if (Rules::get('console')) {
            try {
                $lines = (new Console($server))->send('list', fn (array $lines): bool => ($found = Console::people($lines, $game->bedrock())) !== null && count($found['names']) >= $found['count']);
                if ($found = Console::people($lines, $game->bedrock())) {
                    return ['source' => 'console', 'count' => $found['count'], 'max' => $found['max'], 'whole' => count($found['names']) === $found['count'],
                        'people' => array_map(fn (string $name): array => ['name' => $name, 'id' => null], $found['names'])];
                }
            } catch (Throwable $problem) {
                report_if(! $problem instanceof Refused, $problem);
            }
        }
        if ($ping) {
            return ['source' => 'ping', 'whole' => false] + $ping;
        }
        $visits = new Visits;
        try {
            $whole = (new Files($server))->lines('/logs/latest.log', $visits->feed(...), 32_000_000, microtime(true) + 8);
        } catch (Refused) {
            $whole = false;
        }
        $names = $visits->present();

        return ['source' => 'log', 'count' => count($names), 'max' => null, 'whole' => $whole && ! $visits->rolled(), 'people' => array_map(fn (string $name): array => ['name' => $name, 'id' => null], $names)];
    }

    /** @return array{count: int, max: int, people: list<array{name: string, id: string|null}>}|null */
    public static function ping(Server $server, bool $bedrock = false): ?array
    {
        $place = $server->allocation;
        // The addresses come from the administrator of the panel, never from the people of the server.
        $hosts = array_values(array_unique(array_filter([in_array($place->ip, ['0.0.0.0', '::'], true) ? null : $place->ip, $place->ip_alias, $server->node->fqdn])));
        $key = "players:$server->uuid:address:$place->id";
        $known = Cache::get($key);
        if ($known === '') {
            return null;
        }
        $start = microtime(true);
        foreach ($known === null ? $hosts : array_unique([$known, ...$hosts]) as $host) {
            if ($found = $bedrock ? Ping::bedrock($host, $place->port) : Ping::ask($host, $place->port)) {
                Cache::put($key, $host, 3600);
                Cache::forget("$key:slow");

                return $found;
            }
        }
        // Not reachable from here, or the answer is switched off: do not wait for it again soon. A game that is off or just starting says no at once,
        // and asking it again costs nothing. Where it takes long, the pause grows: a busy machine misses one question, a closed door misses them all.
        $slow = microtime(true) - $start >= self::QUICK;
        $times = $slow ? (int) Cache::get("$key:slow") + 1 : 0;
        Cache::put("$key:slow", $times, 3600);
        Cache::put($key, '', [15, 15, 60][$times] ?? 300);

        return null;
    }
}
