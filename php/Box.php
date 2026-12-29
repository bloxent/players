<?php

declare(strict_types=1);

namespace Players;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Changes what lies in a shulker box or a bundle somebody carries. The game has no command for a thing inside another one, and it lets nobody write into
 * the data of a person. So the box is copied into the game's own storage, changed there, and handed over by an armour stand nobody sees:
 *
 *   1. Ask what lies there. It has to be exactly what the page showed.
 *   2. Change the copy, let the stand hold it, and ask what the game made of it. It has to be exactly what we worked out here ourselves.
 *   3. Is the original still the same to the last detail? Then the changed box takes its place. Both are sent together, so the game does them in one
 *      moment, before anybody can move something. Ask again what lies there.
 *
 * Nothing is ever written that we put into words ourselves: names, enchantments and books never leave the game. Where two places change, the thing is
 * first put where it goes and then taken from where it was, and what broke off between is taken back: at worst it is there twice, never gone.
 */
final class Box
{
    private const string STAND = '@e[type=minecraft:armor_stand,tag=blx_box,limit=1]';

    /** Is there something of ours in the game that has to be taken away? */
    private bool $busy = false;

    /** @param  Closure(list<string>): (list<string>|null)  $say  Talk::say */
    public function __construct(private readonly Closure $say, private readonly Commands $commands, private readonly int $version, private readonly string $name) {}

    /** "container.5/12" is the place 12 in the box at container.5. @return array{string, int|null} */
    public static function split(string $place): array
    {
        if (! str_contains($place, '/')) {
            return [$place, null];
        }

        return preg_match('/^([a-z.]+\d{0,2})\/(\d{1,2})$/D', $place, $part) === 1 ? [$part[1], (int) $part[2]] : throw new Refused('input', 422);
    }

    /** @template T @param  Closure(): T  $work @return T one box at a time on a server, because the storage and the stand are there once */
    public static function alone(string $server, Closure $work): mixed
    {
        try {
            return Cache::lock("players:$server:box", 60)->block(12, $work);
        } catch (LockTimeoutException) {
            throw new Refused('busy', 409);
        }
    }

    /**
     * @param  'take'|'amount'|'put'  $what
     * @param  string|null  $mark  of the whole box as the page showed it
     * @return array{ok: bool|null, said: null, why: string|null, thing?: array<string, mixed>|null}
     */
    public function do(string $what, Slot $slot, int $n, ?string $mark, ?string $item, int $count): array
    {
        return $this->tidy(fn (): array => $this->change($what, $slot, $n, $mark, $item, $count));
    }

    /** @return array<string, mixed> */
    private function change(string $what, Slot $slot, int $n, ?string $mark, ?string $item, int $count): array
    {
        $mark ?? throw new Refused('input', 422);
        $item = $what === 'put' ? $this->long(Commands::item($item)) : null;
        if ($what !== 'take' && ($count < 1 || $count > 99)) {
            throw new Refused('much', 422);
        }
        [$box] = $this->look([$slot]);
        [$in, $all] = $this->open($box, $mark);
        if ($in === null) {
            return $this->no('moved');
        }
        $there = $all[$n] ?? null;
        if ($what === 'put' ? ! $in->bundle && $there !== null || ! $this->has($in, $n) : $there === null) {
            return $this->no($what === 'put' ? 'taken' : 'moved');
        }
        $lines = [];
        $id = $item ?? $this->id($there);
        if ($what === 'take') {
            $after = $this->without($in, $all, $n);
            $lines = $in->out('x.first', $n);
        } else {
            $what === 'put' && ! Inside::takes($id) && throw new Refused('in_box', 422);
            $new = $what === 'put' ? $in->counted(['id' => $id], $count) : $in->counted($there, $count);
            $after = $what === 'put' ? $this->and($in, $all, $n, $new) : [$n => $new] + $all;
            $more = $what === 'put' || $count > Inside::count($there);
            if ($more) {
                $most = $this->most($in->bundle ? $after : [$new]);
                if ($count > $most($new)) {
                    throw new Refused('much', 422);
                }
                if ($in->bundle && Inside::weight($after, $most) > 64.001) {
                    return $this->no('bundle_full');
                }
            }
            $lines = $what === 'amount' ? [$in->number('x.first', $n, $count)]
                : ['item replace entity '.self::STAND." armor.head with $id $count", "data modify storage blx:box x.thing set from entity ".self::STAND." {$this->held('head')}", ...$in->in('x.first', $n, 'x.thing')];
        }
        $made = $this->make($slot, $in, $box, $after, $lines, null, null, $what === 'put' ? $n : null);

        return $this->swap($slot, $made, null, null) + ['thing' => $there];
    }

