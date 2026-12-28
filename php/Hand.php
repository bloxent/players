<?php

declare(strict_types=1);

namespace Players;

use RuntimeException;

/**
 * Takes one thing out of an inventory, changes how many there are, or puts one in. People move their things while somebody looks at the page, so the
 * place is read again first and compared with what was seen, the command itself only works while the same thing still lies there, and afterwards the
 * place is read once more: the answer says what is there, not what was sent.
 */
final class Hand
{
    public function __construct(private readonly Talk $talk, private readonly Commands $commands, private readonly int $version, private readonly string $name) {}

    /**
     * @param  'take'|'amount'|'put'  $what
     * @param  string|null  $mark  of the thing the page showed; nothing for an empty place
     * @param  callable(): array<string, mixed>  $saved  the person's saved data, for versions that cannot be asked
     * @return array{ok: bool|null, said: string|null, why: string|null, thing?: array<string, mixed>|null} thing: what lay there before
     */
    public function do(string $what, Slot $slot, ?string $mark, ?string $item, int $count, callable $saved): array
    {
        if ($what === 'put' ? $item === null : $mark === null) {
            throw new Refused('input', 422);
        }
        // Before the first question already: what is no item is not worth one.
        $what === 'put' && Commands::item($item);
        if ($what !== 'take' && ($count < 1 || $count > 99)) {
            throw new Refused('much', 422);
        }

        return $this->version >= 1519 ? $this->now($what, $slot, $mark, $item, $count) : $this->before($what, $slot, $mark, $item, $count, $saved);
    }

    /** @return array{ok: bool|null, said: string|null, why: string|null} */
    private function now(string $what, Slot $slot, ?string $mark, ?string $item, int $count): array
    {
        $ask = $this->commands->own("data get entity $this->name {$slot->path()}");
        $said = $this->talk->say([$ask]);
        if ($said === null) {
            // Nothing was changed yet, so this is no doubt but a no.
            throw new Refused('slow', 504);
        }
        $there = $this->there($said);
        if ($what === 'put' ? $there !== null : ($there === null || Items::mark($there) !== $mark)) {
            return ['ok' => false, 'said' => null, 'why' => $what === 'put' ? 'taken' : 'moved'];
        }
        $to = $slot->command();
        $place = $this->version >= 2724 ? "item replace entity $this->name $to with" : "replaceitem entity $this->name $to";
        if ($what === 'put') {
            $test = "unless entity @a[name=$this->name,nbt={$slot->holds(null)}]";
            $change = "$place ".Commands::item($item)." $count";
        } else {
            $test = "if entity @a[name=$this->name,nbt={$slot->holds($this->facts($there))}]";
            $change = match (true) {
                $what === 'take' => "$place minecraft:air",
                // Changes the number and leaves names, enchantments and everything else.
                $this->version >= 3837 => "item modify entity $this->name $to {function:\"minecraft:set_count\",count:$count}",
                array_diff_key($there, ['id' => 1, 'Count' => 1, 'Slot' => 1]) === [] => "$place ".Commands::item($there['id'])." $count",
                default => throw new Refused('special', 422),
            };
        }
        $said = $this->talk->say([$this->commands->own("execute $test run ".$this->commands->own($change)), $ask]);
        if ($said === null) {
            return ['ok' => null, 'said' => null, 'why' => 'slow', 'thing' => $there];
        }
        if (Answers::left($said)) {
            return ['ok' => false, 'said' => null, 'why' => 'left'];
        }
        $line = array_find($said, fn (string $one): bool => preg_match('/^(?:Replaced|Modified) a? ?slot/', $one) === 1);
        $no = array_find($said, fn (string $one): bool => Answers::why($one) !== null);
        if ($no !== null) {
            return ['ok' => false, 'said' => mb_substr($no, 0, 300), 'why' => Answers::why($no)];
        }
        $after = $this->there($said);
        $right = match ($what) {
            'take' => $after === null,
            'amount' => $after !== null && $after['id'] === $there['id'] && self::count($after) === $count,
            default => $after !== null && self::same($after['id'], (string) $item) && self::count($after) === $count,
        };

        // The game did it, and in the same moment something else came there: it says so with its own sentence.
        return $right || $line !== null && $what === 'take' ? ['ok' => true, 'said' => $line, 'why' => null, 'thing' => $there]
            : ['ok' => false, 'said' => $line, 'why' => match (true) {
                // Inside "execute" the game keeps quiet about a number it does not take. Then everything still lies as it did.
                $line !== null, $after === null && $what === 'put', $what === 'amount' && $after !== null && Items::mark($after) === $mark => 'much',
                $what === 'put' => 'taken',
                default => 'moved',
            }];
    }

