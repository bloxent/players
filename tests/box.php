<?php

// What lies in shulker boxes and bundles, changed in a small stand-in for the game that knows the commands Box sends: storage, one person, one armour
// stand. It does what the wiki says of them; that the real game does the same shows tests/desk.php. Alone: tests/alone.sh box
use Players\{Box, Commands, Inside, Items, Refused, Slot, Snbt};

require_once '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

final class Game
{
    public array $store = [];

    public ?array $stand = null;

    /** @var array<string, Closure(Game): void> what happens before a line that holds these words */
    public array $between = [];

    public array $said = [];

    public array $lines = [];

    public function __construct(public array $person, public int $version) {}

    /** @param list<string> $lines @return list<string>|null */
    public function say(array $lines): ?array
    {
        $this->said = [];
        foreach ($lines as $line) {
            foreach ($this->between as $words => $do) {
                if (str_contains($line, $words)) {
                    unset($this->between[$words]);
                    $do($this);
                }
            }
            $this->lines[] = $line;
            $this->run($line);
        }

        return $this->said;
    }

    private function run(string $line): bool
    {
        if (str_starts_with($line, 'execute ')) {
            return $this->execute(substr($line, 8));
        }
        if (str_starts_with($line, 'summon minecraft:armor_stand ')) {
            $this->stand = $this->version >= 4325 ? ['equipment' => []] : ['HandItems' => [[], []], 'ArmorItems' => [[], [], [], []]];

            return true;
        }
        if ($line === 'kill @s') {
            $this->stand = null;

            return true;
        }
        if (preg_match('/^data get (storage|entity) (\S+) (\S+)$/', $line, $w)) {
            $found = $this->at($this->tree($w[1], $w[2]), $w[3]);
            $this->said[] = $found === null ? "Found no elements matching $w[3]" : ($w[1] === 'storage' ? "Storage $w[2] has the following contents: " : "$w[2] has the following entity data: ").self::write($found);

            return $found !== null;
        }
        if (preg_match('/^data remove storage \S+ (\S+)$/', $line, $w)) {
            return $this->change($this->store, $w[1], fn (): null => null) || $this->no("Found no elements matching $w[1]");
        }
        if (preg_match('/^data modify (storage|entity) (\S+) (\S+) (set|append|prepend) (value|from) (.+)$/', $line, $w)) {
            $value = $w[5] === 'value' ? Snbt::read($w[6]) : null;
            if ($w[5] === 'from') {
                [$kind, $who, $path] = explode(' ', $w[6]);
                $value = $this->at($this->tree($kind, $who), $path);
                if ($value === null) {
                    return $this->no("Found no elements matching $path");
                }
            }
            $tree = $this->tree($w[1], $w[2]);
            if ($tree === null) {
                return $this->no('No entity was found');
            }
            $old = $this->at($tree, $w[3]);
            if ($w[4] !== 'set') {
                $value = $w[4] === 'append' ? [...($old ?? []), $value] : [$value, ...($old ?? [])];
            } elseif (serialize(self::sorted($old)) === serialize(self::sorted($value))) {
                return $this->no('Nothing changed. The specified properties already have these values');
            }
            if ($w[1] === 'storage') {
                return $this->change($this->store, $w[3], fn (): mixed => $value);
            }

            return $this->change($this->stand, $w[3], fn (): mixed => $this->through($value));
        }
        if (preg_match('/^item replace entity (\S+) (\S+) (?:with (\S+)(?: (\d+))?|from entity (\S+) (\S+))$/', $line, $w)) {
            $new = null;
            if (($w[5] ?? '') !== '') {
                $new = $this->at($this->tree('entity', $w[5]), $this->hand($w[6]));
                $new = $new === [] ? null : $new;
            } elseif ($w[3] !== 'minecraft:air') {
                $most = ['minecraft:ender_pearl' => 16, 'minecraft:diamond_sword' => 1][$w[3]] ?? 64;
                if ($w[3] === 'minecraft:nothing') {
                    return $this->no("Unknown item 'minecraft:nothing'");
                }
                if ((int) $w[4] > $most) {
                    return $this->no("$w[3] can only stack up to $most");
                }
                $new = ['id' => $w[3], $this->version >= 3837 ? 'count' : 'Count' => (int) $w[4]] + ($this->version < 3837 && $most === 1 ? ['tag' => ['Damage' => 0]] : []);
            }
            if ($w[1] === 'Ada_1') {
                $this->lay($w[2], $new);
            } else {
                $this->change($this->stand, $this->hand($w[2]), fn (): array => $new ?? []);
            }
            $this->said[] = 'Replaced a slot on someone with [Something]';

            return true;
        }
        throw new RuntimeException("The stand-in does not know: $line");
    }

