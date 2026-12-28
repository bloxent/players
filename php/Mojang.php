<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Players\Pictures\Png;
use Throwable;

/** Ids, names and faces from Mojang's own servers. Asked rarely: every answer is kept, and all of the panel together asks at most 60 times a minute. */
final class Mojang
{
    private const string LOOKUP = 'https://api.minecraftservices.com/minecraft/profile/lookup/name/';

    private const string PROFILE = 'https://sessionserver.mojang.com/session/minecraft/profile/';

    /** @return array{id: string, name: string}|null null: nobody has this name */
    public static function person(string $name): ?array
    {
        if (preg_match('/^\w{1,16}$/D', $name) !== 1) {
            return null;
        }
        $key = 'players:mojang:name:'.strtolower($name);
        $known = Cache::get($key);
        if ($known !== null) {
            return $known ?: null;
        }
        $answer = self::get(self::LOOKUP.$name);
        $id = Names::id($answer['id'] ?? null);
        $found = $id !== null && is_string($answer['name'] ?? null) && Names::java($answer['name']) ? ['id' => $id, 'name' => $answer['name']] : null;
        Cache::put($key, $found ?? false, $found ? 86_400 : 600);

        return $found;
    }

    /** @return array{name: string|null, face: string|null}|null null: not now */
    public static function look(string $id, bool $ask = true): ?array
    {
        $none = ['name' => null, 'face' => null];
        if (! Names::atMojang($id)) {
            return $none;
        }
        $known = Cache::get("players:mojang:look:$id");
        if ($known !== null || ! $ask) {
            return $known;
        }
        try {
            $answer = self::get(self::PROFILE.str_replace('-', '', $id));
            $face = null;
            foreach (is_array($answer['properties'] ?? null) ? $answer['properties'] : [] as $one) {
                if (($one['name'] ?? '') === 'textures') {
                    $skin = json_decode((string) base64_decode((string) ($one['value'] ?? '')), true)['textures']['SKIN']['url'] ?? null;
                    $face = is_string($skin) ? self::face($skin) : null;
                }
            }
            $name = $answer['name'] ?? null;
            $found = ['name' => is_string($name) && Names::java($name) ? $name : null, 'face' => $face];
            Cache::put("players:mojang:look:$id", $found, $face !== null ? 604_800 : 86_400);

            return $found;
        } catch (Throwable) {
            return null;
        }
    }

    /** The skin is only taken from the one server Mojang keeps them on. */
    private static function face(string $url): ?string
    {
        $bytes = self::texture($url);

        return $bytes === null ? null : self::cut($bytes);
    }

    private static function texture(string $url): ?string
    {
        if (preg_match('#^https?://textures\.minecraft\.net/texture/([0-9a-f]{20,80})$#D', $url, $part) !== 1 || ! self::free()) {
            return null;
        }
        // Not as a stream: that way of asking does not know the address that was checked, and looks the name up again.
        $answer = Outside::to("https://textures.minecraft.net/texture/$part[1]", 5)
            ->withOptions(['curl' => [CURLOPT_NOPROGRESS => false, CURLOPT_XFERINFOFUNCTION => fn ($line, int $all, int $now): int => max($all, $now) > 65_536 ? 1 : 0]])
            ->get("https://textures.minecraft.net/texture/$part[1]");
        $bytes = $answer->ok() ? $answer->body() : '';

        return $bytes !== '' && strlen($bytes) <= 65_536 ? $bytes : null;
    }

    /**
     * The upper quarter of a skin, where the head and its hat are, as bare points: for heads that lie in a bag. They say themselves which skin they
     * have; an old one only whose it is, and that is asked only for somebody this server knows.
     *
     * @return string|null 64 by 16 points of four bytes
     */
    public static function head(string $skin): ?string
    {
        if (preg_match('/^[0-9a-f]{20,80}$/D', $skin) !== 1 || ! Rules::get('mojang')) {
            return null;
        }
        $key = "players:mojang:head:$skin";
        $known = Cache::get($key);
        if ($known === null) {
            try {
                $bytes = self::texture("https://textures.minecraft.net/texture/$skin");
            } catch (Throwable) {
                return null;
            }
            $picture = $bytes === null ? null : Png::read($bytes, 64);
            $known = $picture !== null && $picture[0] === 64 && in_array($picture[1], [32, 64], true) ? base64_encode(substr($picture[2], 0, 64 * 16 * 4)) : false;
            Cache::put($key, $known, $known === false ? 3600 : 604_800);
        }

        return $known ?: null;
    }

    /** Which skin somebody has: the last part of its address. */
    public static function wears(string $id): ?string
    {
        if (! Names::atMojang($id)) {
            return null;
        }
        $key = "players:mojang:wears:$id";
        $known = Cache::get($key);
        if ($known === null) {
            try {
                $answer = self::get(self::PROFILE.str_replace('-', '', $id));
            } catch (Throwable) {
                return null;
            }
            $known = false;
            foreach (is_array($answer['properties'] ?? null) ? $answer['properties'] : [] as $one) {
                $url = ($one['name'] ?? '') === 'textures' ? json_decode((string) base64_decode((string) ($one['value'] ?? '')), true)['textures']['SKIN']['url'] ?? null : null;
                $known = is_string($url) && preg_match('#/texture/([0-9a-f]{20,80})$#D', $url, $part) === 1 ? $part[1] : $known;
            }
            Cache::put($key, $known, 86_400);
        }

        return $known ?: null;
    }

