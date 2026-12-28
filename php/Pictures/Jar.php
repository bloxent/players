<?php

declare(strict_types=1);

namespace Players\Pictures;

use Players\Items;
use Players\Snbt;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Takes out of the game's own file what the pictures of its things are made of: models, what says which model a thing has, and the points of
 * the textures. Nothing is ever unpacked onto the disk, so a name in the file cannot lead anywhere.
 *
 * Why the browser draws and not PHP: a page with 41 + 27 things would be 68 pictures of 96 by 96 points for each person looked at, about a
 * second of PHP each time and a file for each kind of thing, while a browser draws one in under a millisecond, in just the size its screen has,
 * with the shimmer that moves. The whole version is one packed answer that the browser keeps, so the second page asks for nothing. Nothing is
 * run as an address (data: or blob:) either: points go straight onto a canvas, which no content security policy forbids.
 *
 * What is made: "PLRP", four bytes with the length of the JSON, the JSON, and behind it the points of all textures. All of it packed with gzip.
 */
final class Jar
{
    /** Raised when something below changes what is made: what was kept before is then made anew. */
    public const int FORMAT = 1;

    private const int LARGEST = 3_000_000;

    private const int WHOLE = 80_000_000;

    /** Pictures of beings that things are drawn with. The game draws these with code, not with a model. */
    private const string BEINGS = '#^entity/(chest/(?!.*_(?:left|right)$)\w+|shulker/shulker\w*|bed/\w+|banner_base|banner/\w+|shield_base(?:_nopattern)?|shield/\w+|skeleton/(?:wither_)?skeleton|zombie/zombie|creeper/creeper'
        .'|enderdragon/dragon|piglin/piglin|steve|player/slim/steve|conduit/base|decorated_pot/\w+|copper_golem/(?!.*eyes)\w+)$#D';

    /** Hearts, food, armour, experience, effects, frames of advancements, outlines of empty places. */
    private const string SIGNS = '#^(gui/icons|gui/container/inventory|gui/advancements/widgets|gui/sprites/hud/(?:heart/(?:container|(?:absorbing_|poisoned_|withered_|frozen_)?(?:full|half))|food_\w+|armor_\w+|experience_bar_\w+)'
        .'|gui/sprites/advancements/(?:task|goal|challenge)_frame_\w+|(?:gui/sprites/container/slot|item|items)/(?:empty_armor_slot_)?(?:helmet|chestplate|leggings|boots|shield)|mob_effect/\w+|font/ascii|misc/enchanted_(?:item_glint|glint_item))$#D';

    /** While somebody does something with a thing in the hand it looks different. In a bag it never does. */
    private const array DOING = ['using_item', 'fishing_rod/cast', 'crossbow/pull', 'use_duration', 'use_cycle', 'bundle/has_selected_item', 'custom_model_data'];

    private const array DOING_OLD = ['pulling', 'pull', 'cast', 'blocking', 'throwing', 'brushing', 'tooting', 'custom_model_data'];

    /** @var array<string, int> name in the file => size */
    private array $names = [];

    /** @var array<string, array<string, mixed>> */
    private array $models = [];

    /** @var array<string, array{int, int, int}> */
    private array $textures = [];

    private string $points = '';

    private int $read = 0;

    private function __construct(private readonly ZipArchive $zip) {}