    /**
     * Up to 1.12 the game shows nobody's things, but it says whether something is so. What should be there comes from the saved file.
     *
     * @return array{ok: bool|null, said: string|null, why: string|null}
     */
    private function before(string $what, Slot $slot, ?string $mark, ?string $item, int $count, callable $saved): array
    {
        $there = $slot->in($saved());
        if ($what !== 'put' && ($there === null || Items::mark($there) !== $mark)) {
            return ['ok' => false, 'said' => null, 'why' => 'moved'];
        }
        if ($what === 'amount' && isset($there['tag'])) {
            throw new Refused('special', 422);
        }
        $is = "testfor $this->name ".$slot->holds($what === 'put' ? null : $this->facts($there));
        $said = $this->talk->say([$this->commands->own($is)]);
        if ($said === null) {
            throw new Refused('slow', 504);
        }
        if (Answers::left($said)) {
            return ['ok' => false, 'said' => null, 'why' => 'left'];
        }
        $found = self::found($said);
        if ($found === null) {
            return ['ok' => false, 'said' => $said[0] ?? null, 'why' => 'version'];
        }
        if ($found !== ($what !== 'put')) {
            return ['ok' => false, 'said' => null, 'why' => $what === 'put' ? 'taken' : 'moved'];
        }
        $new = match ($what) {
            'take' => 'minecraft:air',
            'amount' => Commands::item($there['id'])." $count ".(int) ($there['Damage'] ?? 0),
            default => Commands::item($item)." $count",
        };
        $after = $what === 'put' ? $slot->holds(null) : $slot->holds(['count' => $what === 'take' ? $this->facts($there)['count'] : $count] + $this->facts($there));
        $said = $this->talk->say([$this->commands->own("replaceitem entity $this->name {$slot->command()} $new"), $this->commands->own("testfor $this->name $after")]);
        if ($said === null) {
            return ['ok' => null, 'said' => null, 'why' => 'slow', 'thing' => $there];
        }
        $found = self::found($said);
        $line = array_find($said, fn (string $one): bool => str_starts_with($one, 'Replaced slot'));
        if ($found === ($what !== 'take')) {
            return ['ok' => true, 'said' => $line, 'why' => null, 'thing' => $there];
        }
        $no = array_find($said, fn (string $one): bool => Answers::why($one) !== null);

        return ['ok' => false, 'said' => $no ?? $line, 'why' => $no === null ? 'much' : Answers::why($no)];
    }

    /**
     * Moves a thing to another place, or lets two change places. A command can only copy, so a move is a copy and then a removal, sent together, each
     * only while everything still lies as it was seen. Two that change places need an empty place in between. What broke off half way is taken back,
     * always so that nothing is lost: at worst something is there twice, and then the answer says so.
     *
     * @param  string|null  $goal  the mark of what lies at the other place; null for an empty one
     * @return array{ok: bool|null, said: string|null, why: string|null, thing?: array<string, mixed>|null}
     */
    public function move(Slot $from, Slot $to, string $mark, ?string $goal): array
    {
        if ($this->version < 2724) {
            throw new Refused('move_old', 422);
        }
        if ($from->name === $to->name) {
            throw new Refused('input', 422);
        }
        [$thing, $other, $free] = $this->both($from, $to, $goal !== null);
        if ($thing === null || Items::mark($thing) !== $mark || ($other === null ? null : Items::mark($other)) !== $goal) {
            return ['ok' => false, 'said' => null, 'why' => 'moved'];
        }
        $a = $this->facts($thing);
        $b = $other === null ? null : $this->facts($other);
        if ($b !== null && $free === null) {
            return ['ok' => false, 'said' => null, 'why' => 'full'];
        }
        $if = fn (Slot $slot, ?array $what): string => ($what === null ? 'unless' : 'if')." entity @a[name=$this->name,nbt={$slot->holds($what)}]";
        $copy = fn (Slot $into, Slot $of): string => "item replace entity $this->name {$into->command()} from entity $this->name {$of->command()}";
        $clear = fn (Slot $slot): string => "item replace entity $this->name {$slot->command()} with minecraft:air";
        $steps = $b === null || $free === null
            ? [[[$if($from, $a), $if($to, null)], $copy($to, $from)], [[$if($from, $a), $if($to, $a)], $clear($from)]]
            : [[[$if($from, $a), $if($to, $b), $if($free, null)], $copy($free, $to)], [[$if($free, $b), $if($from, $a), $if($to, $b)], $copy($to, $from)],
                [[$if($free, $b), $if($to, $a), $if($from, $a)], $copy($from, $free)], [[$if($free, $b), $if($from, $b), $if($to, $a)], $clear($free)]];
        $line = fn (array $step): string => $this->commands->own('execute '.implode(' ', $step[0]).' run '.$this->commands->own($step[1]));
        $said = $this->talk->say(array_map($line, $steps));
        if ($said === null) {
            return ['ok' => null, 'said' => null, 'why' => 'slow', 'thing' => $thing];
        }
        $done = array_values(array_filter($said, self::placed(...)));
        if (count($done) === count($steps)) {
            return ['ok' => true, 'said' => mb_substr($done[0], 0, 300), 'why' => null, 'thing' => $thing];
        }
        $no = array_find($said, fn (string $one): bool => Answers::why($one) !== null);
        if ($done === []) {
            return ['ok' => false, 'said' => $no === null ? null : mb_substr($no, 0, 300), 'why' => $no === null ? 'moved' : Answers::why($no)];
        }
        // Half way. Everything is still there at least once: only the copies go, and what was written over comes back out of the place in between.
        $undo = match (true) {
            $b === null || $free === null => [[[$if($to, $a)], $clear($to)]],
            count($done) === 1 => [[[$if($free, $b), $if($to, $b)], $clear($free)]],
            count($done) === 2 => [[[$if($free, $b), $if($to, $a)], $copy($to, $free)], [[$if($free, $b), $if($to, $b)], $clear($free)]],
            default => [[[$if($free, $b), $if($from, $b)], $clear($free)]],
        };
        $back = $this->talk->say(array_map($line, $undo));
        $whole = $back !== null && count(array_filter($back, self::placed(...))) === count($undo);

        return ['ok' => $whole ? count($done) === 3 : null, 'said' => null, 'why' => $whole ? (count($done) === 3 ? null : 'moved') : 'twice', 'thing' => $thing];
    }

