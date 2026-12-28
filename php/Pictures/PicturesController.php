<?php

declare(strict_types=1);

namespace Players\Pictures;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Players\Game;
use Players\Mojang;
use Players\Names;
use Players\Others\Profiles;
use Players\People;
use Players\Rights;
use Pterodactyl\Models\Server;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The game's pictures, for people who may see the page of this server and for nobody else. */
final class PicturesController
{
    public function state(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(Store::state($server, $this->game($request, $server)));
    }

    /** The version stands in the address, so the browser can keep the answer for good. */
    public function pack(Request $request, Server $server): BinaryFileResponse
    {
        $game = $this->game($request, $server);
        $asked = $request->validate(['version' => ['required', 'string', 'regex:/^\d[\w.-]{0,40}$/D'], 'format' => 'required|integer']);
        $file = (int) $asked['format'] === Jar::FORMAT ? Store::pack($server, $game, $asked['version']) : null;
        abort_if($file === null, 404);

        // Handed out as it lies there and unpacked by the page: nothing on the way packs or unpacks it a second time.
        return (new BinaryFileResponse($file, 200, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'], false))
            ->setPrivate()->setMaxAge(31_536_000)->setImmutable();
    }

    /** The skin of a head that lies in a bag. */
    public function skin(Request $request, Server $server): JsonResponse
    {
        $game = $this->game($request, $server);
        $asked = $request->validate(['skin' => ['required_without:who', 'nullable', 'string', 'regex:/^[0-9a-f]{20,80}$/D'], 'who' => ['nullable', 'string', 'size:36']]);
        abort_if((Store::state($server, $game)['why'] ?? null) === 'switched', 404);
        $skin = $asked['skin'] ?? null;
        $who = Names::id($asked['who'] ?? null);
        // Only for people of this server, so that nobody uses the panel to look up others.
        if ($skin === null && $who !== null && in_array($who, array_column(People::of($server, $game)['people'], 'id'), true)) {
            $skin = Mojang::wears($who);
        }

        return new JsonResponse(['head' => $skin === null ? null : Mojang::head($skin)]);
    }

    private function game(Request $request, Server $server): Game
    {
        abort_unless(Rights::sees($request->user(), $server), 403);
        abort_if(Profiles::of($server) !== null, 404);

        return Game::of($server);
    }
}