    /**
     * Out of a box, into one, from one into another, or to another place in the same one. Only to an empty place, except inside the same box.
     *
     * @param  string  $mark  of what lies at the first place, for a box the whole box
     * @param  string|null  $goal  the same of the other place
     * @return array{ok: bool|null, said: null, why: string|null, thing?: array<string, mixed>|null}
     */
    public function move(Slot $from, ?int $a, Slot $to, ?int $b, string $mark, ?string $goal): array
    {
        if ($from->name === $to->name && ($a === null || $b === null || $a === $b)) {
            throw new Refused('input', 422);
        }

        return $this->tidy(fn (): array => $from->name === $to->name ? $this->within($from, $a, $b, $mark) : $this->between($from, $a, $to, $b, $mark, $goal));
    }

    /** @return array<string, mixed> */
    private function between(Slot $from, ?int $a, Slot $to, ?int $b, string $mark, ?string $goal): array
    {
        [$first, $second] = $this->look([$to, $from]);
        [$source, $all] = $a === null ? [null, []] : $this->open($second, $mark);
        [$target, $rest] = $b === null ? [null, []] : $this->open($first, (string) $goal);
        if ($a !== null && $source === null || $b !== null && $target === null) {
            return $this->no('moved');
        }
        if ($a === null && ($second === null || Items::mark($second) !== $mark)) {
            return $this->no('moved');
        }
        $thing = $a === null ? array_diff_key($second, ['Slot' => 1]) : $all[$a] ?? null;
        if ($thing === null) {
            return $this->no('moved');
        }
        if ($target === null ? $first !== null : ! $target->bundle && isset($rest[$b]) || ! $this->has($target, $b)) {
            return $this->no('taken');
        }
        $target !== null && ! Inside::takes($this->id($thing)) && throw new Refused('in_box', 422);
        if ($target?->bundle && Inside::weight([$thing, ...$rest], $this->most([$thing, ...$rest])) > 64.001) {
            return $this->no('bundle_full');
        }
        $lines = $a === null ? ['data modify storage blx:box x.thing set from storage blx:box x.second', 'data remove storage blx:box x.thing.Slot'] : $source->out('x.second', $a, 'x.thing');
        $lines = [...$lines, ...($target === null ? ['data modify storage blx:box x.first set from storage blx:box x.thing'] : $target->in('x.first', $b, 'x.thing'))];
        $made = $this->make($to, $target, $first, $target === null ? $thing : $this->and($target, $rest, $b, $thing), $lines, $source, $source === null ? null : $source->with($second, $this->without($source, $all, $a)));

        return $this->swap($to, $made, $from, $source !== null) + ['thing' => $thing];
    }

    /** @return array{ok: bool|null, said: null, why: string|null, thing?: array<string, mixed>|null} */
    private function within(Slot $slot, int $a, int $b, string $mark): array
    {
        [$box] = $this->look([$slot]);
        [$in, $all] = $this->open($box, $mark);
        if ($in === null || ! isset($all[$a])) {
            return $this->no('moved');
        }
        // A bundle has no places of its own to choose from.
        if ($in->bundle || ! $this->has($in, $b)) {
            throw new Refused('input', 422);
        }
        $after = $all;
        unset($after[$a], $after[$b]);
        $after[$b] = $all[$a];
        isset($all[$b]) && $after[$a] = $all[$b];
        $made = $this->make($slot, $in, $box, $after, $in->swap('x.first', $a, $b, isset($all[$b])));

        return $this->swap($slot, $made, null, null) + ['thing' => $all[$a]];
    }

    /** @param  array<string, mixed>|null  $box @return array{Inside|null, array<int, array<string, mixed>>} nothing when it is not the one the page showed */
    private function open(?array $box, string $mark): array
    {
        if ($box === null || Items::mark($box) !== $mark) {
            return [null, []];
        }
        // Several in one stack have one content; changing it for one of them is more than was asked for.
        $in = Inside::count($box) === 1 ? Inside::of($box, $this->version) : null;

        return [$in ?? throw new Refused('box_many', 422), $in->all($box)];
    }

