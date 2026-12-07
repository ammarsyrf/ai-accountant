<?php

declare(strict_types=1);

use App\Http\Controllers\Web\FoundationStatusController;
use Illuminate\Support\Facades\Route;

Route::get('/', FoundationStatusController::class)->name('foundation.status');
