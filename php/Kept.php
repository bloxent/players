<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use RuntimeException;

/**
 * Lets somebody begin anew: what the world holds about them is moved, not deleted, into a folder of its own on the server, and can be put back.
 * Only the game's own files: what plugins, mods and maps know about somebody stays.
 */
final class Kept
{
    /** What can be put away, and the files it is made of: folder, end of the name. */
    public const array PARTS = ['body' => ['data', '.dat'], 'statistics' => ['stats', '.json'], 'advancements' => ['advancements', '.json']];

    private const string FOLDER = '/.byp-players';

    /** So many copies of a person are listed. */
    private const int MOST = 30;

    private readonly Files $files;

    public function __construct(private readonly Server $server, private readonly Game $game, private readonly string $id, private readonly ?string $name)
    {
        // It becomes part of a path.
        Names::isId($id) || throw new Refused('id_unknown');
        $this->files = new Files($server);
    }

    /**
     * @param  list<string>  $parts
     * @return bool whether they stayed away all the time
     */
    public function wipe(array $parts): bool
    {
        return $this->alone(function (Away $away) use ($parts): void {
            $from = $this->there($parts);
            if ($from === []) {
                throw new Refused('nothing_there', 404);
            }
            $away->sure();
            $this->move($from, $parts);
        });
    }

    /** What is there by now is put away first, so that putting back loses nothing either. */
    public function back(string $copy): bool
    {
        return $this->alone(function (Away $away) use ($copy): void {
            $folder = $this->folder($copy);
            $files = $this->about($folder)['files'];
            if ($files === []) {
                throw new Refused('gone', 404);
            }
            $parts = array_values(array_filter(array_keys(self::PARTS), fn (string $part): bool => array_any($files, fn (string $to): bool => $this->part($to) === $part)));
            $away->sure();
            $now = $this->there($parts);
            $now === [] || $this->move($now, $parts);
            $this->rename(array_map(fn (string $name, string $to): array => ["$folder/$name", $to], array_keys($files), array_values($files)));
            rescue(fn () => Daemon::server($this->server)->files()->deleteFiles('/', [ltrim($folder, '/')]), report: false);
        });
    }

    public function forget(string $copy): void
    {
        $folder = $this->folder($copy);
        isset(($this->files->in(self::FOLDER."/$this->id") ?? [])[$copy]) || throw new Refused('gone', 404);
        Daemon::server($this->server)->files()->deleteFiles('/', [ltrim($folder, '/')]);
    }

    /** @return list<array{id: string, at: int, parts: list<string>, world: string}> the newest first */
    public function all(): array
    {
        $names = array_filter(array_map(strval(...), array_keys(array_filter($this->files->in(self::FOLDER."/$this->id") ?? [], fn (array $one): bool => $one['folder']))), self::good(...));
        rsort($names);
        $all = [];
        foreach (array_slice($names, 0, self::MOST) as $name) {
            try {
                $about = $this->about($this->folder($name));
            } catch (DaemonConnectionException $problem) {
                throw $problem;
            } catch (RuntimeException) {
                continue;
            }
            if ($about['files'] !== []) {
                $all[] = ['id' => $name, 'at' => (int) strtotime(substr($name, 0, 8).' '.substr($name, 9, 6).' UTC'), 'parts' => array_values(array_unique(array_filter(array_map($this->part(...), array_values($about['files']))))), 'world' => $about['world']];
            }
        }

        return $all;
    }

    /** @param  \Closure(Away): void  $work */
    private function alone(\Closure $work): bool
    {
        return Cache::lock("players:{$this->server->uuid}:write", 90)->block(15, function () use ($work): bool {
            $away = new Away($this->server, $this->game, $this->id, $this->name);
            $work($away);
            $this->files->forget();

            return $away->still();
        });
    }

    /**
     * @param  list<string>  $parts
     * @return list<string> the files that are there now
     */
    private function there(array $parts): array
    {
        $this->files->forget();
        $found = [];
        foreach ($parts as $part) {
            [$what, $end] = self::PARTS[$part] ?? throw new Refused('input', 422);
            foreach ($this->game->folders($what) as $folder) {
                $all = $this->files->in($folder) ?? throw new Refused('large', 422, basename($folder));
                foreach ([$end, ...($part === 'body' ? ['.dat_old'] : [])] as $tail) {
                    isset($all["$this->id$tail"]) && $found[] = "$folder/$this->id$tail";
                }
            }
        }

        return $found;
    }

