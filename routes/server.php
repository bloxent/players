<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Players\DoingController;
use Players\MoreController;
use Players\Others\OthersController;
use Players\Pictures\PicturesController;
use Players\PlayersController;

// /api/client/servers/{server}/extensions/players. The panel lets every person of a server through: each action checks its own right.
Route::get('/', [PlayersController::class, 'index']);
Route::get('/here', [PlayersController::class, 'here']);
Route::get('/person', [PlayersController::class, 'person']);
Route::get('/live', [PlayersController::class, 'live']);
Route::get('/faces', [PlayersController::class, 'faces']);
Route::get('/history', [PlayersController::class, 'history']);
Route::get('/regulars', [MoreController::class, 'regulars']);
Route::get('/on', [MoreController::class, 'on']);
Route::get('/addresses', [MoreController::class, 'addresses']);
Route::get('/advancements', [MoreController::class, 'advancements']);
Route::get('/skin', [MoreController::class, 'skin']);
Route::get('/pictures', [PicturesController::class, 'state']);
Route::get('/pictures/pack', [PicturesController::class, 'pack']);
Route::get('/pictures/skin', [PicturesController::class, 'skin']);
Route::get('/map', [MoreController::class, 'map']);
Route::get('/kept', [MoreController::class, 'kept']);
Route::post('/do', DoingController::class);
Route::get('/record', [OthersController::class, 'record']);
Route::post('/note', [OthersController::class, 'note']);
Route::delete('/note', [OthersController::class, 'forgetNote']);
