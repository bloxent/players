<?php

declare(strict_types=1);

namespace Players\Pictures;

use Illuminate\Support\Facades\Cache;
use Players\Files;
use Players\Game;
use Players\Outside;
use Players\Refused;
use Players\Rules;
use Pterodactyl\Models\Server;
use RuntimeException;
use Throwable;

/**
 * The pictures of the game. They belong to Mojang, so none comes with this extension: the panel takes them from the game's own file, which Mojang
 * hands out to everybody, once for each version its servers run, and only for servers whose owner accepted Mojang's terms. Kept is what is
 * needed to draw (some 400 KB for a version), never the file itself (some 30 MB).
 */
final class Store
{
    private const string LIST = 'https://piston-meta.mojang.com/mc/game/version_manifest_v2.json';

    /** Where each kind of answer may come from, and nowhere else. */
    private const array META = ['piston-meta.mojang.com', 'launchermeta.mojang.com'];

    private const array DATA = ['piston-data.mojang.com', 'launcher.mojang.com'];

    /** The largest file of the game so far has 40 MB. */
    private const int MOST = 120_000_000;

    /** A version nobody looked at for so long is thrown away. */
    private const int DAYS = 30;

    /** What the browser is told: is there something to draw with, will there be, or why not. @return array{state: string, why?: string, version?: string, format?: int} */
    public static function state(Server $server, Game $game): array
    {
        if (! Rules::get('pictures')) {
            return ['state' => 'off', 'why' => 'switched'];
        }
        if ($game->kind === null || ! self::agreed($server, $game)) {
            return ['state' => 'off', 'why' => 'eula'];
        }
        $wish = self::wish($server, $game);
        $version = self::version($wish);
        if ($version !== null && is_file($file = self::file($version))) {
            // Looked at today: not thrown away for another month.
            filemtime($file) < time() - 86_400 && @touch($file);

            return ['state' => 'ready', 'version' => $version, 'format' => Jar::FORMAT];
        }
        $stop = Cache::get(self::stop($wish));
        if (is_string($stop)) {
            return ['state' => 'off', 'why' => $stop];
        }
        Fetch::soon($wish);

        return ['state' => 'waiting'];
    }

    /** The pack of a version, for a server that runs it. */
    public static function pack(Server $server, Game $game, string $version): ?string
    {
        $state = self::state($server, $game);

        return ($state['version'] ?? null) === $version ? self::file($version) : null;
    }

    /** The version of the server by its name. Empty: the newest one, for Bedrock and where the world does not say it. */
    private static function wish(Server $server, Game $game): string
    {
        $name = $game->bedrock() ? '' : ($game->start($server)['name'] ?? '');

        return preg_match('/^\d[\w.-]{0,40}$/D', $name) === 1 ? $name : '';
    }

    /** Mojang's terms: on a Java server a file says it. A Bedrock server writes no such file; there it has to have started once. */
    private static function agreed(Server $server, Game $game): bool
    {
        $key = "players:$server->uuid:eula";
        $known = Cache::get($key);
        if ($known === null) {
            try {
                $files = new Files($server);
                $known = $game->bedrock() ? ($files->in('/worlds') ?? []) !== [] : preg_match('/^\s*eula\s*[=:]\s*true\s*$/mi', (string) $files->read('/eula.txt', 10_000)) === 1;
            } catch (Refused) {
                $known = false;
            }
            Cache::put($key, $known, $known ? 3600 : 30);
        }

        return $known;
    }

    /** Takes what is missing. For the queue; so long as $until has not come, and what is not done then goes on the next time. */
    public static function fetch(string $wish, float $until): void
    {
        if (! Rules::get('pictures') || Cache::has(self::stop($wish))) {
            return;
        }
        // A worker can wait for the same thing as another one: whoever comes second finds it done.
        $lock = Cache::lock('players:pictures', 100);
        if (! $lock->get()) {
            return;
        }
        try {
            $version = self::version($wish);
            if ($version === null || ! is_file(self::file($version))) {
                self::take($wish, $until);
            }
        } catch (Trouble $trouble) {
            Cache::put(self::stop($wish), $trouble->getMessage(), $trouble->getMessage() === 'away' ? 600 : 21_600);
        } catch (Throwable $problem) {
            report($problem);
            Cache::put(self::stop($wish), 'broken', 21_600);
        } finally {
            $lock->release();
        }
    }

