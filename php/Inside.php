<?php

declare(strict_types=1);

namespace Players;

/**
 * What lies in a shulker box or a bundle: read from the game's data, and changed twice, once here and once by commands for the copy the game holds.
 * Only when both come out the same is anything written into somebody's inventory (Box).
 *
 * The game's own notation: up to 1.20.4 "tag.BlockEntityTag.Items" and "tag.Items", since 1.20.5 the components "container" (each with its place) and
 * "bundle_contents" (a row without places, the last put in first). minecraft.wiki/w/Data_component_format
 */
final class Inside
{
    /** Places of a shulker box. */
    public const int PLACES = 27;

    private function __construct(public readonly bool $bundle, private readonly bool $new) {}

    /** Null: this is neither. @param  array<string, mixed>|null  $stack */
    public static function of(?array $stack, int $version): ?self
    {
        $id = (string) ($stack['id'] ?? '');

        return match (true) {
            preg_match('/^minecraft:(?:\w+_)?shulker_box$/D', $id) === 1 => new self(false, $version >= 3837),
            preg_match('/^minecraft:(?:\w+_)?bundle$/D', $id) === 1 => new self(true, $version >= 3837),
            default => null,
        };
    }

    /** May a thing go in here? The game itself puts no shulker box into another, and none into a bundle. */
    public static function takes(string $id): bool
    {
        return preg_match('/^(?:minecraft:)?(?:\w+_)?shulker_box$/D', $id) !== 1;
    }

    /** @param  array<string, mixed>  $box @return array<int, array<string, mixed>> the stacks by their place */
    public function all(array $box): array
    {
        $all = [];
        foreach ($this->row($box) as $n => $one) {
            if (! is_array($one)) {
                continue;
            }
            if ($this->bundle) {
                $all[$n] = $one;
            } elseif ($this->new) {
                is_array($one['item'] ?? null) && $all[(int) ($one['slot'] ?? -1)] = $one['item'];
            } else {
                $all[(int) ($one['Slot'] ?? -1)] = array_diff_key($one, ['Slot' => 1]);
            }
        }

        return $all;
    }

    /** @param  array<string, mixed>  $box @param  array<int, array<string, mixed>>  $all @return array<string, mixed> the same box with these things */
    public function with(array $box, array $all): array
    {
        ksort($all);
        $row = [];
        foreach ($all as $n => $stack) {
            $row[] = $this->bundle ? $stack : ($this->new ? ['slot' => $n, 'item' => $stack] : ['Slot' => $n] + $stack);
        }
        if ($this->new) {
            $box['components'][$this->bundle ? 'minecraft:bundle_contents' : 'minecraft:container'] = $row;
        } elseif ($this->bundle) {
            $box['tag']['Items'] = $row;
        } else {
            $box['tag']['BlockEntityTag']['Items'] = $row;
        }

        return $box;
    }

    /**
     * One word for a box, whatever order its things are written down in. An emptied box may lose the empty row on its way through the game.
     *
     * @param  array<string, mixed>  $box
     */
    public function mark(array $box): string
    {
        $box = $this->with(array_diff_key($box, ['Slot' => 1]), $this->all($box));
        if ($this->row($box) === []) {
            if ($this->new) {
                unset($box['components'][$this->bundle ? 'minecraft:bundle_contents' : 'minecraft:container']);
            } elseif ($this->bundle) {
                unset($box['tag']['Items']);
            } else {
                unset($box['tag']['BlockEntityTag']['Items']);
            }
        }
        foreach (['components', 'tag'] as $part) {
            if (($box[$part]['BlockEntityTag'] ?? null) === []) {
                unset($box[$part]['BlockEntityTag']);
            }
            if (($box[$part] ?? null) === []) {
                unset($box[$part]);
            }
        }

        return Items::mark($box);
    }

