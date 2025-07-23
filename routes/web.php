<?php

use App\Http\Controllers\{
    DashboardController,
    ClientController,
    ContactController,
    NoteController,
    PaymentController,
    ProfileController,
    BranchController,
    SubscriptionPriceHistoryController
};
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => view('welcome'));

Route::middleware(['auth'])->group(function () {
    // Dashboard & Profile
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/clients/{client}/notes', [NoteController::class, 'store'])->name('clients.notes.store');

    // Clients Resource
    Route::resource('clients', ClientController::class);

    // Nested Resources (shallow for simplicity)
    Route::resource('clients.contacts', ContactController::class)->shallow()->only(['store']);
    Route::resource('clients.payments', PaymentController::class)->shallow()->only(['store']);
    Route::resource('clients.notes', NoteController::class)->shallow()->only(['store']);


    Route::prefix('clients/{client}')->group(function () {
    Route::resource('branches', BranchController::class)->except(['show']);
    });

    Route::resource('contacts', ContactController::class)->only(['update', 'destroy']);
    Route::resource('payments', PaymentController::class)->only(['update', 'destroy']);
    Route::resource('notes', NoteController::class)->only(['update', 'destroy']);

    Route::get('/clients/{client}/branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');

    Route::get('/clients/{client}/branches/{branch}', [BranchController::class, 'show'])
     ->name('branches.show');
    Route::get('/clients/{client}/subscription-history', [SubscriptionPriceHistoryController::class, 'index'])->name('subscription-history.index');
    Route::get('/clients/{client}/subscription-history', [SubscriptionPriceHistoryController::class, 'index']);

    // Branches (Nested under Client)
    Route::prefix('clients/{client}')->group(function () {
        Route::resource('branches', BranchController::class)->except(['show']);

        // Subscription Price History
        Route::get('subscription-history', [SubscriptionPriceHistoryController::class, 'index'])->name('subscription-history.index');
        Route::post('subscription-history', [SubscriptionPriceHistoryController::class, 'store'])->name('subscription-history.store');
        Route::delete('subscription-history/{subscriptionHistory}', [SubscriptionPriceHistoryController::class, 'destroy'])->name('subscription-history.destroy');
    });
});

require __DIR__.'/auth.php';