    private static function take(string $wish, float $until): void
    {
        $folder = self::folder();
        if (! is_dir($folder) && ! @mkdir($folder, 0o755, true) && ! is_dir($folder)) {
            throw new Trouble('room');
        }
        $list = self::list(true);
        $version = isset($list['of'][$wish]) ? $wish : $list['release'];
        if (is_file(self::file($version))) {
            return;
        }
        [$url, $sum] = $list['of'][$version] ?? throw new Trouble('broken');
        $about = self::text($url, self::META, 8_000_000);
        if (! hash_equals($sum, sha1($about))) {
            throw new Trouble('broken');
        }
        $client = json_decode($about, true)['downloads']['client'] ?? [];
        [$url, $sum, $size] = [$client['url'] ?? null, $client['sha1'] ?? null, $client['size'] ?? null];
        if (! is_string($url) || ! is_string($sum) || preg_match('/^[0-9a-f]{40}$/D', $sum) !== 1 || ! is_int($size) || $size < 1 || $size > self::MOST) {
            throw new Trouble('broken');
        }
        // The name says what is in it: half a file of another version is never gone on with.
        $jar = "$folder/$sum.part";
        if (! self::download($url, $jar, $size, $until)) {
            return;
        }
        try {
            if (sha1_file($jar) !== $sum) {
                throw new Trouble('broken');
            }
            try {
                $pack = Jar::gather($jar, $version);
            } catch (RuntimeException) {
                throw new Trouble('broken');
            }
        } finally {
            @unlink($jar);
        }
        self::write(self::file($version), $pack);
    }

    /** Whether the file is whole now. What came so far stays: a slow line gets it in several goes. */
    private static function download(string $url, string $file, int $size, float $until): bool
    {
        $url = self::own($url, self::DATA);
        clearstatcache(true, $file);
        $have = is_file($file) ? (int) filesize($file) : 0;
        if ($have > $size) {
            unlink($file);
            $have = 0;
        }
        if ($have === $size) {
            return true;
        }
        $to = @fopen($file, 'cb') ?: throw new Trouble('room');
        try {
            fseek($to, $have);
            $left = (int) floor($until - microtime(true));
            if ($left < 3) {
                return false;
            }
            $ask = Outside::to($url, $left)->withOptions([
                'sink' => $to,
                'on_headers' => function ($answer) use ($to, $have): void {
                    if ($answer->getStatusCode() === 206 && str_starts_with($answer->getHeaderLine('Content-Range'), "bytes $have-")) {
                        return;
                    }
                    // Whole after all, or a fault: from the beginning.
                    ftruncate($to, 0);
                    rewind($to);
                    if ($answer->getStatusCode() !== 200) {
                        throw new RuntimeException('Not the file.');
                    }
                },
            ] + self::upTo($size, $over));
            try {
                $answer = ($have > 0 ? $ask->withHeaders(['Range' => "bytes=$have-"]) : $ask)->get($url);
                $good = $answer->ok() || $answer->status() === 206;
            } catch (Throwable) {
                $good = false;
            }
        } finally {
            is_resource($to) && fclose($to);
        }
        clearstatcache(true, $file);
        $now = (int) @filesize($file);
        if ($now === $size) {
            return true;
        }
        if ($over || $now > $size || $good) {
            @unlink($file);
            throw new Trouble('broken');
        }
        if ($now > $have) {
            return false;
        }
        throw new Trouble('away');
    }