    /** @param  list<string>  $from @param  list<string>  $parts */
    private function move(array $from, array $parts): void
    {
        $folder = self::FOLDER."/$this->id/".gmdate('Ymd-His').'-'.bin2hex(random_bytes(2));
        $files = [];
        foreach ($from as $n => $path) {
            $files["$n-".basename(dirname($path)).'-'.basename($path)] = $path;
        }
        // First what belongs where, then the files: a copy nobody can put back must not come into being.
        $note = json_encode(['id' => $this->id, 'name' => $this->name, 'world' => ltrim($this->game->world(), '/'), 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $write = Daemon::server($this->server)->files();
        try {
            $write->createDirectory(basename($folder), dirname($folder));
            $write->putContent("$folder/about.json", $note);
        } catch (DaemonConnectionException) {
            // Whether it is there is seen below. A full disk answers like any other fault.
        }
        $this->files->forget();
        $this->files->read("$folder/about.json", 100_000) === $note || throw new Refused('not_written', 502, 'about.json');
        $this->rename(array_map(fn (string $name, string $path): array => [$path, "$folder/$name"], array_keys($files), array_values($files)));
    }

    /**
     * All of them or none: whatever moved goes back when one did not.
     *
     * @param  list<array{string, string}>  $pairs
     */
    private function rename(array $pairs): void
    {
        $write = Daemon::server($this->server)->files();
        $form = fn (array $pairs, bool $back): array => array_map(fn (array $one): array => ['from' => ltrim($one[$back ? 1 : 0], '/'), 'to' => ltrim($one[$back ? 0 : 1], '/')], $pairs);
        try {
            $write->renameFiles('/', $form($pairs, false));
        } catch (DaemonConnectionException $problem) {
            // Looked at below, too.
        }
        $this->files->forget();
        $moved = array_values(array_filter($pairs, fn (array $one): bool => isset(($this->files->in(dirname($one[1])) ?? [])[basename($one[1])])));
        if (count($moved) !== count($pairs)) {
            $moved === [] || rescue(fn () => $write->renameFiles('/', $form($moved, true)));
            throw $problem ?? new Refused('not_written', 502, basename($pairs[0][0]));
        }
    }

    /** The note lies on the server, where others can write too: only files of this person in the places the game has for them count. @return array{world: string, files: array<string, string>} */
    private function about(string $folder): array
    {
        $note = json_decode((string) $this->files->read("$folder/about.json", 100_000), true, 8);
        $there = $this->files->in($folder) ?? [];
        $files = [];
        foreach (is_array($note['files'] ?? null) ? array_slice($note['files'], 0, 12, true) : [] as $name => $to) {
            if (is_string($name) && preg_match('/^\d-[\w.-]+$/D', $name) === 1 && isset($there[$name]) && is_string($to) && $this->part($to) !== null) {
                $files[$name] = $to;
            }
        }

        return ['world' => is_string($note['world'] ?? null) ? mb_substr($note['world'], 0, 100) : '', 'files' => $files];
    }

    private function part(string $path): ?string
    {
        if (preg_match('#^/[^\0\r\n]{1,300}/(playerdata|players/data|stats|players/stats|advancements|players/advancements)/([^/]+)$#D', $path, $piece) !== 1 || in_array('..', explode('/', $path), true)) {
            return null;
        }
        $part = str_contains($piece[1], 'data') ? 'body' : (str_contains($piece[1], 'stats') ? 'statistics' : 'advancements');

        return in_array($piece[2], ["$this->id".self::PARTS[$part][1], ...($part === 'body' ? ["$this->id.dat_old"] : [])], true) ? $part : null;
    }

    private static function good(string $copy): bool
    {
        return preg_match('/^\d{8}-\d{6}-[0-9a-f]{4}$/D', $copy) === 1;
    }

    private function folder(string $copy): string
    {
        return self::good($copy) ? self::FOLDER."/$this->id/$copy" : throw new Refused('gone', 404);
    }
}
