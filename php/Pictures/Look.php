<?php

declare(strict_types=1);

namespace Players\Pictures;

use Players\Names;

/** What of a thing changes how it looks: colours, patterns, a face, whether a crossbow is loaded. In few words, for the page that draws it. */
final class Look
{
    /** The colours in the order of the game since 1.13. Before, a banner counted them from the other end. */
    private const array COLOURS = ['white', 'orange', 'magenta', 'light_blue', 'yellow', 'lime', 'pink', 'gray', 'light_gray', 'cyan', 'purple', 'blue', 'brown', 'green', 'red', 'black'];

    /** The short names patterns had until 1.20.4. */
    private const array PATTERNS = ['b' => 'base', 'bl' => 'square_bottom_left', 'br' => 'square_bottom_right', 'tl' => 'square_top_left', 'tr' => 'square_top_right', 'bs' => 'stripe_bottom', 'ts' => 'stripe_top', 'ls' => 'stripe_left',
        'rs' => 'stripe_right', 'cs' => 'stripe_center', 'ms' => 'stripe_middle', 'drs' => 'stripe_downright', 'dls' => 'stripe_downleft', 'ss' => 'small_stripes', 'cr' => 'cross', 'sc' => 'straight_cross', 'bt' => 'triangle_bottom',
        'tt' => 'triangle_top', 'bts' => 'triangles_bottom', 'tts' => 'triangles_top', 'ld' => 'diagonal_left', 'rd' => 'diagonal_up_right', 'lud' => 'diagonal_up_left', 'rud' => 'diagonal_right', 'mc' => 'circle', 'mr' => 'rhombus',
        'vh' => 'half_vertical', 'hh' => 'half_horizontal', 'vhr' => 'half_vertical_right', 'hhb' => 'half_horizontal_bottom', 'bo' => 'border', 'cbo' => 'curly_border', 'gra' => 'gradient', 'gru' => 'gradient_up', 'bri' => 'bricks',
        'cre' => 'creeper', 'sku' => 'skull', 'flo' => 'flower', 'moj' => 'mojang', 'glb' => 'globe', 'pig' => 'piglin', 'flw' => 'flow', 'gus' => 'guster'];