    private function execute(string $rest): bool
    {
        $store = null;
        while (! str_starts_with($rest, 'run ')) {
            if (preg_match('/^(if|unless) data (storage|entity) (\S+) (\S+) /', $rest, $w)) {
                $yes = $this->at($this->tree($w[2], $w[3]), $w[4]) !== null;
            } elseif (preg_match('/^(if|unless) entity (\S+) /', $rest, $w)) {
                $yes = $this->tree('entity', $w[2]) !== null;
            } elseif (preg_match('/^(as|at) (\S+) /', $rest, $w)) {
                $yes = $this->tree('entity', $w[2]) !== null;
            } elseif (preg_match('/^store success storage \S+ (\S+) byte 1 /', $rest, $w)) {
                $store = $w[1];
                $yes = true;
            } else {
                throw new RuntimeException("The stand-in does not know: $rest");
            }
            if (($w[1] === 'unless') === $yes) {
                return false;
            }
            $rest = substr($rest, strlen($w[0]));
        }
        $done = $this->run(substr($rest, 4));
        $store === null || $this->change($this->store, $store, fn (): int => (int) $done);

        return $done;
    }

    private function no(string $why): bool
    {
        $this->said[] = $why;

        return false;
    }

    private function tree(string $kind, string $who): ?array
    {
        return $kind === 'storage' ? $this->store : ($who === 'Ada_1' ? $this->person : $this->stand);
    }

    private function hand(string $slot): string
    {
        return $this->version >= 4325 ? ['weapon.mainhand' => 'equipment.mainhand', 'weapon.offhand' => 'equipment.offhand', 'armor.head' => 'equipment.head'][$slot] : ['weapon.mainhand' => 'HandItems[0]', 'weapon.offhand' => 'HandItems[1]', 'armor.head' => 'ArmorItems[3]'][$slot];
    }

    /** What the game keeps of a thing it is given: places in order, nothing about an empty box. */
    private function through(array $item): array
    {
        if (isset($item['components']['minecraft:container'])) {
            usort($item['components']['minecraft:container'], fn (array $a, array $b): int => $a['slot'] <=> $b['slot']);
        }
        foreach (['minecraft:container', 'minecraft:bundle_contents'] as $one) {
            if (($item['components'][$one] ?? null) === []) {
                unset($item['components'][$one]);
            }
        }
        if (($item['components'] ?? null) === []) {
            unset($item['components']);
        }

        return $item;
    }

    public function lay(string $slot, ?array $item): void
    {
        [$kind, $n] = explode('.', $slot);
        $list = $kind === 'container' ? 'Inventory' : 'EnderItems';
        $this->person[$list] = array_values(array_filter($this->person[$list] ?? [], fn (array $one): bool => $one['Slot'] !== (int) $n));
        $item === null || $this->person[$list][] = ['Slot' => (int) $n] + $item;
    }

    /** @return list<mixed> */
    private static function steps(string $path): array
    {
        preg_match_all('/\G(?:\.?("[^"]+"|[\w:]+)|\[(\d+)]|\[(\{[^}]*\})]|(\{[^}]*\}))/', $path, $all, PREG_SET_ORDER);
        if (implode('', array_column($all, 0)) !== $path) {
            throw new RuntimeException("The stand-in does not know the path $path");
        }

        return array_map(fn (array $one): mixed => match (true) {
            ($one[4] ?? '') !== '' => ['is' => Snbt::read($one[4])], ($one[3] ?? '') !== '' => ['has' => Snbt::read($one[3])], ($one[2] ?? '') !== '' => (int) $one[2], default => trim($one[1], '"'),
        }, $all);
    }

    private static function fits(mixed $value, array $like): bool
    {
        return is_array($value) && array_all($like, fn (mixed $one, string $name): bool => ($value[$name] ?? null) === $one);
    }

    private function at(?array $tree, string $path): mixed
    {
        $here = $tree;
        foreach (self::steps($path) as $step) {
            if (is_array($step)) {
                $here = isset($step['is']) ? (self::fits($here, $step['is']) ? $here : null) : array_find((array) $here, fn (mixed $one): bool => self::fits($one, $step['has']));
            } else {
                $here = is_array($here) ? $here[$step] ?? null : null;
            }
            if ($here === null) {
                return null;
            }
        }

        return $here;
    }

