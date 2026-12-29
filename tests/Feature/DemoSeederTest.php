<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\Installation;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VaultCredential;
use App\Models\WebhookDelivery;
use App\Support\Navigation;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    // Seeding must not call out (webhooks) or send mail (ticket and access notifications).
    Http::preventStrayRequests();
    Mail::fake();
});

test('every menu page and every seeded record page opens for the admin', function () {
    // An address to notify, so "nothing sent" shows the seeder switches ticket emails off itself.
    config(['tickets.notify' => ['ops@example.com']]);
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    $menu = collect(Navigation::items())->pluck('route');
    expect($menu)->toContain('dashboard', 'clients.index', 'licenses.index', 'tickets.index', 'vault.index', 'users.index', 'settings.edit');
    foreach ($menu as $route) {
        $this->get(route($route))->assertOk();
    }

    $pages = collect()
        ->merge(Client::all()->flatMap(fn ($c) => [route('clients.show', $c), route('clients.timeline', $c), route('subscription-history.index', $c)]))
        ->merge(Branch::all()->map(fn ($b) => route('branches.show', [$b->client_id, $b->id])))
        ->merge(ClientProductSubscription::all()->map(fn ($s) => route('licenses.edit', $s)))
        ->merge(Quotation::all()->map(fn ($q) => route('quotations.show', $q)))
        ->merge(Contract::all()->map(fn ($c) => route('contracts.show', $c)))
        ->merge(Ticket::all()->map(fn ($t) => route('tickets.show', $t)))
        ->merge(Installation::all()->map(fn ($i) => route('installations.show', $i)))
        ->merge(BackupTarget::all()->map(fn ($b) => route('backups.show', $b)))
        ->merge(Lead::all()->map(fn ($l) => route('leads.show', $l)))
        ->merge(AccessRequest::all()->map(fn ($a) => route('access.show', $a)))
        ->merge(collect(['subscriptions', 'renewals', 'payments', 'balances', 'tickets', 'backups', 'leads', 'access'])->map(fn ($r) => route('reports.show', $r)));
    foreach ($pages as $url) {
        $this->get($url)->assertOk();
    }

    Mail::assertNothingSent();
    expect(WebhookDelivery::count())->toBe(0);
});

test('the demo data covers each status the screens show', function () {
    $this->seed(DemoSeeder::class);

    expect(Carbon::hasTestNow())->toBeFalse();

    expect(User::orderBy('role')->pluck('role')->all())->toBe(['admin', 'staff', 'support', 'technical', 'viewer']);
    foreach (User::all() as $user) {
        expect($user->email)->toEndWith('@example.com')
            ->and(Hash::check(DemoSeeder::PASSWORD, $user->password))->toBeTrue();
    }

    expect(Client::count())->toBe(8)->and(Branch::count())->toBe(4);

    $subscriptions = ClientProductSubscription::all();
    expect($subscriptions->pluck('calculated_status')->unique()->sort()->values()->all())->toBe(['active', 'cancelled', 'expired', 'expiring', 'suspended'])
        ->and($subscriptions->pluck('term')->unique()->sort()->values()->all())->toBe(['annual', 'monthly'])
        ->and($subscriptions->whereNotNull('branch_id'))->not->toBeEmpty()
        ->and(ClientProductSubscriptionLog::whereIn('action', ['upgrade', 'renew'])->count())->toBe(2);

    expect(Quotation::orderBy('status')->pluck('status')->all())->toBe(['accepted', 'draft', 'sent']);
    $contract = Quotation::where('status', 'accepted')->firstOrFail()->contract->load('instalments', 'payments');
    expect($contract->schedule()->map->status()->unique()->sort()->values()->all())->toBe(['due', 'overdue', 'paid'])
        ->and($contract->balance())->toBeGreaterThan(0)
        ->and($contract->payments->whereNull('invoice_reference'))->toBeEmpty()
        ->and($contract->subscriptions)->toHaveCount(2);

    $tickets = Ticket::with('messages')->get();
    expect($tickets)->toHaveCount(4)
        ->and($tickets->pluck('status')->unique())->toHaveCount(4)
        ->and($tickets->pluck('priority')->unique())->toHaveCount(4)
        ->and($tickets->where('source', 'hmate')->flatMap->messages->where('author_type', 'customer'))->not->toBeEmpty();

    expect(BackupTarget::all()->map->health()->sort()->values()->all())->toBe(['failed', 'ok', 'outdated']);
    expect(Lead::pluck('stage')->unique())->toHaveCount(4);
    expect(AccessRequest::all()->filter->isLive())->toHaveCount(1)
        ->and(AccessRequest::where('status', 'expired')->count())->toBe(1);
    // Like AccessRequestController::store, the first log entry records the pending status.
    $requested = DB::table('activity_log')->where('log_name', 'access')->where('description', 'Access requested')->pluck('properties');
    expect($requested)->not->toBeEmpty()
        ->and($requested->map(fn ($p) => json_decode($p, true)['status'])->unique()->values()->all())->toBe(['pending']);

    // Secrets are encrypted at rest, and the API key is stored only as its hash.
    expect(VaultCredential::count())->toBe(3)
        ->and(DB::table('vault_credentials')->pluck('secret')->filter(fn ($raw) => str_contains($raw, 'not-real')))->toBeEmpty()
        ->and(VaultCredential::where('label', 'Demo router admin')->first()->secret)->toBe('demo-router-password-not-real')
        ->and(DB::table('installations')->value('api_key_hash'))->toBe(hash('sha256', DemoSeeder::API_KEY));
});

test('the printed curl call creates a ticket with the demo API key', function () {
    $this->seed(DemoSeeder::class);

    expect(DemoSeeder::curlCommand())->toContain(DemoSeeder::API_URL)->toContain('Bearer ' . DemoSeeder::API_KEY);

    $this->withToken(DemoSeeder::API_KEY)->postJson('/api/v1/tickets', DemoSeeder::API_TICKET)
        ->assertCreated()
        ->assertJsonPath('external_id', DemoSeeder::API_TICKET['external_id'])
        ->assertJsonPath('status', 'new');

    $ticket = Ticket::where('external_id', DemoSeeder::API_TICKET['external_id'])->firstOrFail();
    expect($ticket->client->name)->toBe('Northgate Dental Clinic')
        ->and($ticket->number)->toStartWith('T-' . now()->year . '-');
});

test('the demo seeder runs only where APP_ENV is local or testing', function () {
    foreach (['production', 'staging', 'demo'] as $environment) {
        app()->detectEnvironment(fn () => $environment);

        // --force: past the "are you sure" that db:seed asks in production (staging and demo do not
        // ask), as a scripted run would be.
        expect(fn () => $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->run())
            ->toThrow(RuntimeException::class, 'runs only where APP_ENV is local or testing (here it is "' . $environment . '")');
    }

    expect(User::count())->toBe(0)->and(Client::count())->toBe(0);
});

test('the demo seeder refuses a database that already has data', function () {
    User::factory()->create();

    expect(fn () => $this->seed(DemoSeeder::class))
        ->toThrow(RuntimeException::class, 'That deletes everything in this database first.');

    expect(Client::count())->toBe(0);
});
