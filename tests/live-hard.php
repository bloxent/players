<?php

// Nobody loses anything: php tests/live-hard.php <uuid of a running Java server> <name of somebody who is on it and has nothing with them>.
// While a named sword goes into a box, out of it, from box to box or a thing is changed there, something else happens before each single question and
// before each single order: the sword is moved, the box is moved, the goal is taken, something new comes into the box, the person dies, the person is
// thrown out. After each the sword is counted, wherever it lies. Whoever is on has to come back by themselves within half a minute.
use Illuminate\Support\Facades\RateLimiter;
use Players\{Box, Commands, Game, Live, Refused, Slot, Talk};
use Pterodactyl\Models\Server;

require_once '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[, $uuid, $who] = $argv + [1 => '', 2 => ''];
($server = Server::query()->where('uuid', $uuid)->first()) !== null && $who !== '' || exit("usage: live-hard.php <server uuid> <name>\n");
$game = Game::of($server);
$version = $game->start($server)['version'];
$version >= 3837 || exit("live-hard.php needs a server from 1.20.5 on\n");
$commands = new Commands(false, true, $version, $game->plugins);
$talk = new Talk($server, $version);
$say = fn (string ...$lines): array => $talk->say(array_values($lines)) ?? [];
$things = function () use ($server, $game, $who): ?array {
    Live::forget($server, $who);
    RateLimiter::clear("players:$server->uuid:live:control:minute");
    $all = Live::of($server, $game, $who, true, true);
    if (! is_array($all)) {
        return null;
    }
    $found = [];
    foreach (['worn', 'hotbar', 'pack', 'ender'] as $part) {
        foreach ($all['body'][$part] ?? [] as $one) {
            $found[$one['at']] = $one;
        }
    }

    return $found;
};
$back = function () use ($things, $who): void {
    for ($n = 0; $n < 40; $n++) {
        if ($things() !== null) {
            return;
        }
        sleep(1);
    }
    exit("WRONG $who does not come back\n");
};
// All swords in the world: with the person, in boxes, in the ender chest, on the ground.
$count = function () use ($say, $who): int {
    $said = implode("\n", $say("data get entity $who Inventory", "data get entity $who EnderItems", "data get entity $who equipment", 'execute as @e[type=item] run data get entity @s Item'));

    return substr_count($said, 'Old Friend');
};
$sword = 'minecraft:diamond_sword[custom_name=\'"Old Friend"\',enchantments={"minecraft:sharpness":5}]';
$held = 'minecraft:shulker_box[container=[{slot:26,item:{id:"minecraft:diamond_sword",components:{"minecraft:custom_name":"Old Friend","minecraft:enchantments":{"minecraft:sharpness":5}}}},{slot:0,item:{id:"minecraft:diamond",count:9}}]]';
$box = fn (string $has): string => "minecraft:shulker_box[container=[{slot:9,item:{id:\"minecraft:$has\"}}]]";
// name => [where things lie, what is moved away]
$work = [
    'into a box' => [['container.0' => $box('bread'), 'container.1' => $sword], 'container.1'],
    'out of a box' => [['container.0' => $held], 'container.0'],
    'from box to box' => [['container.0' => $held, 'container.1' => $box('bread')], 'container.0'],
    'to another place in it' => [['container.0' => $held], 'container.0'],
    'fewer of what lies beside it' => [['container.0' => $held], 'container.0'],
    'something new beside it' => [['container.0' => $held], 'container.0'],
];
$away = fn (string $from, string $to): array => ["item replace entity $who $to from entity $who $from", "item replace entity $who $from with minecraft:air"];
$meanwhile = [
    'nothing' => fn (string $slot): array => [],
    'it is moved' => fn (string $slot): array => $away($slot, 'container.20'),
    'the goal is moved or taken' => fn (string $slot): array => $slot === 'container.0' ? [...$away('container.1', 'container.21'), "item replace entity $who container.1 with minecraft:dirt 3"] : $away('container.0', 'container.21'),
    'both change places' => fn (string $slot): array => [...$away('container.0', 'container.22'), ...$away('container.1', 'container.0'), ...$away('container.22', 'container.1')],
    'the person dies' => fn (string $slot): array => ["kill $who"],
    'the person is thrown out' => fn (string $slot): array => ["kick $who"],
];
$wrong = $right = 0;
$ends = [];
foreach ($work as $title => [$lies, $from]) {
    foreach ($meanwhile as $event => $lines) {
        for ($when = 1; $when <= 6; $when++) {
            $back();
            $say("clear $who", 'kill @e[type=item]', ...array_map(fn (string $slot, string $what): string => "item replace entity $who $slot with $what", array_keys($lies), $lies));
            $here = $things() ?? [];
            // The marks are made as the page makes them, from what the game says.
            $marks = ['m0' => $here['container.0']['mark'] ?? null, 'm1' => $here['container.1']['mark'] ?? null];
            $asked = 0;
            $spoken = function (array $all, float $seconds = 5) use ($talk, $say, $lines, $from, $when, &$asked): ?array {
                if (++$asked === $when && ($more = $lines($from)) !== []) {
                    $say(...$more);
                }

                return $talk->say($all, $seconds);
            };
            $one = new Box($spoken, $commands, $version, $who);
            $at = [Slot::of('container.0', $version), Slot::of('container.1', $version)];
            try {
                $said = match ($title) {
                    'into a box' => $one->move($at[1], null, $at[0], 5, $marks['m1'], $marks['m0']),
                    'out of a box' => $one->move($at[0], 26, $at[1], null, $marks['m0'], null),
                    'from box to box' => $one->move($at[0], 26, $at[1], 3, $marks['m0'], $marks['m1']),
                    'to another place in it' => $one->move($at[0], 26, $at[0], 0, $marks['m0'], $marks['m0']),
                    'fewer of what lies beside it' => $one->do('amount', $at[0], 0, $marks['m0'], null, 3),
                    default => $one->do('put', $at[0], 4, $marks['m0'], 'minecraft:bread', 5),
                };
                $end = $said['ok'] === true ? 'done' : (string) ($said['why'] ?? 'nothing');
            } catch (Refused $problem) {
                $end = $problem->getMessage();
            }
            if ($event === 'the person is thrown out') {
                sleep(1);
                $back();
            }
            $swords = $count();
            $stays = implode(' ', array_filter($say('execute if entity @e[tag=blx_box]'), fn (string $line): bool => str_contains($line, 'Test passed')));
            $fine = $swords === 1 && $stays === '' && ($event !== 'nothing' || $end === 'done');
            $fine ? $right++ : $wrong++;
            $fine || print("WRONG $title, $event before question $when: $swords swords, said $end".($stays === '' ? '' : ', the stand is still there')."\n");
            $ends[$event][$end] = ($ends[$event][$end] ?? 0) + 1;
            if ($when > $asked || $event === 'nothing') {
                break;
            }
        }
    }
}
foreach ($ends as $event => $all) {
    echo str_pad($event, 28), json_encode($all), "\n";
}
$back();
$say("clear $who", 'kill @e[type=item]');
echo $wrong ? "$wrong of ".($right + $wrong)." wrong\n" : "$right right\n";
exit($wrong ? 1 : 0);
