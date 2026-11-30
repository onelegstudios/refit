<?php

use Illuminate\Support\Facades\Route;

// The workbench only exists to run refit and to render this repository's
// docs/, so the root goes straight to Laradocs rather than to Testbench's
// welcome page.
Route::get('/', fn () => redirect()->route('laradocs.index'));
