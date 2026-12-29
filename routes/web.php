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
    ProductController,
    ClientProductSubscriptionController,
    UserController,
    QuotationController,
    ContractController,
    PaymentInstalmentController,
    AttachmentController,
    SubscriptionLifecycleController,
    TicketController,
    InstallationController,
    VaultController,
    BackupController,
    SettingsController,
    LeadController,
    AccessRequestController,
    SearchController,
    ReportController,
    ClientTimelineController
};

// The app has no public page: the address on its own opens the dashboard (or the login).
Route::redirect('/', '/dashboard');

// Every route below checks a permission from config/permissions.php on the server.
// Hiding a button in a view is only for convenience; these checks are the control.
// no_store: after logout, Back must not show a signed-in page from the browser cache.
Route::middleware(['auth', 'active', 'cache.headers:private;no_store'])->group(function () {
    // Profile (every signed-in user)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Read-only pages
    Route::middleware('can:clients.view')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        // Expiry Alerts became the Licenses list's Needs renewal view (it listed expiring and expired
        // licenses, whichever ?status it had). Old links and bookmarks land there, search kept.
        Route::get('/expiry-alerts', fn (Request $request) => redirect()->route('licenses.index', array_filter([
            'view' => 'renewal',
            'q' => is_string($request->query('q')) ? $request->query('q') : null,
        ], fn ($value) => $value !== null && $value !== '')))->name('expiry-alerts.index');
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

        Route::post('/clients/{client}/subscription-history', [SubscriptionPriceHistoryController::class, 'store'])->name('subscription-history.store');

        Route::get('licenses/create', [ClientProductSubscriptionController::class, 'create'])->name('licenses.create');
        Route::post('licenses', [ClientProductSubscriptionController::class, 'store'])->name('licenses.store');
        Route::get('licenses/{license}/edit', [ClientProductSubscriptionController::class, 'edit'])->name('licenses.edit');
        Route::match(['put', 'patch'], 'licenses/{license}', [ClientProductSubscriptionController::class, 'update'])->name('licenses.update');
        Route::delete('licenses/{license}', [ClientProductSubscriptionController::class, 'destroy'])->name('licenses.destroy');
        Route::post('licenses/{license}/lifecycle', [SubscriptionLifecycleController::class, 'store'])->name('licenses.lifecycle');

        Route::get('/clients/{client}/licenses/create', function (\App\Models\Client $client) {
            $products = \App\Models\Product::where('is_active', true)->orderBy('name')->get();
            $branches = $client->branches()->orderBy('name')->get();
            $plans = \App\Models\SubscriptionPlan::with('product')->orderBy('name')->get();

            return view('licenses.create-for-client', compact('client', 'products', 'branches', 'plans'));
        })->name('clients.licenses.create');
    });

    // Quotations, contracts, payment schedules
    Route::middleware('can:commercial.view')->group(function () {
        Route::get('quotations', [QuotationController::class, 'index'])->name('quotations.index');
        Route::get('contracts', [ContractController::class, 'index'])->name('contracts.index');
    });
    Route::middleware('can:commercial.edit')->group(function () {
        Route::get('quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
        Route::post('quotations', [QuotationController::class, 'store'])->name('quotations.store');
        Route::get('quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
        Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
        Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])->name('quotations.destroy');
        Route::post('quotations/{quotation}/sent', [QuotationController::class, 'markSent'])->name('quotations.sent');
        Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');
        Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');

        Route::get('contracts/create', [ContractController::class, 'create'])->name('contracts.create');
        Route::post('contracts', [ContractController::class, 'store'])->name('contracts.store');
        Route::get('contracts/{contract}/edit', [ContractController::class, 'edit'])->name('contracts.edit');
        Route::put('contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
        Route::delete('contracts/{contract}', [ContractController::class, 'destroy'])->name('contracts.destroy');

        Route::post('contracts/{contract}/instalments', [PaymentInstalmentController::class, 'store'])->name('contracts.instalments.store');
        Route::post('contracts/{contract}/instalments/split', [PaymentInstalmentController::class, 'split'])->name('contracts.instalments.split');
        Route::put('instalments/{instalment}', [PaymentInstalmentController::class, 'update'])->name('instalments.update');
        Route::delete('instalments/{instalment}', [PaymentInstalmentController::class, 'destroy'])->name('instalments.destroy');
    });
    // After the fixed paths above, so "create" is not read as an id.
    Route::middleware('can:commercial.view')->group(function () {
        Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
        Route::get('contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    });

    // Support tickets
    Route::middleware('can:tickets.view')->group(function () {
        Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    });
    Route::middleware('can:tickets.edit')->group(function () {
        Route::get('tickets/create', [TicketController::class, 'create'])->name('tickets.create');
        Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
        Route::patch('tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
        Route::post('tickets/{ticket}/deliveries/{delivery}/retry', [TicketController::class, 'retryDelivery'])->scopeBindings()->name('tickets.deliveries.retry');
    });
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->middleware('can:tickets.view')->name('tickets.show');

    // H-Mate installations
    Route::middleware('can:installations.manage')->group(function () {
        Route::get('installations', [InstallationController::class, 'index'])->name('installations.index');
        Route::get('installations/create', [InstallationController::class, 'create'])->name('installations.create');
        Route::post('installations', [InstallationController::class, 'store'])->name('installations.store');
        Route::get('installations/{installation}', [InstallationController::class, 'show'])->name('installations.show');
        Route::get('installations/{installation}/edit', [InstallationController::class, 'edit'])->name('installations.edit');
        Route::put('installations/{installation}', [InstallationController::class, 'update'])->name('installations.update');
        Route::post('installations/{installation}/api-key', [InstallationController::class, 'issueKey'])->name('installations.api-key');
        Route::post('installations/{installation}/webhook-secret', [InstallationController::class, 'issueSecret'])->name('installations.webhook-secret');
        Route::post('installations/{installation}/ping', [InstallationController::class, 'ping'])->name('installations.ping');
        Route::post('webhook-deliveries/{delivery}/retry', [InstallationController::class, 'retry'])->name('webhook-deliveries.retry');
    });

    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    // Leads (CRM)
    Route::get('leads', [LeadController::class, 'index'])->middleware('can:leads.view')->name('leads.index');
    Route::middleware('can:leads.edit')->group(function () {
        Route::get('leads/create', [LeadController::class, 'create'])->name('leads.create');
        Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
        Route::get('leads/{lead}/edit', [LeadController::class, 'edit'])->name('leads.edit');
        Route::put('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::post('leads/{lead}/stage', [LeadController::class, 'stage'])->name('leads.stage');
        Route::post('leads/{lead}/activities', [LeadController::class, 'activity'])->name('leads.activities.store');
        Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');
    });
    Route::get('leads/{lead}', [LeadController::class, 'show'])->middleware('can:leads.view')->name('leads.show');

    // Search and reports: each result group / report checks its own permission.
    Route::get('search', SearchController::class)->name('search');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('clients/{client}/timeline', ClientTimelineController::class)->middleware('can:clients.view')->name('clients.timeline');

    // Live access to customer environments
    Route::middleware('can:access.view')->group(function () {
        Route::get('access', [AccessRequestController::class, 'index'])->name('access.index');
    });
    Route::middleware('can:access.request')->group(function () {
        Route::get('access/create', [AccessRequestController::class, 'create'])->name('access.create');
        Route::post('access', [AccessRequestController::class, 'store'])->name('access.store');
        Route::post('access/{access}/start', [AccessRequestController::class, 'start'])->name('access.start');
        Route::post('access/{access}/close', [AccessRequestController::class, 'close'])->name('access.close');
        Route::post('access/{access}/cancel', [AccessRequestController::class, 'cancel'])->name('access.cancel');
    });
    Route::middleware('can:access.approve')->group(function () {
        Route::post('access/{access}/decision', [AccessRequestController::class, 'decide'])->name('access.decide');
        Route::post('access/{access}/revoke', [AccessRequestController::class, 'revoke'])->name('access.revoke');
    });
    Route::get('access/{access}', [AccessRequestController::class, 'show'])->middleware('can:access.view')->name('access.show');

    // Credential vault
    Route::get('vault', [VaultController::class, 'index'])->middleware('can:credentials.view')->name('vault.index');
    Route::middleware('can:credentials.edit')->group(function () {
        Route::get('vault/create', [VaultController::class, 'create'])->name('vault.create');
        Route::post('vault', [VaultController::class, 'store'])->name('vault.store');
        Route::get('vault/{credential}/edit', [VaultController::class, 'edit'])->name('vault.edit');
        Route::put('vault/{credential}', [VaultController::class, 'update'])->name('vault.update');
        Route::delete('vault/{credential}', [VaultController::class, 'destroy'])->name('vault.destroy');
    });
    Route::get('vault/{credential}/reveal', [VaultController::class, 'reveal'])
        ->middleware(['can:vault.reveal', 'password.confirm'])
        ->name('vault.reveal');

    // Backups
    Route::get('backups', [BackupController::class, 'index'])->middleware('can:backups.view')->name('backups.index');
    Route::middleware('can:backups.edit')->group(function () {
        Route::get('backups/create', [BackupController::class, 'create'])->name('backups.create');
        Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('backups/{backup}/edit', [BackupController::class, 'edit'])->name('backups.edit');
        Route::put('backups/{backup}', [BackupController::class, 'update'])->name('backups.update');
        Route::post('backups/{backup}/results', [BackupController::class, 'record'])->name('backups.record');
        Route::post('backups/{backup}/followups', [BackupController::class, 'storeFollowup'])->name('backups.followups.store');
        Route::post('backup-followups/{followup}/resolve', [BackupController::class, 'resolveFollowup'])->name('backup-followups.resolve');
    });
    Route::get('backups/{backup}', [BackupController::class, 'show'])->middleware('can:backups.view')->name('backups.show');

    // Attachments: the controller checks client or commercial permissions for the record.
    Route::post('attachments/{type}/{id}', [AttachmentController::class, 'store'])
        ->whereIn('type', ['clients', 'contracts', 'quotations', 'payments'])->whereNumber('id')->name('attachments.store');
    Route::get('attachments/{attachment}', [AttachmentController::class, 'download'])->name('attachments.download');
    Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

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
