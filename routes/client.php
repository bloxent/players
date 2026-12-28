<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Players\ClosedController;
use Players\MoreController;

// /api/client/extensions/players. Beside the server's own routes on purpose: there the extension Plans refuses everything where it has closed
// Players, and an administrator still has to be told that this is why the page is missing.
Route::get('/closed/{uuid}', ClosedController::class)->whereUuid('uuid');
// How many are on, for a whole list of servers in one answer.
Route::get('/on', [MoreController::class, 'several']);
