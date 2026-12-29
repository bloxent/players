<?php

// A very large server: 300 people on, 20,000 known, each with a file of today and one of before. The node is only pretended; what is measured is what
// the panel does with its answers. Alone: tests/alone.sh many
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Players\PlayersController;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Models\{Allocation, Egg, Node, Server, User};

require_once '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Written to a disk and read back, as a panel with several workers has to.
config(['cache.stores.many' => ['driver' => 'file', 'path' => '/tmp/many']]);
Cache::setDefaultDriver('many');
$empty = memory_get_usage();

$known = 20_000;
$here = 300;
$id = fn (int $n): string => sprintf('%08x-0000-4000-8000-%012x', $n * 7919 % 0xFFFFFFFF, $n);
$name = fn (int $n): string => 'Player_'.base_convert((string) $n, 10, 36);
$entry = fn (string $file, int $size, int $when, bool $folder = false): array => ['name' => $file, 'created' => date(DATE_ATOM, $when), 'modified' => date(DATE_ATOM, $when), 'mode' => '-rw-r--r--', 'mode_bits' => '644', 'size' => $size, 'directory' => $folder, 'file' => ! $folder, 'symlink' => false, 'mime' => 'application/octet-stream'];
$now = time();
$files = [];
for ($n = 0; $n < $known; $n++) {
    $files[] = $entry($id($n).'.dat', 4000, $now - $n * 60);
    $files[] = $entry($id($n).'.dat_old', 4000, $now - $n * 60 - 9);
}
$folders = [
    '/' => json_encode([$entry('server.properties', 900, $now), $entry('usercache.json', 9, $now), $entry('whitelist.json', 9, $now), $entry('ops.json', 9, $now), $entry('banned-players.json', 9, $now), $entry('world', 0, $now, true)]),
    '/world' => json_encode([$entry('playerdata', 0, $now, true)]), '/world/playerdata' => json_encode($files),
];
unset($files);
$people = fn (int $from, int $to, array $more = []): string => json_encode(array_map(fn (int $n): array => ['uuid' => $id($n), 'name' => $name($n)] + $more, range($from, $to)));
$texts = ['/server.properties' => "level-name=world\nwhite-list=true\nserver-port=25565\n", '/usercache.json' => $people(0, 9999), '/whitelist.json' => $people(0, 19_999), '/ops.json' => $people(0, 9, ['level' => 4]), '/banned-players.json' => $people(500, 1499, ['reason' => 'x', 'expires' => 'forever', 'source' => 'a', 'created' => ''])];
$asked = [];
Http::fake(function ($request) use ($folders, $texts, &$asked) {
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
    $path = (string) parse_url($request->url(), PHP_URL_PATH);
    $asked[] = $path;

    return Http::response(str_ends_with($path, 'list-directory') ? $folders[$query['directory']] ?? '[]' : $texts[$query['file']] ?? '', isset($query['file']) && ! isset($texts[$query['file']]) ? 404 : 200);
});
$node = (new Node)->forceFill(['id' => 1, 'uuid' => 'n', 'fqdn' => 'node.test', 'scheme' => 'http', 'daemon_listen' => 8080, 'daemon_token' => encrypt('x')]);
$server = (new Server)->forceFill(['id' => 1, 'uuid' => '11111111-1111-4111-8111-111111111111', 'uuid_short' => '11111111', 'owner_id' => 1, 'node_id' => 1, 'status' => null])->setRelation('node', $node)
    ->setRelation('egg', (new Egg)->forceFill(['id' => 1, 'uuid' => 'e', 'name' => 'Paper', 'features' => ['eula']]))->setRelation('allocation', (new Allocation)->forceFill(['id' => 1, 'ip' => '127.0.0.1', 'port' => 25565]));