    /**
     * @param  array<mixed>  $stack
     * @return array<string, mixed>
     */
    public static function of(array $stack): array
    {
        $new = self::part($stack, 'components');
        $old = self::part($stack, 'tag');
        $has = fn (string $name): mixed => $new["minecraft:$name"] ?? null;
        $show = self::part($old, 'display');
        $block = self::part($old, 'BlockEntityTag');
        // Until 1.12 the number beside the id said which wool it is, or how worn a tool.
        $data = is_int($stack['Damage'] ?? null) ? $stack['Damage'] & 0xFFFF : null;
        $colour = fn (mixed $value): ?int => is_int($value) && $value >= 0 && $value < 16 ? ($data === null ? $value : 15 - $value) : (($at = array_search($value, self::COLOURS, true)) === false ? null : $at);
        $potion = $has('potion_contents');
        $potion = is_string($potion) ? ['potion' => $potion] : (is_array($potion) ? $potion : []);
        $dye = $has('dyed_color') ?? $show['color'] ?? null;
        $loaded = $has('charged_projectiles') ?? (($old['Charged'] ?? 0) ? ($old['ChargedProjectiles'] ?? null) : null);
        $star = $has('firework_explosion') ?? $old['Explosion'] ?? null;
        $trim = $has('trim') ?? $old['Trim'] ?? null;
        $skull = $has('profile') ?? $old['SkullOwner'] ?? null;
        $sherds = $has('pot_decorations') ?? $block['sherds'] ?? null;
        // Since 26.1 more than one kind of component can hold the faces of a pot, by side.
        $sherds = is_array($sherds) && ! array_is_list($sherds) ? [$sherds['back'] ?? null, $sherds['left'] ?? null, $sherds['right'] ?? null, $sherds['front'] ?? null] : $sherds;

        return array_filter([
            'data' => $data ?: null,
            'dye' => self::number(is_array($dye) ? ($dye['rgb'] ?? null) : $dye),
            'potion' => self::id($potion['potion'] ?? $old['Potion'] ?? null),
            'colour' => self::number($potion['custom_color'] ?? $old['CustomPotionColor'] ?? null),
            'effects' => self::effects($potion['custom_effects'] ?? $old['custom_potion_effects'] ?? $old['CustomPotionEffects'] ?? null),
            'base' => $colour($has('base_color') ?? $block['Base'] ?? null),
            'patterns' => self::patterns($has('banner_patterns') ?? $block['Patterns'] ?? null, $colour),
            'skin' => self::skin($skull), 'who' => self::who($skull),
            'trim' => is_array($trim) ? self::id($trim['material'] ?? null) : null,
            'loaded' => is_array($loaded) && $loaded !== [] ? (str_contains((string) json_encode($loaded), 'firework_rocket') ? 'rocket' : 'arrow') : null,
            'stars' => is_array($star) ? array_values(array_filter(array_slice((array) ($star['colors'] ?? $star['Colors'] ?? []), 0, 16), is_int(...))) : null,
            'map' => self::number($has('map_color') ?? $show['MapColor'] ?? null),
            'state' => array_filter(array_map(fn (mixed $value): ?string => is_scalar($value) ? substr((string) $value, 0, 40) : null, array_slice((array) ($has('block_state') ?? $old['BlockStateTag'] ?? []), 0, 12))),
            'lodestone' => isset($new['minecraft:lodestone_tracker']) || isset($old['LodestoneDimension']) || isset($old['LodestonePos']) ?: null,
            'sherds' => is_array($sherds) ? array_map(self::id(...), array_slice(array_values($sherds), 0, 4)) : null,
            'being' => self::id(self::part($old, 'EntityTag')['id'] ?? null),
            'model' => self::id($has('item_model')),
            'most' => self::number($has('max_damage')),
            'glint' => ($glint = $has('enchantment_glint_override')) === null ? null : (int) (bool) $glint,
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }

    private static function number(mixed $value): ?int
    {
        return is_int($value) ? $value & 0xFFFFFF : null;
    }

    private static function id(mixed $value): ?string
    {
        $value = is_array($value) ? ($value['asset_name'] ?? $value['asset_id'] ?? null) : $value;

        return is_string($value) && preg_match('#^(?:minecraft:)?([a-zA-Z0-9_./:-]{1,100})$#D', $value, $part) === 1 ? $part[1] : null;
    }

    /** @return list<array{string, int}>|null name and strength */
    private static function effects(mixed $all): ?array
    {
        $found = [];
        foreach (is_array($all) ? array_slice($all, 0, 20) : [] as $one) {
            $id = is_array($one) ? ($one['id'] ?? $one['Id'] ?? null) : null;
            $id = is_int($id) ? (string) $id : self::id($id);
            if ($id !== null) {
                $found[] = [$id, max(0, min(255, (int) ($one['amplifier'] ?? $one['Amplifier'] ?? 0)))];
            }
        }

        return $found === [] ? null : $found;
    }

    /** @return list<array{string, int}>|null The game draws sixteen at most. */
    private static function patterns(mixed $all, callable $colour): ?array
    {
        $found = [];
        foreach (is_array($all) ? array_slice(array_values($all), 0, 16) : [] as $one) {
            $name = is_array($one) ? ($one['pattern'] ?? $one['Pattern'] ?? null) : null;
            $name = is_string($name) ? (self::PATTERNS[$name] ?? self::id($name)) : self::id($name);
            $dye = is_array($one) ? $colour($one['color'] ?? $one['Color'] ?? null) : null;
            if ($name !== null && $dye !== null) {
                $found[] = [$name, $dye];
            }
        }

        return $found === [] ? null : $found;
    }

    /** The sign of a skin on the one server Mojang keeps them on. */
    private static function skin(mixed $skull): ?string
    {
        $all = is_array($skull) ? ($skull['properties'] ?? $skull['Properties'] ?? []) : [];
        $all = is_array($all) ? $all : [];
        $value = $all['textures'][0]['Value'] ?? $all['textures'][0] ?? array_find($all, fn (mixed $one): bool => is_array($one) && ($one['name'] ?? '') === 'textures')['value'] ?? null;
        $url = is_string($value) && strlen($value) < 4000 ? json_decode((string) base64_decode($value), true, 8)['textures']['SKIN']['url'] ?? null : null;

        return is_string($url) && preg_match('#^https?://textures\.minecraft\.net/texture/([0-9a-f]{20,80})$#D', $url, $part) === 1 ? $part[1] : null;
    }

    private static function who(mixed $skull): ?string
    {
        $id = is_array($skull) ? ($skull['id'] ?? $skull['Id'] ?? null) : null;
        if (is_array($id) && count($id) === 4 && array_all($id, is_int(...))) {
            $id = bin2hex(pack('N4', ...array_values($id)));
        }

        return is_string($id) ? Names::id($id) : null;
    }

    /** @param  array<mixed>  $of @return array<mixed> */
    private static function part(array $of, string $name): array
    {
        return is_array($of[$name] ?? null) ? $of[$name] : [];
    }
}
