<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\{
    DashboardController,
    ClientController,
    ContactController,
    NoteController,
    PaymentController,
    ProfileController,
    BranchController,
    SubscriptionPriceHistoryController,
    SubscriptionController,
    DbCredentialController,
    ExpiryAlertController,
    ProductController,
    ClientProductSubscriptionController
};

Route::get('/', fn () => view('welcome'));

Route::middleware(['auth'])->group(function () {
    // Dashboard & Profile
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Clients
    Route::resource('clients', ClientController::class);

    // Nested Notes, Contacts, Payments
    Route::resource('clients.notes', NoteController::class)->shallow()->only('store');
    Route::resource('clients.contacts', ContactController::class)->shallow()->only('store');
    Route::resource('clients.payments', PaymentController::class)->shallow()->only('store');
    Route::resource('contacts', ContactController::class)->only(['update', 'destroy']);
    Route::resource('payments', PaymentController::class)->only(['update', 'destroy']);
    Route::put('/notes/{note}', [NoteController::class, 'update'])->name('notes.update');
    Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->name('notes.destroy');

    // Subscription
    Route::get('/subscriptions/{type}/{id}', [SubscriptionController::class, 'show'])->name('subscriptions.show');
    Route::put('/subscriptions/{type}/{id}', [SubscriptionController::class, 'update'])->name('subscriptions.update');
    Route::put('/clients/{client}/suspend-features', [SubscriptionController::class, 'suspendFeatures'])->name('subscriptions.suspend.features');

    // Branch subscription update (for inline tab submission)
    Route::put('/branches/{branch}/subscription', function (Request $request, \App\Models\Branch $branch) {
        return app(SubscriptionController::class)->update($request, 'branch', $branch->id);
    })->name('branches.subscription.update');

    // Subscription History
    Route::get('/clients/{client}/subscription-history', [SubscriptionPriceHistoryController::class, 'index'])->name('subscription-history.index');
    Route::post('/clients/{client}/subscription-history', [SubscriptionPriceHistoryController::class, 'store'])->name('subscription-history.store');
    Route::delete('/clients/{client}/subscription-history/{subscriptionHistory}', [SubscriptionPriceHistoryController::class, 'destroy'])->name('subscription-history.destroy');

    // Branches
    Route::prefix('clients/{client}')->group(function () {
        Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
        Route::get('branches/create', [BranchController::class, 'create'])->name('branches.create');
        Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
        Route::get('branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
        Route::get('branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');
        Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');
    });

    //Sub-history
    Route::post('/subscriptions/{type}/{id}/renew', [SubscriptionController::class, 'renew'])
        ->name('subscriptions.renew');

    // Products
    Route::resource('products', ProductController::class)->except(['show']);

    // Licenses
    Route::resource('licenses', ClientProductSubscriptionController::class)
        ->parameters(['licenses' => 'license'])
        ->except(['show']);

    Route::get('/clients/{client}/licenses/create', function (\App\Models\Client $client) {
        $products = \App\Models\Product::where('is_active', true)->orderBy('name')->get();

        return view('licenses.create-for-client', compact('client', 'products'));
    })->name('clients.licenses.create');

    // Expiry Alerts
    Route::get('/expiry-alerts', [ExpiryAlertController::class, 'index'])->name('expiry-alerts.index');
    // DB Credentials

    Route::post(
        'clients/{client}/db',
        [DbCredentialController::class, 'store']
    )->name('clients.db.store');

    Route::put(
        'clients/{client}/db/update',
        [DbCredentialController::class, 'updateClient']
    )->name('clients.db.update');

    Route::put(
        'clients/{client}/branches/{branch}/db/update',
        [DbCredentialController::class, 'updateBranch']
    )->name('branches.db.update');
});

require __DIR__ . '/auth.php';