    private function has(Inside $in, int $n): bool
    {
        // A bundle has no places: what is put in lies first.
        return $in->bundle || $n < Inside::PLACES;
    }

    /** @param  array<int, array<string, mixed>>  $all @return array<int, array<string, mixed>> */
    private function without(Inside $in, array $all, int $n): array
    {
        unset($all[$n]);

        return $in->bundle ? array_values($all) : $all;
    }

    /** @param  array<int, array<string, mixed>>  $all @param  array<string, mixed>  $thing @return array<int, array<string, mixed>> */
    private function and(Inside $in, array $all, int $n, array $thing): array
    {
        return $in->bundle ? [$thing, ...array_values($all)] : [$n => $thing] + $all;
    }

    /**
     * What lies at some places now, as "x.first" and "x.second" in the storage of the game and here.
     *
     * @param  list<Slot>  $slots
     * @return list<array<string, mixed>|null>
     */
    private function look(array $slots): array
    {
        if ($this->version < 2724) {
            throw new Refused('box_old', 422);
        }
        $lines = [...$this->away(), 'data modify storage blx:box x set value {did:{one:0b,two:0b}}'];
        foreach ($slots as $at => $slot) {
            $name = $at === 0 ? 'first' : 'second';
            array_push($lines, "data modify storage blx:box x.$name set from entity $this->name {$slot->path()}", "execute if data storage blx:box x.$name run data modify storage blx:box x.was_$name set from storage blx:box x.$name", "data get storage blx:box x.$name");
        }
        $this->busy = true;
        $said = $this->ask($lines);
        if (Answers::left($said)) {
            throw new Refused('left');
        }

        return array_map(fn (int $at): ?array => $this->told($said, $at === 0 ? 'first' : 'second', $at), array_keys($slots));
    }

    /**
     * How many of each thing make a stack: the stand tries on 64 and 16 of them. What the thing says itself counts first.
     *
     * @param  array<int, array<string, mixed>>  $all
     * @return Closure(array<string, mixed>): int
     */
    private function most(array $all): Closure
    {
        $ids = [];
        $walk = function (array $some) use (&$walk, &$ids): void {
            foreach ($some as $stack) {
                $ids[$this->id($stack)] = true;
                ($in = Inside::of($stack, $this->version)) === null || $walk($in->all($stack));
            }
        };
        $walk($all);
        $ids = array_keys($ids);
        if (count($ids) > 64) {
            throw new Refused('special', 422);
        }
        $lines = [$this->summon(), 'data modify storage blx:box x.most set value {}'];
        foreach ($ids as $at => $id) {
            foreach ([64, 16] as $many) {
                $lines[] = "execute store success storage blx:box x.most.n{$at}_$many byte 1 run ".$this->commands->own('item replace entity '.self::STAND." armor.head with $id $many");
            }
        }
        $said = $this->ask([...$lines, 'item replace entity '.self::STAND.' armor.head with minecraft:air', 'data get storage blx:box x.most']);
        // Whoever left has no stand above them, and without it nothing seems to make a stack.
        if (Answers::left($said)) {
            throw new Refused('left');
        }
        $found = $this->told($said, 'most');
        if (! is_array($found) || count($found) !== 2 * count($ids)) {
            throw self::unclear($said);
        }

        return function (array $stack) use ($ids, $found): int {
            $own = $stack['components']['minecraft:max_stack_size'] ?? null;
            $at = array_search($stack['id'], $ids, true);

            return is_int($own) ? $own : (($found["n{$at}_64"] ?? 0) === 1 ? 64 : (($found["n{$at}_16"] ?? 0) === 1 ? 16 : 1));
        };
    }