    private function change(?array &$tree, string $path, Closure $new): bool
    {
        $here = &$tree;
        $steps = self::steps($path);
        $last = array_pop($steps);
        foreach ($steps as $step) {
            if (is_array($step)) {
                $step = array_find_key($here, fn (mixed $one): bool => self::fits($one, $step['has']));
                if ($step === null) {
                    return false;
                }
            }
            $here[$step] ??= [];
            $here = &$here[$step];
        }
        if (is_array($last)) {
            $last = array_find_key((array) $here, fn (mixed $one): bool => self::fits($one, $last['has']));
        }
        $value = $new();
        if ($value === null) {
            if ($last === null || ! isset($here[$last])) {
                return false;
            }
            $row = array_is_list($here);
            unset($here[$last]);
            $row && $here = array_values($here);

            return true;
        }
        $here[$last] = $value;

        return true;
    }

    private static function sorted(mixed $value): mixed
    {
        if (is_array($value)) {
            array_is_list($value) || ksort($value);
            $value = array_map(self::sorted(...), $value);
        }

        return $value;
    }

    private static function write(mixed $value): string
    {
        return match (true) {
            is_string($value) => '"'.addcslashes($value, "\"\\\n").'"', ! is_array($value) => (string) $value, array_is_list($value) && $value !== [] => '['.implode(', ', array_map(self::write(...), $value)).']',
            default => $value === [] ? '{}' : '{'.implode(', ', array_map(fn (string $name, mixed $one): string => (preg_match('/^\w+$/', $name) ? $name : "\"$name\"").': '.self::write($one), array_keys($value), $value)).'}',
        };
    }
}

$count = $bad = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$count, &$bad): void {
    $count++;
    if ($want !== $got) {
        $bad++;
        echo "WRONG $name\n  want ".substr((string) json_encode($want, 320), 0, 1200)."\n  got  ".substr((string) json_encode($got, 320), 0, 1200)."\n";
    }
};
/** Every thing somebody has, boxes opened, as "number id". */
$things = function (Game $game) use (&$things): array {
    $all = [];
    $walk = function (array $stack) use (&$walk, &$all, $game): void {
        $in = Inside::of($stack, $game->version);
        $all[] = Inside::count($stack)." $stack[id]".(isset($stack['components']['minecraft:custom_name']) ? ' named' : '');
        $in === null || array_map($walk, $in->all($stack));
    };
    array_map($walk, [...$game->person['Inventory'], ...$game->person['EnderItems'] ?? []]);
    sort($all);

    return $all;
};

