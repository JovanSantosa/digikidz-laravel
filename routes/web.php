<?php

declare(strict_types=1);

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

Route::view('/', 'arena');

Route::get('/static/assets/{file}', function (string $file): RedirectResponse|Response {
    if (preg_match('/^[\w.-]+\.(png|gif|jpg|svg)$/', $file) !== 1) {
        return response('', 404);
    }

    return redirect()
        ->away('https://cdn.jsdelivr.net/npm/@scratch/scratch-gui@15.4.0/dist/static/assets/'.$file, 302)
        ->header('Cache-Control', 'public, max-age=31536000, immutable');
})->where('file', '[^/]+');