    /**
     * The whole skin, for the figure on somebody's page.
     *
     * @return array{skin: string, slim: bool}|null null: none, or not now
     */
    public static function skin(string $id): ?array
    {
        if (! Names::atMojang($id)) {
            return null;
        }
        $known = Cache::get("players:mojang:skin:$id");
        if ($known !== null) {
            return $known ?: null;
        }
        try {
            $answer = self::get(self::PROFILE.str_replace('-', '', $id));
            $found = null;
            foreach (is_array($answer['properties'] ?? null) ? $answer['properties'] : [] as $one) {
                if (($one['name'] ?? '') === 'textures') {
                    $skin = json_decode((string) base64_decode((string) ($one['value'] ?? '')), true)['textures']['SKIN'] ?? null;
                    $bytes = is_string($skin['url'] ?? null) ? self::texture($skin['url']) : null;
                    $picture = $bytes === null ? null : self::whole($bytes);
                    $found = $picture === null ? null : ['skin' => $picture, 'slim' => ($skin['metadata']['model'] ?? '') === 'slim'];
                }
            }
            Cache::put("players:mojang:skin:$id", $found ?? false, $found === null ? 3600 : 86_400);

            return $found;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Drawn anew, so that only a picture goes to the browser, and always 64 by 64: a skin from before 2014 has one arm and one leg, and the game
     * draws the other ones as in a mirror.
     */
    public static function whole(string $png): ?string
    {
        $size = @getimagesizefromstring($png);
        if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] !== 64 || ! in_array($size[1], [32, 64], true)) {
            return null;
        }
        $skin = @imagecreatefromstring($png);
        if ($skin === false) {
            return null;
        }
        imagepalettetotruecolor($skin);
        $whole = imagecreatetruecolor(64, 64);
        imagealphablending($whole, false);
        imagesavealpha($whole, true);
        imagefill($whole, 0, 0, (int) imagecolorallocatealpha($whole, 0, 0, 0, 127));
        $old = $size[1] === 32;
        // Without any transparency the field of the hat is only filled in.
        $filled = $old;
        for ($n = 0; $n < 64 && $filled; $n++) {
            $filled = (imagecolorat($skin, 40 + $n % 8, 8 + intdiv($n, 8)) >> 24 & 127) === 0;
        }
        for ($y = 0; $y < $size[1]; $y++) {
            for ($x = 0; $x < 64; $x++) {
                $filled && $y < 16 && $x >= 32 || imagesetpixel($whole, $x, $y, (int) imagecolorat($skin, $x, $y));
            }
        }
        if ($old) {
            foreach ([[0, 16, 48], [40, 32, 48]] as [$from, $left, $top]) {
                // Ends, then the four sides: what was outside becomes the inside.
                foreach ([[4, 0, 4, 4, 4], [8, 0, 4, 4, 8], [0, 4, 4, 12, 8], [4, 4, 4, 12, 4], [8, 4, 4, 12, 0], [12, 4, 4, 12, 12]] as [$x, $y, $wide, $high, $to]) {
                    for ($n = 0; $n < $wide * $high; $n++) {
                        [$at, $line] = [$n % $wide, intdiv($n, $wide)];
                        imagesetpixel($whole, $left + $to + $wide - 1 - $at, $top + $y + $line, (int) imagecolorat($skin, $from + $x + $at, 16 + $y + $line));
                    }
                }
            }
        }
        ob_start();
        imagepng($whole, null, 9);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Eight by eight points: the face, and over it the hat. */
    public static function cut(string $png): ?string
    {
        $size = @getimagesizefromstring($png);
        if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] !== 64 || ! in_array($size[1], [32, 64], true)) {
            return null;
        }
        $skin = @imagecreatefromstring($png);
        if ($skin === false) {
            return null;
        }
        imagepalettetotruecolor($skin);
        $face = imagecreatetruecolor(8, 8);
        imagecopy($face, $skin, 0, 0, 8, 8, 8, 8);
        // Old skins without transparency have a filled field where a hat would be. The game does not draw it.
        $clear = $size[1] === 64;
        for ($n = 0; $n < 64 && ! $clear; $n++) {
            $clear = (imagecolorat($skin, 40 + $n % 8, 8 + intdiv($n, 8)) >> 24 & 127) > 0;
        }
        if ($clear) {
            imagealphablending($face, true);
            imagecopy($face, $skin, 0, 0, 40, 8, 8, 8);
        }
        ob_start();
        imagepng($face, null, 9);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** @return array<mixed>|null null: nobody */
    private static function get(string $url): ?array
    {
        if (! Rules::get('mojang')) {
            throw new Refused('mojang_off');
        }
        if (! self::free()) {
            throw new Refused('mojang_busy', 503);
        }
        try {
            $answer = Outside::to($url, 5)->acceptJson()->get($url);
        } catch (Throwable) {
            throw new Refused('mojang_away', 503);
        }
        if ($answer->status() === 429) {
            Cache::put('players:mojang:wait', true, 60);
        }
        if (in_array($answer->status(), [204, 404], true)) {
            return null;
        }

        return $answer->ok() && strlen($answer->body()) < 65_536 && is_array($answer->json()) ? $answer->json() : throw new Refused('mojang_away', 503);
    }

    private static function free(): bool
    {
        return ! Cache::has('players:mojang:wait') && RateLimiter::attempt('players:mojang', 60, fn (): bool => true, 60) !== false;
    }
}
