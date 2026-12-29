<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Players\Others\Profiles;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;

/** The parts of the page that are only asked for when somebody looks at them. Nothing here changes anything. */
final class MoreController
{
    /** How many are on: a line above the console. */
    public function on(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        $found = Rules::get('strip') && $states->read($server)->state === 'running' ? Count::of($server) : null;

        return new JsonResponse(['on' => $found === null ? null : ['names' => array_slice($found['names'], 0, 12)] + $found]);
    }

    /** The same for a list of servers. Those of other people are left out without a word. */
    public function several(Request $request): JsonResponse
    {
        $asked = $request->validate(['servers' => 'required|array|min:1|max:100', 'servers.*' => 'required|uuid', 'roost' => 'nullable|boolean']);
        // Roost 2.5 and newer shows it itself, out of the same answers.
        if (! Rules::get('strip') || ($asked['roost'] ?? false) && class_exists(\Roost\Signs::class)) {
            return new JsonResponse(['on' => (object) []]);
        }

        return new JsonResponse(['on' => (object) Count::several($request->user(), array_values(array_unique($asked['servers'])))]);
    }

    public function regulars(Request $request, Server $server, ReadsServerState $states): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        $asked = $request->validate(['days' => ['nullable', Rule::in(['7', '30', '90'])]]);
        if (Profiles::of($server) !== null || Game::of($server)->kind !== 'java') {
            return new JsonResponse(['people' => [], 'found' => 0, 'from' => null, 'whole' => true, 'week' => null]);
        }
        $found = (new History($server))->regulars((int) ($asked['days'] ?? 30), $states->read($server)->state === 'running');

        return new JsonResponse(['people' => array_slice($found['people'], 0, 500), 'found' => count($found['people'])] + $found);
    }

    public function addresses(Request $request, Server $server): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server) && Rights::may($request->user(), $server, 'addresses') && in_array('ban-ip', Rights::open($server), true), 403);
        $asked = $request->validate(['search' => 'nullable|string|max:64', 'page' => 'nullable|integer|min:1|max:10000']);
        abort_if(Profiles::of($server) !== null || Game::of($server)->kind !== 'java', 404);

        return new JsonResponse(Addresses::of($server, trim((string) ($asked['search'] ?? '')), (int) ($asked['page'] ?? 1)));
    }

    public function advancements(Request $request, Server $server): JsonResponse
    {
        [$game, $person] = $this->person($request, $server);
        $version = $game->start($server)['version'];
        // They came with 1.12. A version nobody could read counts as a new one.
        if ($person['id'] === null || $version < 1139) {
            return new JsonResponse(['why' => $version < 1139 ? 'version_old' : 'id_unknown']);
        }

        return $this->told(fn (): array => (new Advances($server, $game, $person['id']))->read($version));
    }

    public function skin(Request $request, Server $server): JsonResponse
    {
        [, $person] = $this->person($request, $server);

        return new JsonResponse(['skin' => $person['id'] === null || ! Rules::get('mojang') ? null : Mojang::skin($person['id'])]);
    }

    /** The place comes from the page: it knows better than the file where somebody is this moment. It is only a place in a picture this person may see anyway. */
    public function map(Request $request, Server $server): JsonResponse
    {
        abort_unless(Rights::sees($request->user(), $server) && Around::here($request->user(), $server), 403);
        $asked = $request->validate(['world' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D'], 'x' => 'required|integer|between:-30000000,30000000', 'z' => 'required|integer|between:-30000000,30000000',
            'wide' => ['nullable', Rule::in(array_map(strval(...), Around::WIDE))]]);
        $game = Game::of($server);
        abort_if(Profiles::of($server) !== null || $game->kind !== 'java', 404);

        return new JsonResponse(Around::of($server, $game, $asked['world'], (int) $asked['x'], (int) $asked['z'], (int) ($asked['wide'] ?? 512)));
    }

    /** What was put away of a person. */
    public function kept(Request $request, Server $server): JsonResponse
    {
        $user = $request->user();
        abort_unless(Rights::sees($user, $server) && Rights::may($user, $server, 'wipe', 'file.delete') && in_array('wipe', Rights::open($server), true), 403);
        [$game, $person] = $this->person($request, $server);
        if ($person['id'] === null) {
            return new JsonResponse(['copies' => []]);
        }

        return $this->told(fn (): array => ['copies' => (new Kept($server, $game, $person['id'], $person['name']))->all()]);
    }

    /** @return array{Game, array<string, mixed>} somebody the files of a Java server know */
    private function person(Request $request, Server $server): array
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        $who = $request->validate(['who' => 'required|string|max:64'])['who'];
        abort_if(Profiles::of($server) !== null, 404);
        $game = Game::of($server);
        abort_if($game->kind !== 'java', 404);
        $person = PlayersController::pick(PlayersController::together(People::of($server, $game)['people'], Online::known($server)['people'] ?? [], false), $who);
        abort_if($person === null, 404);

        return [$game, $person];
    }

    /** @param  callable(): array<string, mixed>  $read */
    private function told(callable $read): JsonResponse
    {
        try {
            return new JsonResponse($read());
        } catch (Refused $problem) {
            return new JsonResponse(['stop' => $problem->getMessage(), 'about' => $problem->about, 'message' => "Not read: {$problem->getMessage()}"], $problem->status);
        } catch (DaemonConnectionException $problem) {
            report($problem);

            return new JsonResponse(['stop' => 'node', 'about' => '', 'message' => 'Not read: node'], 502);
        }
    }
}
