<?php

declare(strict_types=1);

namespace Players;

use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/**
 * The files of a person belong to the server while they are on: it holds them in memory and writes over whatever was changed. So they are only touched
 * while the server is off, or while it says for certain that the person is not there. It is asked again afterwards, because somebody can come at any moment.
 */
final class Away
{
    public function __construct(private readonly Server $server, private readonly Game $game, private readonly ?string $id, private readonly ?string $name) {}

    /** Refuses when the person is on, or when nobody can say whether they are. */
    public function sure(): void
    {
        match ($this->state()) {
            'offline' => null,
            'running' => $this->there() && throw new Refused('is_on'),
            default => throw new Refused('between'),
        };
    }

    /** Whether they stayed away while their files were changed. False also when nobody can say it any more. */
    public function still(): bool
    {
        try {
            $state = $this->state();

            return $state === 'offline' || $state === 'running' && ! $this->there();
        } catch (Refused) {
            return false;
        }
    }

    private function there(): bool
    {
        Online::forget($this->server);
        $online = Online::of($this->server, $this->game, 'running');
        foreach ($online['people'] as $one) {
            if ($one['id'] !== null && $one['id'] === $this->id || $this->name !== null && strcasecmp($one['name'], $this->name) === 0) {
                return true;
            }
        }
        // A list that lacks names cannot say that somebody is missing. Neither can one without a name to look for.
        if ($online['count'] > 0 && (! $online['whole'] || $this->name === null)) {
            throw new Refused('who_on');
        }

        return false;
    }

    private function state(): string
    {
        return Daemon::server($this->server)->details()['state'] ?? 'offline';
    }
}
