<?php

declare(strict_types=1);

namespace Players\Pictures;

/** The points of a PNG, read with nothing but zlib: GD is not there in every panel. Four bytes for each point, line by line from the top. */
final class Png
{
    /** @return array{int, int, string}|null width, height, points; null when it is not a picture the game would have, or too large */
    public static function read(string $png, int $most = 512): ?array
    {
        if (! str_starts_with($png, "\x89PNG\r\n\x1a\n") || strlen($png) < 33) {
            return null;
        }
        ['w' => $w, 'h' => $h, 'depth' => $depth, 'kind' => $kind, 'lace' => $lace] = unpack('Nw/Nh/Cdepth/Ckind/C2x/Clace', $png, 16);
        $parts = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$kind] ?? 0;
        // The strips of moving pictures are high.
        if ($w < 1 || $h < 1 || $w > $most || $h > $most * 16 || $parts === 0 || $lace !== 0 || ! in_array($depth, $kind === 0 || $kind === 3 ? [1, 2, 4, 8] : [8], true)) {
            return null;
        }
        $packed = $colours = $clear = '';
        for ($at = 8; $at + 12 <= strlen($png); $at += 12 + $long) {
            $long = unpack('N', $png, $at)[1];
            $data = substr($png, $at + 8, $long);
            match (substr($png, $at + 4, 4)) {
                'IDAT' => $packed .= $data,
                'PLTE' => $colours = $data,
                'tRNS' => $clear = $data,
                default => null,
            };
        }
        $wide = intdiv($w * $parts * $depth + 7, 8);
        $raw = @gzuncompress($packed, ($wide + 1) * $h);
        if ($raw === false || strlen($raw) !== ($wide + 1) * $h) {
            return null;
        }
        $lines = self::plain($raw, $wide, $h, max(1, intdiv($parts * $depth, 8)));

        return $lines === null ? null : [$w, $h, self::points($lines, $w, $wide, $h, $depth, $kind, $colours, $clear)];
    }

    /** Each line is written as the difference to its neighbours. */
    private static function plain(string $raw, int $wide, int $h, int $step): ?string
    {
        $all = '';
        $above = array_fill(0, $wide, 0);
        for ($y = 0; $y < $h; $y++) {
            $way = ord($raw[$y * ($wide + 1)]);
            $line = array_values(unpack('C*', substr($raw, $y * ($wide + 1) + 1, $wide)));
            if ($way === 1) {
                for ($x = $step; $x < $wide; $x++) {
                    $line[$x] = $line[$x] + $line[$x - $step] & 255;
                }
            } elseif ($way === 2) {
                for ($x = 0; $x < $wide; $x++) {
                    $line[$x] = $line[$x] + $above[$x] & 255;
                }
            } elseif ($way === 3) {
                for ($x = 0; $x < $wide; $x++) {
                    $line[$x] = $line[$x] + ($above[$x] + ($line[$x - $step] ?? 0) >> 1) & 255;
                }
            } elseif ($way === 4) {
                for ($x = 0; $x < $wide; $x++) {
                    $a = $line[$x - $step] ?? 0;
                    $b = $above[$x];
                    $c = $above[$x - $step] ?? 0;
                    [$pa, $pb, $pc] = [abs($b - $c), abs($a - $c), abs($a + $b - 2 * $c)];
                    $line[$x] = $line[$x] + ($pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c)) & 255;
                }
            } elseif ($way !== 0) {
                return null;
            }
            $all .= pack('C*', ...$line);
            $above = $line;
        }

        return $all;
    }

    private static function points(string $lines, int $w, int $wide, int $h, int $depth, int $kind, string $colours, string $clear): string
    {
        if ($kind === 6) {
            return $lines;
        }
        $out = '';
        if ($kind === 2) {
            $gone = strlen($clear) === 6 ? $clear[1].$clear[3].$clear[5] : null;
            foreach (str_split($lines, 3) as $point) {
                $out .= $point.($point === $gone ? "\0" : "\xff");
            }

            return $out;
        }
        if ($kind === 4) {
            foreach (str_split($lines, 2) as $point) {
                $out .= $point[0].$point[0].$point;
            }

            return $out;
        }
        // One number for each point: a colour of the palette, or a grey.
        $table = [];
        for ($n = 0; $n < 1 << $depth; $n++) {
            $grey = chr(intdiv($n * 255, (1 << $depth) - 1));
            $table[] = $kind === 3 ? str_pad(substr($colours, $n * 3, 3), 3, "\0").($clear[$n] ?? "\xff") : $grey.$grey.$grey.(strlen($clear) === 2 && ord($clear[1]) === $n ? "\0" : "\xff");
        }
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $byte = ord($lines[$y * $wide + ($x * $depth >> 3)]);
                $out .= $table[$byte >> 8 - $depth - ($x * $depth & 7) & (1 << $depth) - 1];
            }
        }

        return $out;
    }
}
