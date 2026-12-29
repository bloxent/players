<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Players\Others\OthersController;
use Players\Others\Profiles;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use RuntimeException;
use Throwable;

/** What the page shows. Nothing here changes anything on the server. */
final class PlayersController
{
    private const int PAGE = 50;

    /** Whether the menu shows the page at all: only for servers that look like Minecraft. */
    public function here(Request $request, Server $server): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        if (($known = self::known($request->user(), $server)) !== null) {
            return new JsonResponse($known);
        }
        try {
            $here = Game::of($server)->kind !== null;
        } catch (Throwable) {
            $here = true;
        }

        return new JsonResponse(['here' => $here]);
    }

    /** What is certain without asking the node; null where only the files of the server tell. */
    public static function known(User $user, Server $server): ?array
    {
        if (! Allowed::open($server)) {
            // Where the owner described the game and Plans keeps it closed, an administrator still sees the page: it says where to open it.
            return ['here' => $user->root_admin && ! empty(Profiles::of($server)['own'])];
        }
        if (! Rights::sees($user, $server)) {
            return ['here' => false];
        }
        if (($profile = Profiles::of($server)) !== null) {
            return ['here' => true, 'other' => $profile['name']];
        }

        // An egg for Minecraft asks for its licence; before the first start there are no files yet.
        return in_array('eula', (array) ($server->egg?->inherit_features ?? []), true) ? ['here' => true] : null;
    }

    public function index(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        $asked = $request->validate(['search' => 'nullable|string|max:64', 'show' => 'nullable|in:all,online,offline,allowed,ops,banned', 'sort' => 'nullable|in:seen,name', 'page' => 'nullable|integer|min:1|max:10000']);
        if (($profile = Profiles::of($server)) !== null) {
            return OthersController::index($request, $server, $profile);
        }
        $game = Game::of($server);
        $state = $states->read($server)->state;
        if ($game->kind === null) {
            return new JsonResponse(['game' => null, 'state' => $state]);
        }
        $known = People::of($server, $game);
        $online = Online::of($server, $game, $state);
        $people = self::together($known['people'], $online['people'], $game->bedrock());
        ['counts' => $counts, 'found' => $found] = self::chosen($people, $asked['show'] ?? 'all', (string) ($asked['search'] ?? ''), ($asked['sort'] ?? 'seen') === 'name');
        $pages = max(1, (int) ceil(count($found) / self::PAGE));
        $page = min($pages, (int) ($asked['page'] ?? 1));

        return new JsonResponse([
            'game' => $game->kind, 'state' => $state,
            'online' => ['source' => $online['source'], 'count' => $online['count'], 'max' => $online['max'], 'whole' => $online['whole'], 'names' => array_values(array_filter(array_column($online['people'], 'name')))],
            'allowlist' => $game->allowlist(), 'level' => $game->level(), 'spawn' => $game->start($server)['spawn'] !== null,
            'counts' => $counts, 'cut' => $known['cut'], 'problems' => (object) (($game->problem === null ? [] : ['server.properties' => $game->problem]) + $known['problems']),
            'people' => $this->named(array_map(fn (int $n): array => $people[$n], array_slice($found, ($page - 1) * self::PAGE, self::PAGE)), $server, $game),
            'found' => count($found), 'page' => $page, 'pages' => $pages,
            'can' => Rights::of($user, $server, $state),
        ] + self::figures($user, $server));
    }

    /** The chart of the day from the extension Insights, and whether it has the picture of the week. Without it: nothing. @return array{day: mixed, week: bool} */
    public static function figures(User $user, Server $server): array
    {
        return ['day' => event('insights.figures', [$user, $server, 'day'])[0] ?? null, 'week' => Extensions::isAvailable('insights') && class_exists(\Insights\Heat::class) && $user->can('ext.insights.view', $server)];
    }

    public function person(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        $asked = $request->validate(['who' => 'required|string|max:64']);
        abort_if(Profiles::of($server) !== null, 404);
        $game = Game::of($server);
        $state = $states->read($server)->state;
        abort_if($game->kind === null, 404);
        $online = Online::of($server, $game, $state);
        $known = People::of($server, $game);
        $person = self::pick(self::together($known['people'], $online['people'], $game->bedrock()), $asked['who']);
        abort_if($person === null, 404);

        $items = Rights::may($user, $server, 'inventory');
        $files = new Files($server);
        $body = $statistics = $problem = null;
        // Only for those who have a file: the node writes an error into its log for each one asked for in vain.
        if ($person['id'] !== null && ($person['played'] || $known['cut'])) {
            foreach (['data' => 'dat', 'stats' => 'json'] as $what => $ending) {
                try {
                    $file = $files->newest($game->folders($what), "{$person['id']}.$ending", 2_000_000);
                    if ($file !== null) {
                        $what === 'data' ? $body = Body::read($file) : $statistics = Body::statistics($file) ?? throw new RuntimeException('Not statistics');
                    }
                } catch (DaemonConnectionException $lost) {
                    throw $lost;
                } catch (RuntimeException) {
                    $problem = true;
                }
            }
        }
        if ($person['name'] === null && $person['id'] !== null) {
            $person['name'] = $body['name'] ?? Mojang::look($person['id'])['name'] ?? null;
            $person['name'] !== null && People::learn($server, $person['id'], $person['name']);
        }
        if ($body !== null) {
            $body = array_diff_key($body, ['name' => 1, 'version' => 1], $items ? [] : ['worn' => 1, 'hotbar' => 1, 'pack' => 1, 'ender' => 1]);
        }

        $start = $game->start($server);
        $can = Rights::of($user, $server, $state);
        // Only where the server has a plugin for it: the game has no command that lets people fly.
        if (! $start['fly']) {
            $can['actions'] = array_values(array_diff($can['actions'], ['fly']));
            $can['closed'] = array_values(array_diff($can['closed'], ['fly']));
        }

        return new JsonResponse([
            'desk' => self::desk($game, $start) + ['maps' => ! $game->bedrock() && Around::here($user, $server), 'skins' => $person['id'] !== null && Names::atMojang($person['id']) && Rules::get('mojang')], 'game' => $game->kind, 'state' => $state, 'person' => $person, 'body' => $body, 'statistics' => $statistics, 'unreadable' => $problem === true,
            'visits' => $person['name'] !== null && ! $game->bedrock() ? (new History($server))->person($person['name'], $state === 'running') : [],
            'level' => $game->level(), 'spawn' => $start['spawn'] !== null, 'names' => array_values(array_filter(array_column($online['people'], 'name'))),
            'can' => $can,
        ]);
    }

    /**
     * What this version of the game can do, so that the page offers nothing else.
     *
     * @param  array<string, mixed>  $start
     * @return array<string, mixed>
     */
    private static function desk(Game $game, array $start): array
    {
        [$bedrock, $version] = [$game->bedrock(), $start['version']];

        return [
            // Whether the server can be asked how somebody is now.
            'live' => ! $bedrock && $version >= 1519 && Rules::get('live'),
            'worlds' => $start['worlds'], 'border' => $start['border'], 'low' => $bedrock || $version >= 2860 ? -64 : 0,
            // Damage by any number, or only in the three steps of the effect.
            'exact' => $bedrock || Commands::hurts($version),
            'points' => ! $bedrock && $version >= 1519,
            'forever' => ! $bedrock && $version >= 3337,
            // The number of a named or enchanted thing can only be changed since 1.20.5.
            'counts' => $version >= 3837, 'plugins' => $game->plugins,
            'effects' => Effects::all($bedrock, $version), 'advancements' => ! $bedrock && $version >= 1139,
            // One thing can be copied to another place by a command since 1.17.
            'moves' => ! $bedrock && $version >= 2724,
        ];
    }

    /** How somebody is right now. Asks the server's console, so only while the page is open and looked at. */
    public function live(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server), 403);
        $asked = $request->validate(['who' => 'required|string|max:64', 'fresh' => 'nullable|boolean']);
        abort_if(Profiles::of($server) !== null, 404);
        $game = Game::of($server);
        abort_if($game->kind === null, 404);
        if ($states->read($server)->state !== 'running') {
            return new JsonResponse(['why' => 'offline']);
        }
        $name = $asked['who'];
        if (! Names::fits($name, false)) {
            // By the id: only a name goes into a command.
            $name = self::pick(People::of($server, $game)['people'], $name)['name'] ?? '';
        }
        if (! Names::fits((string) $name, false)) {
            return new JsonResponse(['why' => 'name']);
        }
        $items = Rights::may($user, $server, 'inventory');
        $state = Live::of($server, $game, $name, $items, (bool) ($asked['fresh'] ?? false));
        if (is_string($state)) {
            return new JsonResponse(['why' => $state]);
        }
        // What the console was not asked stays as the file says it.
        $state['body'] = array_diff_key($state['body'], array_flip(['name', 'version', 'first', 'last', 'health_most', ...($items ? [] : ['worn', 'hotbar', 'pack', 'ender'])]));

        return new JsonResponse($state);
    }

    /** Faces for the people on the page. New ones a few at a time; the page asks again for the rest. */
    public function faces(Request $request, Server $server): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        $ids = $request->validate(['ids' => 'required|array|min:1|max:50', 'ids.*' => 'required|string|size:36'])['ids'];
        $until = microtime(true) + 6;
        $new = 0;
        $faces = [];
        $more = false;
        foreach (array_unique($ids) as $id) {
            $id = strtolower((string) $id);
            $look = Mojang::look($id, false);
            if ($look === null && Rules::get('mojang')) {
                // Only people of this server are asked for, so that nobody uses the panel to look up others.
                if ($new < 10 && microtime(true) < $until) {
                    $known ??= array_column(People::of($server, Game::of($server))['people'], 'id');
                    $new++;
                    $look = in_array($id, $known, true) ? Mojang::look($id) : ['face' => null];
                } else {
                    $more = true;
                }
            }
            if ($look !== null) {
                $faces[$id] = $look['face'];
            }
        }

        return new JsonResponse(['faces' => (object) $faces, 'more' => $more]);
    }

    public function history(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        $asked = $request->validate(['day' => 'nullable|date_format:Y-m-d']);
        if (Profiles::of($server) !== null || Game::of($server)->kind !== 'java') {
            return new JsonResponse(['day' => null, 'days' => [], 'visits' => [], 'most' => 0, 'whole' => true]);
        }

        return new JsonResponse((new History($server))->day($asked['day'] ?? null, $states->read($server)->state === 'running'));
    }

    /**
     * How many of each kind there are, and those somebody asked for in their order. One walk through the list, and one word for each to sort by:
     * a server may know twenty thousand people.
     *
     * @param  list<array<string, mixed>>  $people
     * @return array{counts: array<string, int>, found: list<int>} found: where they stand in the list
     */
    public static function chosen(array $people, string $show, string $search, bool $byName): array
    {
        $search = mb_strtolower(trim($search));
        $counts = ['all' => count($people), 'online' => 0, 'offline' => 0, 'allowed' => 0, 'ops' => 0, 'banned' => 0];
        $order = [];
        foreach ($people as $n => $one) {
            $counts[$one['online'] ? 'online' : 'offline']++;
            $one['allowed'] && $counts['allowed']++;
            $one['op'] !== null && $counts['ops']++;
            $one['ban'] !== null && $counts['banned']++;
            $is = match ($show) {
                'all' => true, 'online' => $one['online'], 'offline' => ! $one['online'], 'allowed' => $one['allowed'], 'ops' => $one['op'] !== null, default => $one['ban'] !== null,
            };
            $name = (string) $one['name'];
            if ($is && ($search === '' || str_contains(mb_strtolower($name), $search) || str_contains((string) $one['id'], $search) || $one['xuid'] === $search)) {
                $order[$n] = ($byName ? '' : ($one['online'] ? '0' : '1').sprintf('%011d', 99_999_999_999 - max(0, (int) $one['seen']))).($one['name'] === null ? '1' : '0').strtolower($name)."\0".$one['id'];
            }
        }
        asort($order, SORT_STRING);

        return ['counts' => $counts, 'found' => array_keys($order)];
    }

    /**
     * Puts those who are there now into the list of those who are known.
     *
     * @param  list<array<string, mixed>>  $people
     * @param  list<array{name: string, id: string|null}>  $online
     * @return list<array<string, mixed>>
     */
    public static function together(array $people, array $online, bool $bedrock): array
    {
        $ids = $names = [];
        foreach ($people as $n => $one) {
            $people[$n]['online'] = false;
            $one['id'] !== null && $ids[$one['id']] = $n;
            $one['name'] !== null && $names[mb_strtolower($one['name'])] ??= $n;
        }
        foreach ($online as $one) {
            $n = $ids[$one['id'] ?? ''] ?? $names[mb_strtolower($one['name'])] ?? null;
            if ($n === null) {
                $people[] = ['id' => $one['id'], 'xuid' => null, 'name' => $one['name'], 'seen' => null, 'allowed' => false, 'op' => null, 'ban' => null, 'played' => false, 'online' => true];
            } else {
                $people[$n]['online'] = true;
                $people[$n]['name'] ??= $one['name'];
            }
        }

        return $people;
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return array<string, mixed>|null
     */
    public static function pick(array $people, string $who): ?array
    {
        return array_find($people, fn (array $one): bool => $one['id'] === strtolower($who) || $one['xuid'] === $who)
            ?? array_find($people, fn (array $one): bool => $one['name'] !== null && mb_strtolower($one['name']) === mb_strtolower($who));
    }

    /** Somebody without a name is looked up in their own file, a few at a time. @param  list<array<string, mixed>>  $people @return list<array<string, mixed>> */
    private function named(array $people, Server $server, Game $game): array
    {
        $left = 8;
        foreach ($people as $n => $one) {
            if ($one['name'] === null && $one['played'] && $left-- > 0) {
                try {
                    $file = (new Files($server))->newest($game->folders('data'), "{$one['id']}.dat", 2_000_000);
                    $name = $file === null ? null : Body::read($file)['name'];
                } catch (RuntimeException) {
                    continue;
                }
                if ($name !== null) {
                    $people[$n]['name'] = $name;
                    People::learn($server, $one['id'], $name);
                }
            }
        }

        return $people;
    }
}
