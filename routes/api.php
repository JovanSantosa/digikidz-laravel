<?php

declare(strict_types=1);

use App\Http\Controllers\ArenaApiController;
use Illuminate\Support\Facades\Route;

Route::post('/arena', [ArenaApiController::class, 'handle']);