    /**
     * Changes the copies, gives them to the stand and looks at what it holds. Anything else than what we worked out ends here, with nothing touched.
     *
     * @param  Inside|null  $in  null: the first place gets the thing itself
     * @param  array<string, mixed>|null  $box
     * @param  array<int|string, mixed>  $after  the things in the box, or the thing itself
     * @param  list<string>  $lines
     * @param  array<string, mixed>|null  $other  the box a thing was taken out of, as it has to be afterwards
     * @param  int|null  $put  the place of something new: the game may add to it, such as how worn it is
     * @return array{string, Inside|null}
     */
    private function make(Slot $slot, ?Inside $in, ?array $box, array $after, array $lines, ?Inside $source = null, ?array $other = null, ?int $put = null): array
    {
        $stand = self::STAND;
        $hold = fn (string $name, string $hand): array => ["data remove storage blx:box x.$name.Slot", "data modify entity $stand {$this->held($hand)} set from storage blx:box x.$name", "data modify storage blx:box x.made_$name set from entity $stand {$this->held($hand)}", "data get storage blx:box x.made_$name"];
        $said = $this->ask([$this->summon(), ...$lines, ...$hold('first', 'mainhand'), ...($other === null ? [] : $hold('second', 'offhand')),
            // The box as it was, to put it back should the second half fail.
            ...($box === null ? [] : ["data modify entity $stand {$this->held('head')} set from storage blx:box x.was_first"])]);
        $made = $this->told($said, 'made_first');
        $right = false;
        if ($made !== null) {
            if ($in !== null && $put !== null) {
                $new = $in->all($made)[$in->bundle ? 0 : $put] ?? [];
                if (($new['id'] ?? null) === $after[$in->bundle ? 0 : $put]['id'] && Inside::count($new) === Inside::count($after[$in->bundle ? 0 : $put])) {
                    $after[$in->bundle ? 0 : $put] = $new;
                }
            }
            $right = $in === null ? Items::mark($made) === Items::mark($after) : $in->mark($made) === $in->mark($in->with((array) $box, $after));
        }
        if ($right && $other !== null) {
            $second = $this->told($said, 'made_second');
            $right = $second !== null && $source !== null && $source->mark($second) === $source->mark($other);
        }
        if (! $right) {
            throw self::unclear($said);
        }

        return [$in === null ? Items::mark($made) : $in->mark($made), $in];
    }

    /**
     * Puts what the stand holds into the inventory, only while everything there is as it was seen, to the last detail.
     *
     * @param  array{string, Inside|null}  $made
     * @param  bool|null  $keeps  the second place gets a changed box; false: it is emptied; null: there is no second place
     * @return array{ok: bool|null, said: null, why: string|null, right?: bool}
     */
    private function swap(Slot $first, array $made, ?Slot $second, ?bool $keeps): array
    {
        [$stand, $me] = [self::STAND, $this->name];
        $run = fn (string $line): string => $this->commands->own($line);
        // "set" of the same value counts as not done, so this says whether anything changed.
        $same = fn (string $name, Slot $slot): string => "execute store success storage blx:box x.new_$name byte 1 run ".$run("data modify storage blx:box x.was_$name set from entity $me {$slot->path()}");
        $is = fn (string $name, Slot $slot): string => "if data entity $me {$slot->path()} if data storage blx:box x{new_$name:0b}";
        // Without a box there before, the first place has to be empty.
        $free = $made[1] === null;
        $lines = [
            ...($free ? [] : [$same('first', $first)]), ...($second === null ? [] : [$same('second', $second)]),
            'execute '.($free ? "unless data entity $me {$first->path()}" : $is('first', $first)).($second === null ? '' : ' '.$is('second', $second))." if entity $me store success storage blx:box x.did.one byte 1 run ".$run("item replace entity $me {$first->command()} from entity $stand weapon.mainhand"),
        ];
        if ($second !== null) {
            array_push($lines,
                "data modify storage blx:box x.was_first set from entity $me {$first->path()}",
                $same('second', $second),
                "execute if data storage blx:box x.did{one:1b} {$is('second', $second)} store success storage blx:box x.did.two byte 1 run ".$run("item replace entity $me {$second->command()} ".($keeps ? "from entity $stand weapon.offhand" : 'with minecraft:air')),
                // The second half was not possible: the first place goes back to what it was, if nobody touched it since.
                $same('first', $first),
                "execute if data storage blx:box x.did{one:1b,two:0b} {$is('first', $first)} store success storage blx:box x.did.back byte 1 run ".$run("item replace entity $me {$first->command()} ".($free ? 'with minecraft:air' : "from entity $stand armor.head")),
            );
        }
        $said = ($this->say)($this->own([...$lines, 'data get storage blx:box x.did', "data modify storage blx:box x.now set from entity $me {$first->path()}", 'data get storage blx:box x.now', ...$this->away()]));
        $this->busy = false; // the last lines were for that
        if ($said === null) {
            return ['ok' => null, 'said' => null, 'why' => 'slow'];
        }
        $did = $this->told($said, 'did', 0) ?? [];
        $now = $this->told($said, 'now', 1);
        if (($did['one'] ?? 0) !== 1) {
            return $this->no(Answers::left($said) ? 'left' : 'moved');
        }
        if ($second !== null && ($did['two'] ?? 0) !== 1) {
            return ['ok' => ($did['back'] ?? 0) === 1 ? false : null, 'said' => null, 'why' => ($did['back'] ?? 0) === 1 ? 'moved' : 'twice'];
        }
        $right = $now !== null && ($made[1] === null ? Items::mark($now) : $made[1]->mark($now)) === $made[0];

        // It was put there. Something else there a moment later is the person's own doing.
        return ['ok' => true, 'said' => null, 'why' => null, 'right' => $right];
    }

