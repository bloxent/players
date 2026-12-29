<?php

// Boxes and bundles in the real game: php tests/live-box.php <uuid of a running Java server> <name of somebody who is on it and has nothing with them>.
// Everything goes the way the page goes. It empties the inventory of that person before and after, so it is not for a server people play on.
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Players\{DoingController, Game, Live, Talk};
use Pterodactyl\Models\Server;

require_once '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[, $uuid, $who] = $argv + [1 => '', 2 => ''];
($server = Server::query()->where('uuid', $uuid)->first()) !== null && $who !== '' || exit("usage: live-box.php <server uuid> <name>\n");
$user = $server->user;
$game = Game::of($server);
$version = $game->start($server)['version'];
$right = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$right, &$wrong): void {
    $want === $got ? $right++ : print("WRONG $what: wanted ".json_encode($want).', got '.json_encode($got)."\n") && $wrong++;
};
$talk = new Talk($server, $version);
$say = fn (string ...$lines): ?array => $talk->say(array_values($lines));
$do = function (array $asked) use ($server, $user, $who): array {
    $request = Request::create('/', 'POST', $asked + ['name' => $who]);
    $request->setUserResolver(fn () => $user);

    return json_decode((new DoingController)($request, $server)->getContent(), true);
};
$things = function () use ($server, $game, $who): array {
    // What was done here went past the page, so the page has to be told to ask anew, as often as it is needed.
    Live::forget($server, $who);
    RateLimiter::clear("players:$server->uuid:live:control:minute");
    $all = Live::of($server, $game, $who, true, true);
    is_array($all) || exit("$who cannot be read: $all\n");
    $found = [];
    foreach (['worn', 'hotbar', 'pack', 'ender'] as $part) {
        foreach ($all['body'][$part] ?? [] as $one) {
            $found[$one['at']] = $one;
        }
    }

    return $found;
};
$in = fn (?array $box): array => array_column(array_map(fn (array $one): array => ['slot' => $one['slot'], 'is' => $one['count'].' '.$one['id'].(isset($one['called']) ? ' '.$one['called'] : '')], $box['inside'] ?? []), 'is', 'slot');
$new = $version >= 3837;
$sword = $new ? 'minecraft:diamond_sword[custom_name=\'"Old Friend"\',enchantments={"minecraft:sharpness":5}]' : 'minecraft:diamond_sword{display:{Name:\'"Old Friend"\'},Enchantments:[{id:"minecraft:sharpness",lvl:5s}]}';

$say("clear $who", "item replace entity $who container.0 with minecraft:shulker_box", "item replace entity $who container.1 with $sword", "item replace entity $who container.2 with minecraft:diamond 40", "item replace entity $who container.9 with minecraft:blue_shulker_box");
$had = $things();
$is('the box is empty', [], $in($had['container.0'] ?? null));
$move = fn (string $from, string $mark, string $to, ?string $goal = null): array => $do(['action' => 'move', 'slot' => $from, 'mark' => $mark, 'goal' => $to, 'goal_mark' => $goal]);
$is('a sword goes in', true, $move('container.1', $had['container.1']['mark'], 'container.0/26', $had['container.0']['mark'])['ok'] ?? null);
$now = $things();
$is('it lies there with its name, and nowhere else', [[26 => '1 minecraft:diamond_sword Old Friend'], false], [$in($now['container.0']), isset($now['container.1'])]);
$is('diamonds go in', true, $move('container.2', $now['container.2']['mark'], 'container.0/0', $now['container.0']['mark'])['ok'] ?? null);
$now = $things();
$is('an old sign is refused', false, ($move('container.0/0', $had['container.0']['mark'], 'container.5')['ok'] ?? false) === true);
$is('from box to box', true, $move('container.0/26', $now['container.0']['mark'], 'container.9/3', $now['container.9']['mark'])['ok'] ?? null);
$now = $things();
$is('one left, one there', [[0 => '40 minecraft:diamond'], [3 => '1 minecraft:diamond_sword Old Friend']], [$in($now['container.0']), $in($now['container.9'])]);
$is('fewer of it', true, $do(['action' => 'amount', 'slot' => 'container.0/0', 'mark' => $now['container.0']['mark'], 'count' => 7])['ok'] ?? null);
$now = $things();
$is('something new in it', true, $do(['action' => 'put', 'slot' => 'container.0/13', 'mark' => $now['container.0']['mark'], 'item' => 'minecraft:bread', 'count' => 5])['ok'] ?? null);
$now = $things();
$is('both are there', [0 => '7 minecraft:diamond', 13 => '5 minecraft:bread'], $in($now['container.0']));
$is('one is taken away', true, $do(['action' => 'take', 'slot' => 'container.0/13', 'mark' => $now['container.0']['mark']])['ok'] ?? null);
$now = $things();
$is('out of the box', true, $move('container.9/3', $now['container.9']['mark'], 'container.1')['ok'] ?? null);
$now = $things();
$is('the sword is what it was', [$had['container.1']['mark'], []], [$now['container.1']['mark'] ?? null, $in($now['container.9'])]);
$is('a box does not go into a box', 'in_box', $move('container.9', $now['container.9']['mark'], 'container.0/5', $now['container.0']['mark'])['stop'] ?? null);
$say("clear $who", "item replace entity $who container.0 with minecraft:bundle", "item replace entity $who container.2 with minecraft:diamond 40", "item replace entity $who container.3 with minecraft:dirt 30");
$now = $things();
if (isset($now['container.0'])) {
    $is('a bundle takes forty', true, $move('container.2', $now['container.2']['mark'], 'container.0/0', $now['container.0']['mark'])['ok'] ?? null);
    $now = $things();
    $is('and no thirty more', [false, 'bundle_full'], (function () use ($move, $now): array {
        $said = $move('container.3', $now['container.3']['mark'], 'container.0/1', $now['container.0']['mark']);

        return [$said['ok'] ?? null, $said['why'] ?? null];
    })());
    $now = $things();
    $is('nothing is lost by it', ['40 minecraft:diamond', 30], [$in($now['container.0'])[0] ?? null, $now['container.3']['count'] ?? null]);
    $is('out of the bundle', true, $move('container.0/0', $now['container.0']['mark'], 'enderchest.4')['ok'] ?? null);
    $is('it lies in the ender chest', 40, $things()['enderchest.4']['count'] ?? null);
}
$said = $say('execute if entity @e[tag=blx_box]', 'data get storage blx:box x') ?? [];
$is('nothing of ours stays in the game', [], array_values(preg_grep('/Test passed|following contents: \{.+/', $said)));
$say("clear $who", "item replace entity $who enderchest.4 with minecraft:air");
echo $wrong ? "$wrong of ".($right + $wrong)." wrong\n" : "$right right\n";
exit($wrong ? 1 : 0);
