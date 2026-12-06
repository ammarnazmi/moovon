<?php

use App\Http\Controllers\JourneyController;
use App\Http\Controllers\ViewAssetController;
use Illuminate\Support\Facades\Route;

Route::get('/', [JourneyController::class, 'index'])->name('journey.index');
Route::get('views/{path}', ViewAssetController::class)->where('path', '.*')->name('views');
