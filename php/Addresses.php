<?php

declare(strict_types=1);

namespace Players;

use Pterodactyl\Models\Server;

/** The addresses a Java server keeps out. An address says where somebody lives, roughly, so only a right of its own shows them. */
final class Addresses
{
    public const string FILE = 'banned-ips.json';

    private const int PAGE = 50;

    private const int MOST = 10_000;

    /**
     * @return array{problem: string|null, found: int, page: int, pages: int, all: int, list: list<array<string, mixed>>}
     */
    public static function of(Server $server, string $search, int $page): array
    {
        $problem = null;
        try {
            $rows = Lists::rows((new Files($server))->read('/'.self::FILE, Lists::MOST));
        } catch (Refused $refused) {
            [$rows, $problem] = [[], $refused->getMessage()];
        }
        $rows === null && $problem = 'broken';
        $all = Timed::addresses($server, self::good($rows ?? []));
        $found = array_values(array_filter($all, fn (array $one): bool => $search === '' || str_contains($one['ip'], $search) || mb_stripos($one['reason'], $search) !== false));
        $pages = max(1, (int) ceil(count($found) / self::PAGE));
        $page = min($pages, $page);

        return ['problem' => $problem, 'all' => count($all), 'found' => count($found), 'page' => $page, 'pages' => $pages, 'list' => array_slice($found, ($page - 1) * self::PAGE, self::PAGE)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{ip: string, reason: string, source: string, created: string, expires: string}> the newest first; those that are over are left out
     */
    public static function good(array $rows): array
    {
        $all = [];
        foreach (array_slice($rows, 0, self::MOST) as $row) {
            $ip = $row['ip'] ?? null;
            if (! is_string($ip) || $ip === '' || strlen($ip) > 60 || preg_match('/^[0-9A-Fa-f.:%\w]+$/D', $ip) !== 1) {
                continue;
            }
            $one = ['ip' => $ip];
            foreach (['reason', 'source', 'created', 'expires'] as $what) {
                $one[$what] = is_string($row[$what] ?? null) ? mb_substr($row[$what], 0, 300) : '';
            }
            $end = in_array($one['expires'], ['', 'forever'], true) ? false : strtotime($one['expires']);
            if ($end === false || $end >= time()) {
                $all[] = $one;
            }
        }
        usort($all, fn (array $a, array $b): int => (int) strtotime($b['created']) <=> (int) strtotime($a['created']));

        return $all;
    }
}