foreach ([2724 => '1.17', 3465 => '1.20.1', 3837 => '1.20.5', 4189 => '1.21.4', 4325 => '1.21.5', 4671 => '1.21.11'] as $version => $called) {
    $new = $version >= 3837;
    $stack = fn (string $id, int $count = 1, array $more = []): array => ['id' => "minecraft:$id", $new ? 'count' : 'Count' => $count] + $more;
    $named = $new ? ['components' => ['minecraft:custom_name' => 'My "own" \\ {sword}', 'minecraft:damage' => 3]] : ['tag' => ['Damage' => 3, 'display' => ['Name' => '{"text":"My \\"own\\" sword"}']]];
    $box = fn (array $all): array => $stack('blue_shulker_box', 1, $new ? ['components' => ['minecraft:container' => array_map(fn (int $n, array $one): array => ['slot' => $n, 'item' => $one], array_keys($all), $all)]] : ['tag' => ['BlockEntityTag' => ['Items' => array_map(fn (int $n, array $one): array => ['Slot' => $n] + $one, array_keys($all), $all)]]]);
    $bundle = fn (array $all): array => $stack('bundle', 1, $new ? ['components' => ['minecraft:bundle_contents' => $all]] : ['tag' => ['Items' => $all]]);
    $start = function (array $lies) use ($version): Game {
        $game = new Game(['Inventory' => []], $version);
        foreach ($lies as $slot => $item) {
            $game->lay($slot, $item);
        }

        return $game;
    };
    $in = fn (Game $game, string $slot): ?array => Slot::of($slot, $version)->in($game->person);
    $mark = fn (Game $game, string $slot): string => Items::mark($in($game, $slot) ?? []);
    $lies = function (Game $game, string $slot) use ($in, $version): array {
        $item = $in($game, $slot) ?? [];

        $all = array_map(fn (array $one): string => Inside::count($one).' '.substr($one['id'], 10), Inside::of($item, $version)?->all($item) ?? []);
        ksort($all);

        return $all;
    };
    $try = function (Closure $do): array {
        try {
            $said = $do();

            return [$said['ok'], $said['why']];
        } catch (Refused $no) {
            return ['refused', $no->getMessage()];
        }
    };
    $hand = fn (Game $game): Box => new Box($game->say(...), new Commands(false, true, $version), $version, 'Ada_1');
    $do = fn (Game $game, string $what, string $slot, int $n, ?string $item = null, int $many = 1, ?string $sign = null): array => $try(fn (): array => $hand($game)->do($what, Slot::of($slot, $version), $n, $sign ?? $mark($game, $slot), $item, $many));
    $move = fn (Game $game, string $from, string $to, ?string $sign = null, ?string $goal = null): array => $try(function () use ($game, $from, $to, $hand, $mark, $in, $version, $sign, $goal): array {
        [[$a, $m], [$b, $n]] = [Box::split($from), Box::split($to)];

        return $hand($game)->move(Slot::of($a, $version), $m, Slot::of($b, $version), $n, $sign ?? $mark($game, $a), $goal ?? ($in($game, $b) === null ? null : $mark($game, $b)));
    });
    $filled = fn (): Game => $start(['container.3' => $box([0 => $stack('dirt', 10), 5 => $stack('diamond_sword', 1, $named), 26 => $stack('ender_pearl', 7)]), 'container.9' => $bundle([$stack('stone', 20), $stack('ender_pearl', 2)]), 'container.10' => $stack('diamond_sword', 1, $named), 'container.11' => $stack('white_shulker_box'), 'enderchest.2' => $box([1 => $stack('gold_ingot', 3)])]);
    $clean = fn (Game $game): bool => $game->stand === null && ($game->store['x'] ?? null) === null;

    $game = $filled();
    $is("$called take", [true, null], $do($game, 'take', 'container.3', 5));
    $is("$called taken, the rest is as it was", [0 => '10 dirt', 26 => '7 ender_pearl'], $lies($game, 'container.3'));
    $is("$called nothing stays behind", true, $clean($game));
    $is("$called take from a bundle", [true, null], $do($game, 'take', 'container.9', 0));
    $is("$called the bundle", ['2 ender_pearl'], $lies($game, 'container.9'));
    $do($game, 'take', 'container.9', 0);
    $is("$called an empty bundle", [], $lies($game, 'container.9'));
    $is("$called into an empty bundle", [true, null], $do($game, 'put', 'container.9', 0, 'stone', 3));
    $is("$called number", [true, null], $do($game, 'amount', 'container.3', 0, null, 64));
    $is("$called number is there", '64 dirt', $lies($game, 'container.3')[0]);
    $is("$called more than a stack", ['refused', 'much'], $do($game, 'amount', 'container.3', 26, null, 17));
    $is("$called fewer", [true, null], $do($game, 'amount', 'container.3', 26, null, 1));
    $is("$called put", [true, null], $do($game, 'put', 'container.3', 7, 'diamond_sword', 1));
    $is("$called put a name of the game", '1 diamond_sword', $lies($game, 'container.3')[7]);
    $is("$called put on something", [false, 'taken'], $do($game, 'put', 'container.3', 7, 'dirt', 1));
    $is("$called no such thing", ['refused', 'item'], $do($game, 'put', 'container.3', 8, 'nothing', 1));
    $is("$called a box in a box", ['refused', 'in_box'], $do($game, 'put', 'container.3', 8, 'shulker_box', 1));
    $is("$called no place", [false, 'taken'], $do($game, 'put', 'container.3', 27, 'dirt', 1));
    $is("$called into an empty box", [true, null], $do($game, 'put', 'container.11', 13, 'dirt', 5));
    $is("$called the empty box", [13 => '5 dirt'], $lies($game, 'container.11'));
    $is("$called the ender chest", [true, null], $do($game, 'take', 'enderchest.2', 1));
    $is("$called clean after all", true, $clean($game));

    // The weight of a bundle: 20 stones and 2 pearls are 28 of 64
    $game = $filled();
    $is("$called a bundle has room", [true, null], $do($game, 'put', 'container.9', 2, 'dirt', 36));
    $is("$called and then none", [false, 'bundle_full'], $do($game, 'put', 'container.9', 3, 'dirt', 1));
    $is("$called a sword fills it", [false, 'bundle_full'], $move($game, 'container.10', 'container.9/3'));
    $is("$called the last put in lies first", '36 dirt', $lies($game, 'container.9')[0]);

    // Moving: before and after there are the same things
    foreach ([['container.3/5', 'container.20'], ['container.10', 'container.3/9'], ['container.3/0', 'enderchest.2/4'], ['container.9/1', 'container.3/1'], ['container.3/0', 'container.9/2'], ['container.3/0', 'container.3/5'], ['container.3/0', 'container.3/8'], ['enderchest.2/1', 'enderchest.20']] as [$from, $to]) {
        $game = $filled();
        $before = $things($game);
        $is("$called $from to $to", [true, null], $move($game, $from, $to));
        $is("$called $from to $to loses nothing", $before, $things($game));
        $is("$called $from to $to leaves nothing", true, $clean($game));
    }
    $game = $filled();
    $move($game, 'container.3/0', 'container.3/5');
    $is("$called two change places", [0 => '1 diamond_sword', 5 => '10 dirt', 26 => '7 ender_pearl'], $lies($game, 'container.3'));
    foreach ([['container.11', 'container.3/9', ['refused', 'in_box']], ['container.10', 'container.3/5', [false, 'taken']], ['container.3/5', 'container.10', [false, 'taken']], ['container.3/9', 'container.20', [false, 'moved']], ['container.9/0', 'container.9/1', ['refused', 'input']]] as [$from, $to, $want]) {
        $game = $filled();
        $before = $game->person;
        $is("$called $from to $to is refused", $want, $move($game, $from, $to));
        $is("$called $from to $to touches nothing", $before, $game->person);
        $is("$called $from to $to leaves nothing", true, $clean($game));
    }

    // Somebody else's sign, and things that move while we work
    $game = $filled();
    $is("$called another box than the page showed", [false, 'moved'], $do($game, 'take', 'container.3', 5, sign: str_repeat('0', 16)));
    $game = $filled();
    $game->between['run data modify storage blx:box x.was_first set from entity'] = function (Game $game) use ($box, $stack): void {
        $game->lay('container.3', $box([0 => $stack('dirt', 11)]));
    };
    $is("$called changed while we worked", [false, 'moved'], $do($game, 'take', 'container.3', 5));
    $is("$called theirs stays", [0 => '11 dirt'], $lies($game, 'container.3'));
    $game = $filled();
    $game->between['x.did.two byte 1'] = function (Game $game): void {
        $game->lay('container.3', null);
        $game->lay('container.21', ['id' => 'minecraft:blue_shulker_box', 'count' => 1]);
    };
    $before = $things($game);
    // The second half fails: the first is taken back. It looks at the place itself, so the thing is not there twice.
    $is("$called the box goes away in the middle", [false, 'moved'], $move($game, 'container.3/5', 'container.20'));
    $is("$called and the place is empty again", null, $in($game, 'container.20'));
    $game = $filled();
    $game->between['x.did.two byte 1'] = function (Game $game): void {
        $game->lay('container.10', null);
    };
    $is("$called the thing goes away in the middle", [false, 'moved'], $move($game, 'container.10', 'container.3/9'));
    $is("$called and the box is as before", $mark($filled(), 'container.3'), $mark($game, 'container.3'));
    // The game keeps something of it for itself: then nothing is written.
    $game = $filled();
    $game->between['x.made_first set from'] = function (Game $game) use ($version): void {
        $version >= 4325 ? $game->stand['equipment']['mainhand'] = ['id' => 'minecraft:blue_shulker_box', 'count' => 1] : $game->stand['HandItems'][0] = ['id' => 'minecraft:blue_shulker_box', $version >= 3837 ? 'count' : 'Count' => 1];
    };
    $before = $game->person;
    $is("$called something is lost in the copy", ['refused', 'unclear'], $do($game, 'take', 'container.3', 0));
    $is("$called then the original stays", $before, $game->person);
    $is("$called and the stand goes", true, $clean($game));
}
$is('too old', ['refused', 'box_old'], (function (): array {
    try {
        (new Box(fn (): array => [], new Commands(false, true, 2586), 2586, 'Ada_1'))->do('take', Slot::of('container.3', 2586), 0, 'x', null, 1);
    } catch (Refused $no) {
        return ['refused', $no->getMessage()];
    }

    return [];
})());
foreach (['container.3/1/2', '/3', 'container.3/', 'container.3/100', 'x{}/1'] as $odd) {
    $is("place $odd", 'input', (function () use ($odd): string {
        try {
            Box::split($odd);
        } catch (Refused $no) {
            return $no->getMessage();
        }

        return 'fine';
    })());
}
echo $bad ? "$bad of $count wrong\n" : "All $count right.\n";
exit($bad ? 1 : 0);
