<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/', HealthController::class)->name('root.status');
Route::get('/status', HealthController::class)->name('status');