    /** @param  list<string>  $said */
    private static function unclear(array $said): Refused
    {
        return match (true) {
            array_any($said, fn (string $line): bool => str_starts_with($line, 'Unknown item')) => new Refused('item', 422),
            Answers::left($said) => new Refused('left'),
            default => new Refused('unclear', 502),
        };
    }

    private function summon(): string
    {
        // High above, where nobody sees what it holds. It is a mark without a body: nothing falls, nothing can be taken from it.
        return "execute unless entity ".self::STAND." at $this->name run ".$this->commands->own('summon minecraft:armor_stand ~ ~400 ~ {Tags:["blx_box"],Marker:1b,Invisible:1b,Invulnerable:1b,NoGravity:1b,Silent:1b}');
    }

    /** @return list<string> also for what a run before left behind when the server stopped in the middle */
    private function away(): array
    {
        return ['execute as @e[type=minecraft:armor_stand,tag=blx_box] run '.$this->commands->own('kill @s'), 'data remove storage blx:box x'];
    }

    /** @param  Closure(): array<string, mixed>  $work @return array<string, mixed> whatever happens, the stand does not stay behind */
    private function tidy(Closure $work): array
    {
        $this->busy = false;
        try {
            return $work();
        } finally {
            $this->busy && rescue(fn () => ($this->say)($this->own($this->away())), report: false);
        }
    }

    /** @param  list<string>  $lines @return list<string> */
    private function ask(array $lines): array
    {
        return ($this->say)($this->own($lines)) ?? throw new Refused('slow', 504);
    }

    /** @param  list<string>  $lines @return list<string> */
    private function own(array $lines): array
    {
        return array_map($this->commands->own(...), $lines);
    }

    /**
     * What the storage has under a name, from the answers to "data get storage", which come in the order they were asked in.
     *
     * @param  list<string>  $said
     * @return array<string, mixed>|null
     */
    private function told(array $said, string $name, ?int $at = null): ?array
    {
        if (in_array("Found no elements matching x.$name", $said, true)) {
            return null;
        }
        $all = array_values(array_filter($said, fn (string $line): bool => str_starts_with($line, 'Storage blx:box has the following contents: ') || preg_match('/^Found no elements matching x\.(?:first|second|made_\w+|now|did|most)$/D', $line) === 1));
        $line = $all[$at ?? ($name === 'made_second' ? 1 : 0)] ?? throw new Refused('unclear', 502);
        try {
            $value = Snbt::read(explode(' has the following contents: ', $line, 2)[1] ?? throw new RuntimeException('Not an answer.'));
        } catch (RuntimeException) {
            throw new Refused('unclear', 502);
        }

        return is_array($value) ? $value : throw new Refused('unclear', 502);
    }

    /** Where the stand keeps what it holds. Since 1.21.5 that has names. */
    private function held(string $part): string
    {
        return $this->version >= 4325 ? "equipment.$part" : ['mainhand' => 'HandItems[0]', 'offhand' => 'HandItems[1]', 'head' => 'ArmorItems[3]'][$part];
    }

    private function id(array $stack): string
    {
        $id = $stack['id'] ?? null;

        return is_string($id) && preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $id) === 1 ? $id : throw new Refused('special', 422);
    }

    private function long(string $id): string
    {
        return str_contains($id, ':') ? $id : "minecraft:$id";
    }

    /** @return array{ok: false, said: null, why: string} */
    private function no(string $why): array
    {
        return ['ok' => false, 'said' => null, 'why' => $why];
    }
}
