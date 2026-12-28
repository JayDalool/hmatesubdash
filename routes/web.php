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
    ClientProductSubscriptionController,
    UserController
};

Route::get('/', fn () => view('welcome'));

// Every route below checks a permission from config/permissions.php on the server.
// Hiding a button in a view is only for convenience; these checks are the control.
Route::middleware(['auth', 'active'])->group(function () {
    // Profile (every signed-in user)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Read-only pages
    Route::middleware('can:clients.view')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/expiry-alerts', [ExpiryAlertController::class, 'index'])->name('expiry-alerts.index');
        Route::get('/subscriptions/{type}/{id}', [SubscriptionController::class, 'show'])->name('subscriptions.show');
        Route::get('/clients/{client}/subscription-history', [SubscriptionPriceHistoryController::class, 'index'])->name('subscription-history.index');
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('licenses', [ClientProductSubscriptionController::class, 'index'])->name('licenses.index');
    });

    // Clients
    Route::get('clients/create', [ClientController::class, 'create'])->middleware('can:clients.edit')->name('clients.create');
    Route::post('clients', [ClientController::class, 'store'])->middleware('can:clients.edit')->name('clients.store');
    Route::get('clients', [ClientController::class, 'index'])->middleware('can:clients.view')->name('clients.index');
    Route::get('clients/{client}', [ClientController::class, 'show'])->middleware('can:clients.view')->name('clients.show');
    Route::get('clients/{client}/edit', [ClientController::class, 'edit'])->middleware('can:clients.edit')->name('clients.edit');
    Route::match(['put', 'patch'], 'clients/{client}', [ClientController::class, 'update'])->middleware('can:clients.edit')->name('clients.update');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->middleware('can:clients.delete')->name('clients.destroy');

    // Notes (comments) and contacts
    Route::middleware('can:clients.edit')->group(function () {
        Route::resource('clients.notes', NoteController::class)->shallow()->only('store');
        Route::resource('clients.contacts', ContactController::class)->shallow()->only('store');
        Route::resource('contacts', ContactController::class)->only(['update', 'destroy']);
        Route::put('/notes/{note}', [NoteController::class, 'update'])->name('notes.update');
        Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->name('notes.destroy');
    });

    // Payments
    Route::middleware('can:payments.edit')->group(function () {
        Route::resource('clients.payments', PaymentController::class)->shallow()->only('store');
        Route::resource('payments', PaymentController::class)->only(['update', 'destroy']);
    });

    // Subscriptions and licenses
    Route::middleware('can:subscriptions.edit')->group(function () {
        Route::put('/subscriptions/{type}/{id}', [SubscriptionController::class, 'update'])->name('subscriptions.update');
        Route::put('/clients/{client}/suspend-features', [SubscriptionController::class, 'suspendFeatures'])->name('subscriptions.suspend.features');

        // Branch subscription update (for inline tab submission)
        Route::put('/branches/{branch}/subscription', function (Request $request, \App\Models\Branch $branch) {
            return app(SubscriptionController::class)->update($request, 'branch', $branch->id);
        })->name('branches.subscription.update');

        Route::post('/subscriptions/{type}/{id}/renew', [SubscriptionController::class, 'renew'])
            ->name('subscriptions.renew');

        Route::post('/clients/{client}/subscription-history', [SubscriptionPriceHistoryController::class, 'store'])->name('subscription-history.store');

        Route::get('licenses/create', [ClientProductSubscriptionController::class, 'create'])->name('licenses.create');
        Route::post('licenses', [ClientProductSubscriptionController::class, 'store'])->name('licenses.store');
        Route::get('licenses/{license}/edit', [ClientProductSubscriptionController::class, 'edit'])->name('licenses.edit');
        Route::match(['put', 'patch'], 'licenses/{license}', [ClientProductSubscriptionController::class, 'update'])->name('licenses.update');
        Route::delete('licenses/{license}', [ClientProductSubscriptionController::class, 'destroy'])->name('licenses.destroy');

        Route::get('/clients/{client}/licenses/create', function (\App\Models\Client $client) {
            $products = \App\Models\Product::where('is_active', true)->orderBy('name')->get();
            $branches = $client->branches()->orderBy('name')->get();
            $plans = \App\Models\SubscriptionPlan::with('product')->orderBy('name')->get();

            return view('licenses.create-for-client', compact('client', 'products', 'branches', 'plans'));
        })->name('clients.licenses.create');
    });

    Route::delete('/clients/{client}/subscription-history/{subscriptionHistory}', [SubscriptionPriceHistoryController::class, 'destroy'])
        ->middleware('can:history.delete')
        ->name('subscription-history.destroy');

    // Branches
    Route::prefix('clients/{client}')->group(function () {
        Route::get('branches', [BranchController::class, 'index'])->middleware('can:clients.view')->name('branches.index');
        Route::get('branches/create', [BranchController::class, 'create'])->middleware('can:clients.edit')->name('branches.create');
        Route::post('branches', [BranchController::class, 'store'])->middleware('can:clients.edit')->name('branches.store');
        Route::get('branches/{branch}', [BranchController::class, 'show'])->middleware('can:clients.view')->name('branches.show');
        Route::get('branches/{branch}/edit', [BranchController::class, 'edit'])->middleware('can:clients.edit')->name('branches.edit');
        Route::put('branches/{branch}', [BranchController::class, 'update'])->middleware('can:clients.edit')->name('branches.update');
        Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->middleware('can:clients.delete')->name('branches.destroy');
    });

    // Products
    Route::middleware('can:products.manage')->group(function () {
        Route::resource('products', ProductController::class)->except(['index', 'show']);
    });

    // Customer database details
    Route::middleware('can:credentials.edit')->group(function () {
        Route::post('clients/{client}/db', [DbCredentialController::class, 'store'])->name('clients.db.store');
        Route::put('clients/{client}/db/update', [DbCredentialController::class, 'updateClient'])->name('clients.db.update');
        Route::put('clients/{client}/branches/{branch}/db/update', [DbCredentialController::class, 'updateBranch'])->name('branches.db.update');
    });

    // Users, roles and permissions
    Route::middleware('can:users.manage')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
    });
});

require __DIR__ . '/auth.php';