    /** How full a bundle is with these things, in 64ths; it holds 64. @param  array<int, array<string, mixed>>  $all @param  callable(array<string, mixed>): int  $most  how many of a thing make a stack */
    public static function weight(array $all, callable $most): float
    {
        $sum = 0.0;
        foreach ($all as $stack) {
            $inner = preg_match('/^minecraft:(?:\w+_)?bundle$/D', (string) ($stack['id'] ?? '')) === 1 ? new self(true, ! isset($stack['Count'])) : null;
            $bees = ($stack['components']['minecraft:bees'] ?? $stack['tag']['BlockEntityTag']['Bees'] ?? []) !== [];
            $one = $inner !== null ? 4 + self::weight($inner->all($stack), $most) : ($bees ? 64 : 64 / max(1, $most($stack)));
            $sum += $one * self::count($stack);
        }

        return $sum;
    }

    /** @param  array<string, mixed>  $stack */
    public static function count(array $stack): int
    {
        return (int) ($stack['count'] ?? $stack['Count'] ?? 1);
    }

    /** @param  array<string, mixed>  $stack @return array<string, mixed> */
    public function counted(array $stack, int $count): array
    {
        return [$this->new ? 'count' : 'Count' => $count] + $stack;
    }

    /** Takes the thing at a place out of the copy; with $as it is kept there under that name first. @return list<string> */
    public function out(string $box, int $n, ?string $as = null): array
    {
        $lines = [];
        if ($as !== null) {
            $lines[] = "data modify storage blx:box $as set from storage blx:box {$this->item($box, $n)}";
            $this->bundle || $this->new || $lines[] = "data remove storage blx:box $as.Slot";
        }

        return [...$lines, "data remove storage blx:box {$this->entry($box, $n)}"];
    }

    /** Puts what the storage has under a name at a place of the copy. @return list<string> */
    public function in(string $box, int $n, string $from): array
    {
        $row = $this->path($box);

        return match (true) {
            $this->bundle => ["data modify storage blx:box $row prepend from storage blx:box $from"],
            $this->new => ["data modify storage blx:box x.new set value {slot:$n}", "data modify storage blx:box x.new.item set from storage blx:box $from", "data modify storage blx:box $row append from storage blx:box x.new"],
            default => ["data modify storage blx:box x.new set from storage blx:box $from", "data modify storage blx:box x.new.Slot set value {$n}b", "data modify storage blx:box $row append from storage blx:box x.new"],
        };
    }

    public function number(string $box, int $n, int $count): string
    {
        return "data modify storage blx:box {$this->item($box, $n)}.".($this->new ? "count set value $count" : "Count set value {$count}b");
    }

    /** Two places of one box change their numbers; one of them may be empty. @return list<string> */
    public function swap(string $box, int $a, int $b, bool $both): array
    {
        [$name, $end] = $this->new ? ['slot', ''] : ['Slot', 'b'];
        $set = fn (int $from, int $to): string => "data modify storage blx:box {$this->entry($box, $from)}.$name set value $to$end";

        return $both ? [$set($a, 100), $set($b, $a), $set(100, $b)] : [$set($a, $b)];
    }

    /** @return array<mixed> */
    private function row(array $box): array
    {
        $row = $this->new ? $box['components'][$this->bundle ? 'minecraft:bundle_contents' : 'minecraft:container'] ?? [] : ($this->bundle ? $box['tag']['Items'] ?? [] : $box['tag']['BlockEntityTag']['Items'] ?? []);

        return is_array($row) ? array_values($row) : [];
    }

    private function path(string $box): string
    {
        return $box.($this->new ? '.components."minecraft:'.($this->bundle ? 'bundle_contents' : 'container').'"' : ($this->bundle ? '.tag.Items' : '.tag.BlockEntityTag.Items'));
    }

    private function entry(string $box, int $n): string
    {
        return $this->path($box).($this->bundle ? "[$n]" : ($this->new ? "[{slot:$n}]" : "[{Slot:{$n}b}]"));
    }

    private function item(string $box, int $n): string
    {
        return $this->entry($box, $n).($this->new && ! $this->bundle ? '.item' : '');
    }
}