    private static function placed(string $line): bool
    {
        return preg_match('/^Replaced a? ?slot/', $line) === 1;
    }

    /**
     * What lies at two places now, and one that is empty when it is needed.
     *
     * @return array{array<string, mixed>|null, array<string, mixed>|null, Slot|null}
     */
    private function both(Slot $from, Slot $to, bool $needs): array
    {
        $ask = fn (string $path): string => $this->commands->own("data get entity $this->name $path");
        $said = $this->talk->say([$ask($from->path()), $ask($to->path()), ...($needs ? [$ask('Inventory')] : [])]);
        if ($said === null) {
            throw new Refused('slow', 504);
        }
        if (Answers::left($said)) {
            throw new Refused('left');
        }
        $answer = Answers::values($said);
        if (count($answer) !== ($needs ? 3 : 2)) {
            throw new Refused('unclear', 502);
        }
        try {
            $found = array_map(fn (string $line): mixed => Answers::value($line, $this->name), $answer);
        } catch (RuntimeException) {
            throw new Refused('unclear', 502);
        }
        foreach ([$found[0], $found[1]] as $stack) {
            if ($stack !== null && (! is_array($stack) || ! is_string($stack['id'] ?? null))) {
                throw new Refused('unclear', 502);
            }
        }
        $free = null;
        if ($needs) {
            is_array($found[2]) || throw new Refused('unclear', 502);
            $used = array_map(fn (mixed $one): mixed => is_array($one) ? ($one['Slot'] ?? null) : null, $found[2]);
            // From the far end of the pack: the hot bar is what people look at.
            $at = array_find(range(35, 0), fn (int $n): bool => ! in_array($n, $used, true));
            $free = $at === null ? null : Slot::of("container.$at", $this->version);
        }

        return [$found[0], $found[1], $free];
    }

    /** @param  list<string>  $said */
    private static function found(array $said): ?bool
    {
        foreach ($said as $line) {
            if (preg_match('/^Found /', $line) === 1) {
                return true;
            }
            if (str_contains($line, 'did not match the required data structure')) {
                return false;
            }
        }

        return null;
    }

    /** @param  list<string>  $said @return array<string, mixed>|null */
    private function there(array $said): ?array
    {
        if (Answers::left($said)) {
            throw new Refused('left', 409);
        }
        $answer = Answers::values($said);
        try {
            $stack = count($answer) === 1 ? Answers::value($answer[0], $this->name) : throw new RuntimeException('Not one answer.');
        } catch (RuntimeException) {
            throw new Refused('unclear', 502);
        }
        if ($stack !== null && (! is_array($stack) || ! is_string($stack['id'] ?? null))) {
            throw new Refused('unclear', 502);
        }

        return $stack;
    }

    /**
     * @param  array<string, mixed>  $stack
     * @return array{id: string, count: int, damage?: int}
     */
    private function facts(array $stack): array
    {
        $id = $stack['id'] ?? null;
        if (! is_string($id) || preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $id) !== 1) {
            throw new Refused('special', 422);
        }

        return ['id' => $id, 'count' => self::count($stack)] + ($this->version < 1519 && is_int($stack['Damage'] ?? null) ? ['damage' => $stack['Damage']] : []);
    }

    /** @param  array<string, mixed>  $stack */
    private static function count(array $stack): int
    {
        return (int) ($stack['count'] ?? $stack['Count'] ?? 1);
    }

    private static function same(string $a, string $b): bool
    {
        $long = fn (string $id): string => str_contains($id, ':') ? $id : "minecraft:$id";

        return $long($a) === $long($b);
    }
}
