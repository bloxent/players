<?php

declare(strict_types=1);

namespace Players;

/** Builds the one line that goes to the console. Every part of it is checked here, whoever asked before. */
final class Commands
{
    public const array MODES = ['survival', 'creative', 'adventure', 'spectator'];

    /**
     * @param  bool  $modern  Java 1.13 or newer, where effects and worlds are written differently
     * @param  int  $version  the game's own number for its version, for what came later
     * @param  bool  $plugins  a server with plugins: they may take over a name such as "experience", so the game's own command is asked for
     */
    public function __construct(private readonly bool $bedrock, private readonly bool $modern = true, private readonly int $version = 0, private readonly bool $plugins = false) {}

    /** @param  array<string, mixed>  $with */
    public function line(string $action, string $name = '', array $with = []): string
    {
        $who = in_array($action, ['whitelist', 'save', 'pardon-ip'], true) || $action === 'ban-ip' && isset($with['ip']) ? '' : $this->name($name);
        $reason = fn (): string => ($text = self::plain((string) ($with['text'] ?? ''))) === '' ? '' : " $text";
        $list = $this->bedrock ? 'allowlist' : 'whitelist';

        return match ($action) {
            'message' => "tellraw $who ".$this->text((string) ($with['text'] ?? '')),
            'kick' => "kick $who".$reason(),
            'ban' => $this->java("ban $who".$reason()),
            'unban' => $this->java("pardon $who"),
            'allow' => "$list add $who",
            'disallow' => "$list remove $who",
            'whitelist' => $this->java('whitelist '.(($with['on'] ?? false) === true ? 'on' : 'off')),
            'op' => "op $who",
            'deop' => "deop $who",
            'mode' => $this->own('gamemode '.(in_array($with['mode'] ?? null, self::MODES, true) ? $with['mode'] : throw new Refused('input', 422))." $who"),
            'to' => $this->own("tp $who ".$this->name((string) ($with['other'] ?? ''))),
            'spawn' => $this->java($this->spawn($who, (array) ($with['spawn'] ?? []))),
            'heal' => $this->effect($who, 'instant_health', 10),
            'feed' => $this->effect($who, 'saturation', 19),
            'give' => $this->own("give $who ".self::item($with['item'] ?? null).' '.max(1, min(6400, (int) ($with['count'] ?? 1)))),
            // The command of EssentialsX leaves what somebody wears.
            'clear' => $this->own("clear $who"),
            'place' => $this->place($who, $with),
            'damage' => $this->damage($who, (int) ($with['amount'] ?? 0)),
            'starve' => $this->effect($who, 'hunger', 255, 8),
            'kill' => $this->own("kill $who"),
            'xp' => $this->experience($who, (int) ($with['amount'] ?? 0), $with['unit'] ?? null),
            'protect' => $this->protect($who, ($with['on'] ?? false) === true),
            'fly' => $this->java("fly $who ".(($with['on'] ?? false) === true ? 'on' : 'off')),
            'save' => $this->java($this->own('save-all')),
            'effect' => $this->anyEffect($who, $with),
            'cure' => $this->cure($who, $with['effect'] ?? null),
            'grant', 'revoke' => $this->advancement($action, $who, $with['advancement'] ?? null),
            // The game's own command: a plugin's may want more rights or other words.
            'ban-ip' => $this->java($this->own('ban-ip '.(isset($with['ip']) ? self::address($with['ip']) : $who).$reason())),
            'pardon-ip' => $this->java($this->own('pardon-ip '.self::address($with['ip'] ?? null))),
            default => throw new Refused('input', 422),
        };
    }

    public static function item(mixed $item): string
    {
        return is_string($item) && strlen($item) <= 120 && preg_match('/^(?:[a-z0-9_.-]+:)?[a-z0-9_.\/-]+$/D', $item) === 1 ? $item : throw new Refused('item', 422);
    }

    /** Four numbers. The game cuts an address at its first colon, so a ban of the longer kind (IPv6) would stand in the list and stop nobody. */
    public static function address(mixed $ip): string
    {
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $ip : throw new Refused('address', 422);
    }

    /** The id of an effect or an advancement, with where it is from. */
    public static function thing(mixed $id, string $problem): string
    {
        if (! is_string($id) || strlen($id) > 200 || str_contains($id, '..') || preg_match('/^(?:[a-z0-9_.-]+:)?[a-z0-9_.\/-]+$/D', $id) !== 1) {
            throw new Refused($problem, 422);
        }

        return str_contains($id, ':') ? $id : "minecraft:$id";
    }

    /** @param  array<string, mixed>  $with  level from 1, as the game shows it; seconds 0: without an end */
    private function anyEffect(string $who, array $with): string
    {
        $id = self::thing($with['effect'] ?? null, 'effect');
        $level = (int) ($with['level'] ?? 1);
        $seconds = (int) ($with['seconds'] ?? 30);
        if ($level < 1 || $level > 256 || $seconds < 0 || $seconds > 1_000_000) {
            throw new Refused('input', 422);
        }
        $time = $seconds > 0 ? $seconds : (! $this->bedrock && $this->version >= 3337 ? 'infinite' : 1_000_000);
        $hide = ($with['on'] ?? true) === false ? 'true' : 'false';
        $rest = "$time ".($level - 1)." $hide";

        return $this->own(match (true) {
            $this->bedrock => "effect $who ".str_replace('minecraft:', '', $id)." $rest",
            $this->modern => "effect give $who $id $rest",
            default => "effect $who $id $rest",
        });
    }

