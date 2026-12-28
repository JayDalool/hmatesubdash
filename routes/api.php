<?php

use App\Http\Controllers\Api\BackupApiController;
use App\Http\Controllers\Api\TicketApiController;
use Illuminate\Support\Facades\Route;

// Served under /api (bootstrap/app.php). No session or CSRF; installations use their API key.
Route::prefix('v1')->group(function () {
    Route::middleware(['installation', 'throttle:installation-api'])->group(function () {
        Route::post('tickets', [TicketApiController::class, 'store'])->name('api.tickets.store');
        Route::get('tickets/{ticket}', [TicketApiController::class, 'show'])->name('api.tickets.show');
        Route::post('tickets/{ticket}/messages', [TicketApiController::class, 'storeMessage'])->name('api.tickets.messages.store');
        Route::post('backups', [BackupApiController::class, 'store'])->name('api.backups.store');
    });

    Route::get('attachments/{attachment}', [TicketApiController::class, 'attachment'])
        ->middleware('signed:relative')
        ->name('api.attachments.show');
});