    /** @return array{release: string, of: array<string, array{string, string}>} every version with its address and sum */
    private static function list(bool $ask): ?array
    {
        $file = self::folder().'/versions.json';
        $known = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        $known = is_string($known['release'] ?? null) && is_array($known['of'] ?? null) ? $known : null;
        if (! $ask || ($known !== null && filemtime($file) > time() - 3600)) {
            return $known;
        }
        $said = json_decode(self::text(self::LIST, self::META, 8_000_000), true);
        $of = [];
        foreach (is_array($said['versions'] ?? null) ? $said['versions'] : [] as $one) {
            [$id, $url, $sum] = [$one['id'] ?? null, $one['url'] ?? null, $one['sha1'] ?? null];
            if (is_string($id) && is_string($url) && is_string($sum) && preg_match('/^\d[\w.-]{0,40}$/D', $id) === 1 && preg_match('/^[0-9a-f]{40}$/D', $sum) === 1) {
                $of[$id] = [$url, $sum];
            }
        }
        $release = $said['latest']['release'] ?? null;
        if (! is_string($release) || ! isset($of[$release])) {
            throw new Trouble('broken');
        }
        self::write($file, (string) json_encode($new = ['release' => $release, 'of' => $of]));

        return $new;
    }

    private static function text(string $url, array $hosts, int $most): string
    {
        try {
            $answer = Outside::to(self::own($url, $hosts), 15)->withOptions(self::upTo($most))->get($url);
        } catch (Trouble $trouble) {
            throw $trouble;
        } catch (Throwable) {
            throw new Trouble('away');
        }
        $body = $answer->ok() ? $answer->body() : throw new Trouble('away');

        return strlen($body) <= $most ? $body : throw new Trouble('broken');
    }

    /** @param  list<string>  $hosts */
    private static function own(string $url, array $hosts): string
    {
        return preg_match('#^https://([a-z.-]+)/[\w./%-]+$#D', $url, $part) === 1 && in_array($part[1], $hosts, true) ? $url : throw new Trouble('broken');
    }

    /** Never more than was said, whoever answers. $over says afterwards whether somebody tried. @return array<string, mixed> */
    private static function upTo(int $most, ?bool &$over = null): array
    {
        $over = false;

        return ['curl' => [CURLOPT_NOPROGRESS => false, CURLOPT_XFERINFOFUNCTION => function ($line, int $all, int $now) use ($most, &$over): int {
            $over = $over || max($all, $now) > $most;

            return $over ? 1 : 0;
        }]];
    }

    /** Whole or not at all. */
    private static function write(string $file, string $what): void
    {
        $new = $file.'.'.bin2hex(random_bytes(6)).'.new';
        if (@file_put_contents($new, $what) !== strlen($what) || ! @rename($new, $file)) {
            @unlink($new);
            throw new Trouble('room');
        }
    }

    /** The version that is drawn with for a wish. Null: not known yet. */
    private static function version(string $wish): ?string
    {
        if ($wish !== '' && is_file(self::file($wish))) {
            return $wish;
        }
        $list = self::list(false);
        if ($list === null || isset($list['of'][$wish])) {
            return $list === null ? null : $wish;
        }

        // A version that came out since the list was read; or none of Mojang's, and then the newest one is drawn with.
        return $wish !== '' && filemtime(self::folder().'/versions.json') < time() - 86_400 ? null : $list['release'];
    }

    private static function stop(string $wish): string
    {
        return "players:pictures:stop:$wish";
    }

    private static function file(string $version): string
    {
        return self::folder()."/$version.".Jar::FORMAT.'.gz';
    }

    public static function folder(): string
    {
        return storage_path('app/players-pictures');
    }

    /** Once a day: what nobody uses any more goes, and all of it when the owner switched it off. */
    public static function tidy(): void
    {
        $on = Rules::get('pictures');
        foreach (glob(self::folder().'/*') ?: [] as $file) {
            $days = (time() - (int) @filemtime($file)) / 86_400;
            $old = match (true) {
                str_ends_with($file, '.part'), str_ends_with($file, '.new') => $days > 1,
                str_ends_with($file, '.'.Jar::FORMAT.'.gz') => $days > self::DAYS,
                // For Bedrock this says which version is the newest: it is asked again now and then.
                str_ends_with($file, '/versions.json') => $days > 7,
                default => true,
            };
            ($old || ! $on) && @unlink($file);
        }
    }
}
