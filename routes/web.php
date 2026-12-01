<?php

use Illuminate\Support\Facades\Route;

/*
| The React single-page application handles every non-API path.
| The original welcome view is kept but no longer routed.
*/
Route::view('/{path?}', 'app')
    ->where('path', '^(?!api(/|$)|up$|build/|storage/).*$')
    ->name('app');