$user = (new User)->forceFill(['id' => 1, 'root_admin' => true, 'username' => 'a']);
$state = new class implements ReadsServerState
{
    public function read(Server $server): Pterodactyl\Data\ServerState
    {
        $made = (new ReflectionClass(Pterodactyl\Data\ServerState::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($made, 'state'))->setValue($made, 'running');

        return $made;
    }
};
$bad = $count = 0;
$is = function (string $what, bool $right, string $said = '') use (&$bad, &$count): void {
    $count++;
    $right || $bad++;
    $right || print("WRONG $what $said\n");
};
$online = fn (): bool => Cache::put("players:$server->uuid:online", ['source' => 'console', 'count' => $here, 'max' => 500, 'whole' => true, 'people' => array_map(fn (int $n): array => ['name' => $name($n * 3), 'id' => null], range(0, $here - 1))], 600);
// How long the processor worked on it, beside the time on the clock: the second one grows with whatever else the machine does.
$cpu = function (): float {
    $used = getrusage();

    return $used['ru_utime.tv_sec'] + $used['ru_stime.tv_sec'] + ($used['ru_utime.tv_usec'] + $used['ru_stime.tv_usec']) / 1e6;
};
$look = function (array $ask) use ($server, $user, $state, $app, $cpu): array {
    $request = Request::create('/', 'GET', $ask);
    $request->setUserResolver(fn (): User => $user);
    $start = microtime(true);
    $busy = $cpu();
    $said = json_decode((new PlayersController)->index($request, $server, $state)->getContent(), true);

    return [$said, (microtime(true) - $start) * 1000, ($cpu() - $busy) * 1000];
};
Cache::put("players:$server->uuid:begin", ['modern' => true, 'spawn' => null, 'version' => 4189, 'worlds' => [], 'border' => null, 'fly' => false], 600);
$online();
// The answers of the pretended node lie in the memory all the time; what counts is what the look adds.
$before = memory_get_usage();
ini_set('memory_limit', (string) (134_217_728 + $before - $empty));
memory_reset_peak_usage();
[$first, $took, $worked] = $look([]);
printf("first look %d ms (%d ms of work), at most %d MB of memory, %d questions to the node, %.1f MB kept\n", $took, $worked, (memory_get_peak_usage() - $before) / 1048576, count($asked), array_sum(array_map(filesize(...), array_map(strval(...), iterator_to_array(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator('/tmp/many', FilesystemIterator::SKIP_DOTS)), '/./'), false)))) / 1048576);
$is('all are known', $first['counts']['all'] === $known && $first['cut'] === false, json_encode([$first['counts'], $first['cut']]));
$is('all who are on', $first['counts']['online'] === $here);
$is('counts', [$first['counts']['allowed'], $first['counts']['ops'], $first['counts']['banned']] === [$known, 10, 1000], json_encode($first['counts']));
$is('those who are on come first, the newest first', array_column($first['people'], 'name') === array_map(fn (int $n): string => $name($n * 3), range(0, count($first['people']) - 1)));
// By the work, not by the clock: beside other tests the clock said anything from 2.1 to 3.4 seconds for the same 1.3 of work.
$is('the first look in time', $worked < 1800, (string) $worked);
$questions = count($asked);
$times = [];
$start = microtime(true);
Cache::get("players:$server->uuid:people");
printf("reading what is kept back %d ms\n", (microtime(true) - $start) * 1000);
foreach ([[], ['page' => 200], ['search' => 'player_ab'], ['sort' => 'name'], ['show' => 'offline', 'page' => 7], ['show' => 'banned']] as $ask) {
    [$said, $took] = $look($ask);
    $times[] = $took;
    printf("%-34s %4d ms, %5d found\n", json_encode((object) $ask), $took, $said['found']);
    $names = array_column($said['people'], 'name');
    if (($ask['sort'] ?? '') === 'name') {
        $sorted = $names;
        usort($sorted, strcasecmp(...));
        $is('by name', $names === $sorted);
    }
    $is('they are what was asked for', $said['people'] !== [] && array_all($said['people'], fn (array $one): bool => match (true) {
        isset($ask['search']) => str_contains(strtolower($one['name']), $ask['search']), ($ask['show'] ?? '') === 'banned' => $one['ban'] !== null, ($ask['show'] ?? '') === 'offline' => ! $one['online'], default => true,
    }));
}
$is('every further look in time', max($times) < 600, (string) max($times));
$is('and nobody asks the node again', count($asked) === $questions, (string) (count($asked) - $questions));
// The list of a folder comes in pieces: names that look like the end of an entry, nothing in it, and a node that stops in the middle.
$odd = ['a{b}c.dat', 'q"}.dat', '\\{.dat', 'ünï.dat', str_repeat('x', 90_000).'.dat', '].dat'];
foreach ([['whole', json_encode(array_map(fn (string $one): array => $entry($one, 5, $now), $odd)), $odd], ['nothing', '[]', []], ['nothing at all', 'null', []], ['cut', substr((string) json_encode(array_map(fn (string $one): array => $entry($one, 5, $now), $odd)), 0, -40), null], ['cut between two', '['.json_encode($entry('a.dat', 5, $now)).',', null]] as [$what, $text, $want]) {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(fn ($request) => Http::response(str_contains($request->url(), 'odd') ? $text : json_encode([$entry('odd', 0, $now, true)])));
    try {
        $names = array_map(strval(...), array_keys((new Players\Files($server))->in('/odd') ?? ['too long']));
    } catch (Players\Refused $problem) {
        $names = $problem->getMessage() === 'unread' ? null : $problem->getMessage();
    }
    $is("a list: $what", $names === $want, substr((string) json_encode($names), 0, 200));
}
// The node cannot say who played, because a file went away while it counted: the lists are still shown, and the page says what is missing.
$broken = true;
Http::swap(new Illuminate\Http\Client\Factory);
Http::fake(function ($request) use ($folders, $texts, &$broken) {
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
    $list = str_contains($request->url(), 'list-directory');

    return $list && $query['directory'] === '/world/playerdata' && $broken ? Http::response('{"error":"x"}', 500) : Http::response($list ? $folders[$query['directory']] ?? '[]' : $texts[$query['file']] ?? '', $list || isset($texts[$query['file']]) ? 200 : 404);
});
Players\People::forget($server);
[$said] = $look([]);
$is('without the files of the people', [$said['counts']['allowed'], $said['problems']] === [$known, ['playerdata' => 'unread']], json_encode([$said['counts'], $said['problems']]));
$broken = false;
Illuminate\Support\Carbon::setTestNow(now()->addSeconds(12));
$is('and soon again with them', $look([])[0]['problems'] === []);
echo $bad ? "$bad of $count wrong\n" : "$count right\n";
exit($bad ? 1 : 0);