    /** '*' takes every effect away. */
    private function cure(string $who, mixed $effect): string
    {
        $id = $effect === '*' ? null : self::thing($effect, 'effect');

        return $this->own(match (true) {
            $id === null => $this->modern && ! $this->bedrock ? "effect clear $who" : "effect $who clear",
            $this->bedrock => "effect $who ".str_replace('minecraft:', '', $id).' 0 0 true',
            $this->modern => "effect clear $who $id",
            default => "effect $who $id 0",
        });
    }

    /** '*' is all of them. Known since 1.12. */
    private function advancement(string $action, string $who, mixed $id): string
    {
        if ($this->version > 0 && $this->version < 1139 || ! $this->modern && $this->version === 0) {
            throw new Refused('version_old', 422);
        }

        return $this->java($this->own("advancement $action $who ".($id === '*' ? 'everything' : 'only '.self::thing($id, 'advancement'))));
    }

    private function name(string $name): string
    {
        if (! Names::fits($name, $this->bedrock)) {
            throw new Refused('name', 422);
        }

        return $this->bedrock ? "\"$name\"" : $name;
    }

    /** The game reads @a and the like in a reason as "everybody". A wide @ looks the same and is only a sign. */
    private static function plain(string $text): string
    {
        return str_replace('@', '＠', Names::line($text));
    }

    private function text(string $text): string
    {
        $text = Names::line($text);
        if ($text === '') {
            throw new Refused('text', 422);
        }

        return json_encode($this->bedrock ? ['rawtext' => [['text' => $text]]] : ['text' => $text], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function effect(string $who, string $effect, int $strength, int|string $seconds = 1): string
    {
        return $this->own($this->bedrock || ! $this->modern ? "effect $who $effect $seconds $strength true" : "effect give $who minecraft:$effect $seconds $strength true");
    }

    /** The game's own command, also where a plugin has one of the same name. */
    public function own(string $line): string
    {
        return $this->plugins ? "minecraft:$line" : $line;
    }

    /** Whether the game has the command "damage" (1.19.4). Before, only the effect with its fixed steps. */
    public static function hurts(int $version): bool
    {
        return $version >= 3337;
    }

    private function damage(string $who, int $amount): string
    {
        if ($this->bedrock || self::hurts($this->version)) {
            return $amount >= 1 && $amount <= 1000 ? $this->own("damage $who $amount") : throw new Refused('input', 422);
        }
        // 6, 12 or 24 points: the effect knows nothing in between.
        $strength = array_search($amount, [6, 12, 24], true);

        return $strength === false ? throw new Refused('input', 422) : $this->effect($who, 'instant_damage', $strength);
    }

    private function experience(string $who, int $amount, mixed $unit): string
    {
        if ($amount === 0 || abs($amount) > 100_000 || ! in_array($unit, ['levels', 'points'], true)) {
            throw new Refused('input', 422);
        }
        if (! $this->bedrock && $this->modern) {
            return $this->own("experience add $who $amount $unit");
        }
        if ($unit === 'points' && $amount < 0) {
            throw new Refused('xp_points', 422);
        }

        return $this->own('xp '.$amount.($unit === 'levels' ? 'L' : '')." $who");
    }

    /** Resistance of the fifth level takes away all damage it applies to. It has no end since 1.19.4, before that a very late one. */
    private function protect(string $who, bool $on): string
    {
        if ($this->bedrock || ! $this->modern) {
            return $on ? $this->effect($who, 'resistance', 4, 1_000_000) : ($this->bedrock ? "effect $who resistance 0 0 true" : $this->own("effect $who resistance 0"));
        }

        return $on ? $this->effect($who, 'resistance', 4, $this->version >= 3337 ? 'infinite' : 1_000_000) : $this->own("effect clear $who minecraft:resistance");
    }

    /** @param  array<string, mixed>  $with */
    private function place(string $who, array $with): string
    {
        $to = [];
        foreach (['x', 'y', 'z'] as $axis) {
            $value = $with[$axis] ?? null;
            if (! is_numeric($value) || abs((float) $value) > 30_000_000) {
                throw new Refused('place', 422);
            }
            // Never as 1.0E+7. A whole number stays one: the game then takes the middle of the block.
            $to[] = rtrim(rtrim(sprintf('%.2F', (float) $value), '0'), '.');
        }
        $to = implode(' ', array_map(fn (string $one): string => $one === '-0' ? '0' : $one, $to));
        $world = $with['world'] ?? null;
        if ($world === null) {
            return $this->own("tp $who $to");
        }
        if (! $this->bedrock && ! $this->modern) {
            throw new Refused('world_old', 422);
        }
        if (! is_string($world) || strlen($world) > 200 || preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $world) !== 1) {
            throw new Refused('place', 422);
        }
        if ($this->bedrock) {
            $world = ['minecraft:overworld' => 'overworld', 'minecraft:the_nether' => 'nether', 'minecraft:the_end' => 'the_end'][$world] ?? throw new Refused('place', 422);
        }

        return $this->own("execute in $world run ".$this->own("tp $who $to"));
    }

    /** @param  array<mixed>  $spawn */
    private function spawn(string $who, array $spawn): string
    {
        $pos = array_map(intval(...), array_values((array) ($spawn['pos'] ?? [])));
        $world = (string) ($spawn['world'] ?? 'minecraft:overworld');
        if (count($pos) !== 3 || preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $world) !== 1) {
            throw new Refused('spawn');
        }

        $line = $this->own("tp $who ".implode(' ', $pos));

        return $this->modern ? $this->own("execute in $world run $line") : $line;
    }

    private function java(string $line): string
    {
        return $this->bedrock ? throw new Refused('bedrock', 422) : $line;
    }
}