    /** @return string the packed whole */
    public static function gather(string $file, string $version): string
    {
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('broken');
        }
        try {
            return (new self($zip))->all($version);
        } finally {
            $zip->close();
        }
    }

    private function all(string $version): string
    {
        if ($this->zip->numFiles > 120_000) {
            throw new RuntimeException('broken');
        }
        for ($n = 0; $n < $this->zip->numFiles; $n++) {
            $about = $this->zip->statIndex($n);
            // Only the game's own names, in the one way the game writes them.
            if ($about !== false && preg_match('#^(?:assets|data)/minecraft/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(?:\.[a-z0-9]+)+$#Di', $about['name']) === 1) {
                $this->names[$about['name']] = $about['size'];
            }
        }
        $about = $this->json('version.json', false);
        $defs = $this->defs();
        $words = $defs === [] ? $this->json('assets/minecraft/lang/en_us.json') : [];
        $things = [];
        foreach (array_keys($defs) as $name) {
            $things[] = $name;
        }
        if ($defs === []) {
            foreach ($this->in('assets/minecraft/models/item/', '.json') as $name) {
                // Since 1.13 the words say which models are things. Before, the page has the list: the models had names of their own.
                $is = $words !== [] && (isset($words["item.minecraft.$name"]) || isset($words["block.minecraft.$name"]));
                if ($is || $words === []) {
                    $this->model("item/$name");
                }
                $is && $things[] = $name;
            }
        }
        if ($things === [] && $this->models === []) {
            throw new RuntimeException('broken');
        }
        foreach ($defs as $def) {
            $this->follow($def);
        }
        $trims = $this->trims();
        foreach ($this->in('assets/minecraft/textures/', '.png') as $name) {
            if (preg_match(self::BEINGS, $name) === 1 || preg_match(self::SIGNS, $name) === 1) {
                $this->texture($name);
            }
        }
        $grass = $this->points('colormap/grass');
        $head = [
            'format' => self::FORMAT, 'version' => $version, 'data' => (int) ($about['world_version'] ?? 0),
            'things' => $things, 'defs' => (object) $defs, 'models' => (object) $this->models, 'textures' => (object) $this->textures, 'trims' => $trims, 'advances' => (object) $this->advances(),
            // Grass in a bag has the colour of one certain place on the map of colours.
            'grass' => $grass === null || $grass[0] < 256 || $grass[1] < 256 ? 0x7CBD6B : unpack('N', "\0".substr($grass[2], (127 * $grass[0] + 127) * 4, 3))[1],
        ];
        $json = json_encode($head, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $all = 'PLRP'.pack('V', strlen($json)).$json.$this->points;

        return gzencode($all, 9) ?: throw new RuntimeException('broken');
    }

    /** @return array<string, mixed> thing => what says which model it has, since 1.21.4 */
    private function defs(): array
    {
        $all = [];
        foreach ($this->in('assets/minecraft/items/', '.json') as $name) {
            $def = $this->json("assets/minecraft/items/$name.json")['model'] ?? null;
            if (is_array($def)) {
                $all[$name] = $def;
            }
        }

        return $all;
    }

    /** Every model that can be meant. @param  array<mixed>  $def */
    private function follow(array $def, int $depth = 0): void
    {
        if ($depth > 24 || in_array(self::short((string) ($def['property'] ?? '')), self::DOING, true)) {
            // What it is when nobody does anything.
            foreach (['on_false', 'fallback'] as $rest) {
                $depth <= 24 && is_array($def[$rest] ?? null) && $this->follow($def[$rest], $depth + 1);
            }

            return;
        }
        foreach (['model', 'base'] as $key) {
            is_string($def[$key] ?? null) && $this->model(self::short($def[$key]));
        }
        foreach ($def as $part) {
            is_array($part) && $this->follow($part, $depth + 1);
        }
    }

    private function model(string $name, int $depth = 0): void
    {
        if (isset($this->models[$name]) || str_starts_with($name, 'builtin/') || $depth > 24 || count($this->models) > 20_000) {
            return;
        }
        $file = $this->json("assets/minecraft/models/$name.json");
        if ($file === []) {
            return;
        }
        $model = array_filter([
            'parent' => is_string($file['parent'] ?? null) ? self::short($file['parent']) : null,
            'light' => is_string($file['gui_light'] ?? null) ? $file['gui_light'] : null,
            'gui' => is_array($file['display']['gui'] ?? null) ? $file['display']['gui'] : null,
        ]);
        foreach (is_array($file['textures'] ?? null) ? $file['textures'] : [] as $key => $texture) {
            // Since 26.1 one can say more about it than its name.
            $texture = is_array($texture) ? ($texture['sprite'] ?? null) : $texture;
            if (is_string($texture) && $key !== 'particle' || is_string($texture) && str_starts_with($texture, '#')) {
                $model['textures'][$key] = str_starts_with($texture, '#') ? $texture : self::short($texture);
            } elseif (is_string($texture)) {
                $model['particle'] = self::short($texture);
            }
        }
        foreach (is_array($file['elements'] ?? null) ? $file['elements'] : [] as $one) {
            if (is_array($one) && is_array($one['from'] ?? null) && is_array($one['to'] ?? null) && is_array($one['faces'] ?? null)) {
                $faces = array_map(fn (mixed $face): array => array_intersect_key((array) $face, ['uv' => 1, 'texture' => 1, 'rotation' => 1, 'tintindex' => 1, 'cullface' => 1]), $one['faces']);
                $model['elements'][] = array_intersect_key($one, ['from' => 1, 'to' => 1, 'rotation' => 1]) + ['faces' => $faces];
            }
        }
        foreach (is_array($file['overrides'] ?? null) ? $file['overrides'] : [] as $one) {
            $when = [];
            foreach (is_array($one['predicate'] ?? null) ? $one['predicate'] : [] as $key => $value) {
                $when[self::short((string) $key)] = $value;
            }
            if (is_string($one['model'] ?? null) && array_intersect_key($when, array_flip(self::DOING_OLD)) === []) {
                $model['overrides'][] = [$when, self::short($one['model'])];
            }
        }
        $this->models[$name] = $model;
        foreach ($model['textures'] ?? [] as $texture) {
            str_starts_with($texture, '#') || $this->texture($texture);
        }
        isset($model['parent']) && $this->model($model['parent'], $depth + 1);
        foreach ($model['overrides'] ?? [] as [, $other]) {
            $this->model($other, $depth + 1);
        }
    }

    private function texture(string $name): void
    {
        if (isset($this->textures[$name]) || ($found = $this->points($name)) === null) {
            return;
        }
        [$w, $h, $points] = $found;
        // A moving one: its pictures stand one below the other.
        $moves = $this->json("assets/minecraft/textures/$name.png.mcmeta")['animation'] ?? null;
        if (is_array($moves)) {
            $wide = min($w, max(1, (int) ($moves['width'] ?? min($w, $h))));
            $high = min($h, max(1, (int) ($moves['height'] ?? (isset($moves['width']) ? $h : min($w, $h)))));
            $first = $moves['frames'][0] ?? 0;
            $first = (int) (is_array($first) ? ($first['index'] ?? 0) : $first);
            $from = ($first + 1) * $high <= $h ? $first * $high : 0;
            $cut = '';
            for ($y = 0; $y < $high; $y++) {
                $cut .= substr($points, ($from + $y) * $w * 4, $wide * 4);
            }
            [$w, $h, $points] = [$wide, $high, $cut];
        }
        $this->textures[$name] = [$w, $h, strlen($this->points)];
        $this->points .= $points;
    }

    /** @return array{int, int, string}|null */
    private function points(string $name): ?array
    {
        $png = $this->get("assets/minecraft/textures/$name.png");

        return $png === null ? null : Png::read($png);
    }

    /**
     * Trimmed armour is one picture whose greys are exchanged for the colours of the material.
     *
     * @return array{from: string, of: array<string, string>}|null the palette of the greys, and that of each material
     */
    private function trims(): ?array
    {
        foreach (['items', 'blocks'] as $atlas) {
            foreach ($this->json("assets/minecraft/atlases/$atlas.json")['sources'] ?? [] as $one) {
                if (! is_array($one) || ! str_contains((string) ($one['type'] ?? ''), 'paletted_permutations') || ! str_contains((string) json_encode($one['textures'] ?? ''), 'trims\/items\/')) {
                    continue;
                }
                $of = array_map(fn (mixed $path): string => self::short((string) $path), (array) ($one['permutations'] ?? []));
                $from = self::short((string) ($one['palette_key'] ?? ''));
                if ($this->points($from) === null) {
                    // Since 26.1 the colours lie in a folder of their own, which the file does not say.
                    [$from, $of] = ["palettes/$from", array_map(fn (string $path): string => "palettes/$path", $of)];
                }
                foreach ([...(array) ($one['textures'] ?? []), $from, ...$of] as $texture) {
                    $this->texture(self::short((string) $texture));
                }

                return ['from' => $from, 'of' => $of];
            }
        }

        return null;
    }

    /** @return array<string, array{icon: array<string, mixed>, frame: string}> */
    private function advances(): array
    {
        $all = [];
        foreach (['data/minecraft/advancement/', 'data/minecraft/advancements/', 'assets/minecraft/advancements/'] as $folder) {
            foreach ($this->in($folder, '.json') as $name) {
                $show = str_starts_with($name, 'recipes/') ? null : ($this->json("$folder$name.json")['display'] ?? null);
                if (! is_array($show['icon'] ?? null)) {
                    continue;
                }
                $icon = $show['icon'];
                $stack = ['id' => $icon['id'] ?? $icon['item'] ?? '', 'components' => $icon['components'] ?? []] + (isset($icon['data']) ? ['Damage' => (int) $icon['data']] : []);
                try {
                    $stack += is_string($icon['nbt'] ?? null) ? ['tag' => Snbt::read($icon['nbt'])] : [];
                } catch (Throwable) {
                    // The plain thing then.
                }
                $thing = Items::one($stack, false);
                if ($thing !== null) {
                    $all["minecraft:$name"] = ['icon' => array_intersect_key($thing, ['id' => 1, 'look' => 1]), 'frame' => is_string($show['frame'] ?? null) ? $show['frame'] : 'task'];
                }
            }
        }

        return $all;
    }

    /** @return list<string> names without folder and ending */
    private function in(string $folder, string $end): array
    {
        $all = [];
        foreach ($this->names as $name => $size) {
            if (str_starts_with($name, $folder) && str_ends_with($name, $end)) {
                $all[] = substr($name, strlen($folder), -strlen($end));
            }
        }
        sort($all);

        return $all;
    }

    /** @return array<mixed> */
    private function json(string $name, bool $listed = true): array
    {
        $text = $this->get($name, $listed);
        $data = $text === null ? null : json_decode($text, true, 64);

        return is_array($data) ? $data : [];
    }

    /** Never more than a limit for one, and one for all together: a small file can say it is a huge one. */
    private function get(string $name, bool $listed = true): ?string
    {
        if ($listed && ($this->names[$name] ?? self::LARGEST + 1) > self::LARGEST) {
            return null;
        }
        $text = $this->zip->getFromName($name, self::LARGEST);
        $this->read += strlen((string) $text);
        if ($this->read > self::WHOLE) {
            throw new RuntimeException('broken');
        }

        return $text === false ? null : $text;
    }

    private static function short(string $name): string
    {
        return str_starts_with($name, 'minecraft:') ? substr($name, 10) : $name;
    }
}
