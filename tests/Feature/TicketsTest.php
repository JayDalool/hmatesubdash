<?php

use App\Mail\NewTicketNotification;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Installation;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\TicketWebhooks;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    // The example hosts do not exist; give them a public address (Http::fake answers instead).
    TicketWebhooks::$resolver = fn (string $host) => str_ends_with($host, '.example.test') ? ['93.184.215.14'] : (gethostbynamel($host) ?: []);
    $this->hmate = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $this->client = Client::factory()->create();
    $this->branch = Branch::create(['client_id' => $this->client->id, 'name' => 'North']);
    $this->installation = Installation::create([
        'client_id' => $this->client->id, 'branch_id' => $this->branch->id, 'product_id' => $this->hmate->id,
        'name' => 'North H-Mate', 'instance_id' => 'hm-north-01', 'webhook_url' => 'https://north.example.test/api/hub/webhook', 'status' => 'active',
    ]);
    $this->key = $this->installation->issueApiKey();
    $this->secret = $this->installation->issueWebhookSecret();
    $this->agent = User::factory()->create(['role' => 'support', 'name' => 'Sara Support']);
});

afterEach(fn () => TicketWebhooks::$resolver = null);

function apiTicket(array $overrides = []): array
{
    return $overrides + [
        'external_id' => 'HM-1001',
        'subject' => 'Printer not printing receipts',
        'body' => 'Since this morning the receipt printer does nothing.',
        'priority' => 'high',
        'reporter' => ['name' => 'Reception', 'email' => 'reception@clinic.test'],
    ];
}

function postTicket($test, array $payload = [], ?string $key = null)
{
    return $test->withToken($key ?? $test->key)->postJson('/api/v1/tickets', apiTicket($payload));
}

test('the API needs a valid key from an active installation', function () {
    $this->postJson('/api/v1/tickets', apiTicket())->assertUnauthorized();
    postTicket($this, [], 'hub_wrong')->assertUnauthorized();

    $this->installation->update(['status' => 'retired']);
    postTicket($this)->assertUnauthorized();

    $this->installation->update(['status' => 'active']);
    postTicket($this)->assertCreated();
    expect($this->installation->fresh()->last_seen_at)->not->toBeNull()
        ->and(Ticket::count())->toBe(1);
});

test('a ticket from H-Mate is linked to the client, branch and subscription, and a repeat is not duplicated', function () {
    config(['tickets.notify' => ['support@jct.test']]);
    Mail::fake();
    $clientWide = ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $this->hmate->id]);
    $branchSub = ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $this->hmate->id, 'branch_id' => $this->branch->id]);

    $response = postTicket($this)->assertCreated()->assertJsonPath('status', 'new')->assertJsonPath('external_id', 'HM-1001');
    $ticket = Ticket::sole();
    expect($response->json('number'))->toBe($ticket->number)
        ->and($ticket->client_id)->toBe($this->client->id)
        ->and($ticket->branch_id)->toBe($this->branch->id)
        ->and($ticket->client_product_subscription_id)->toBe($branchSub->id)
        ->and($ticket->priority)->toBe('high')
        ->and($ticket->messages()->sole()->body)->toContain('receipt printer');
    Mail::assertSent(NewTicketNotification::class, fn ($m) => $m->hasTo('support@jct.test'));

    postTicket($this, ['subject' => 'Sent twice'])->assertOk()->assertJsonPath('number', $ticket->number);
    expect(Ticket::count())->toBe(1)->and($ticket->fresh()->subject)->toBe('Printer not printing receipts');
    Mail::assertSent(NewTicketNotification::class, 1);
});

test('a client with tickets cannot be deleted, and a ticket number taken at the same moment moves on', function () {
    // Another request stores T-<year>-0001 right after this one read the last number.
    $raced = false;
    DB::listen(function ($query) use (&$raced) {
        if (! $raced && preg_match('/from [`"]tickets[`"]/', $query->sql) && str_contains($query->sql, 'like')) {
            $raced = true;
            DB::table('tickets')->insert([
                'client_id' => $this->client->id, 'number' => 'T-' . now()->year . '-0001', 'source' => 'manual',
                'subject' => 'Other', 'status' => 'new', 'priority' => 'medium',
            ]);
        }
    });
    postTicket($this)->assertCreated();
    expect(Ticket::where('external_id', 'HM-1001')->sole()->number)->toBe('T-' . now()->year . '-0002');

    $this->actingAs(User::factory()->create());
    $this->delete(route('clients.destroy', $this->client))->assertSessionHas('error', fn ($m) => str_contains($m, '2 tickets'));
    expect(Client::find($this->client->id))->not->toBeNull();
});

test('invalid API input gets a JSON 422', function () {
    $this->withToken($this->key)->post('/api/v1/tickets', ['body' => 'no subject'])
        ->assertStatus(422)->assertJsonValidationErrors(['subject', 'external_id']);

    postTicket($this, ['priority' => 'whenever'])->assertStatus(422)->assertJsonValidationErrors('priority');
});

test('customer messages are added by number or H-Mate id, once, and reopen a resolved ticket', function () {
    postTicket($this);
    $ticket = Ticket::sole();
    $ticket->update(['status' => 'resolved']);

    $this->withToken($this->key)->postJson("/api/v1/tickets/{$ticket->number}/messages", ['body' => 'Still broken', 'external_id' => 'MSG-7'])
        ->assertCreated()->assertJsonPath('ticket.status', 'open');
    $this->withToken($this->key)->postJson('/api/v1/tickets/HM-1001/messages', ['body' => 'Still broken', 'external_id' => 'MSG-7'])
        ->assertOk();
    $this->withToken($this->key)->postJson('/api/v1/tickets/HM-1001/messages', ['body' => 'Photo attached'])->assertCreated();

    expect($ticket->messages()->count())->toBe(3);

    // Another installation cannot see or write to this ticket.
    $other = Installation::create(['client_id' => Client::factory()->create()->id, 'name' => 'Other', 'instance_id' => 'hm-other', 'status' => 'active']);
    $otherKey = $other->issueApiKey();
    $this->withToken($otherKey)->postJson('/api/v1/tickets/HM-1001/messages', ['body' => 'x'])->assertNotFound();
    $this->withToken($otherKey)->getJson("/api/v1/tickets/{$ticket->number}")->assertNotFound();
});

test('attachments from H-Mate are checked for type, size and encoding', function () {
    config(['tickets.api.max_attachment_kb' => 1]);

    postTicket($this, ['attachments' => [['name' => 'run.exe', 'content_base64' => base64_encode('MZ')]]])
        ->assertStatus(422)->assertJsonValidationErrors('attachments.0.name');
    postTicket($this, ['attachments' => [['name' => 'big.pdf', 'content_base64' => base64_encode(str_repeat('a', 2048))]]])
        ->assertStatus(422)->assertJsonValidationErrors('attachments.0.content_base64');
    postTicket($this, ['attachments' => [['name' => 'bad.pdf', 'content_base64' => '***not base64***']]])
        ->assertStatus(422)->assertJsonValidationErrors('attachments.0.content_base64');

    postTicket($this, ['attachments' => [['name' => '../../error log.txt', 'mime_type' => 'text/plain', 'content_base64' => base64_encode('E1 at 09:00')]]])
        ->assertCreated();
    $attachment = Ticket::sole()->messages()->sole()->attachments()->sole();
    expect($attachment->original_name)->toBe('error log.txt')
        ->and($attachment->path)->toStartWith('attachments/tickets/');
    expect(Storage::disk('local')->get($attachment->path))->toBe('E1 at 09:00');
});

test('a staff reply is sent to H-Mate signed, and an internal note is not', function () {
    Http::fake(['north.example.test/*' => Http::response(['ok' => true], 200)]);
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent);

    $this->post(route('tickets.reply', $ticket), ['body' => 'Checked the logs internally.', 'internal' => 1])->assertSessionHasNoErrors();
    Http::assertNothingSent();
    expect($ticket->fresh()->first_response_at)->toBeNull();

    $this->post(route('tickets.reply', $ticket), ['body' => 'Please restart the printer service.', 'internal' => 0])->assertSessionHasNoErrors();

    Http::assertSent(function (HttpRequest $request) {
        $expected = 'sha256=' . hash_hmac('sha256', $request->header('X-Hub-Timestamp')[0] . '.' . $request->body(), $this->secret);

        return $request->url() === 'https://north.example.test/api/hub/webhook'
            && $request->header('X-Hub-Event')[0] === 'ticket.message'
            && hash_equals($expected, $request->header('X-Hub-Signature')[0])
            && $request['ticket']['external_id'] === 'HM-1001'
            && $request['message']['body'] === 'Please restart the printer service.'
            && $request['message']['author_name'] === 'Sara Support'
            && $request['installation'] === 'hm-north-01';
    });
    Http::assertSentCount(1);

    $ticket->refresh();
    expect($ticket->first_response_at)->not->toBeNull()
        ->and($ticket->status)->toBe('in_progress')
        ->and(WebhookDelivery::sole()->status)->toBe('delivered');

    // H-Mate polling the ticket never sees the internal note.
    $messages = $this->withToken($this->key)->getJson("/api/v1/tickets/{$ticket->number}")->assertOk()->json('messages');
    expect(collect($messages)->pluck('body')->all())->not->toContain('Checked the logs internally.')
        ->and($messages)->toHaveCount(2);
});

test('failed deliveries are retried with growing delays, then marked failed, and can be retried by hand', function () {
    Carbon::setTestNow('2027-01-10 09:00:00');
    $up = false;
    Http::fake(function () use (&$up) { return $up ? Http::response('ok', 200) : Http::response('down', 503); });
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), ['body' => 'Hello', 'internal' => 0]);

    $delays = config('tickets.webhook_retry_minutes');
    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe('pending')
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->last_response_code)->toBe(503)
        ->and($delivery->next_attempt_at->toDateTimeString())->toBe(now()->addMinutes($delays[0])->toDateTimeString());

    // Each retry waits for its own delay: nothing a second early, then one try on time.
    foreach ($delays as $i => $minutes) {
        $due = $delivery->next_attempt_at->copy();
        Carbon::setTestNow($due->copy()->subSecond());
        $this->artisan('webhooks:retry')->assertSuccessful();
        expect($delivery->fresh()->attempts)->toBe($i + 1);

        Carbon::setTestNow($due);
        $this->artisan('webhooks:retry')->assertSuccessful();
        $delivery->refresh();
        expect($delivery->attempts)->toBe($i + 2);
        if (isset($delays[$i + 1])) {
            expect($delivery->status)->toBe('pending')
                ->and($delivery->next_attempt_at->toDateTimeString())->toBe($due->copy()->addMinutes($delays[$i + 1])->toDateTimeString());
        }
    }
    expect($delivery->status)->toBe('failed')
        ->and($delivery->attempts)->toBe(count($delays) + 1)
        ->and($delivery->next_attempt_at)->toBeNull();

    // Failures are visible to staff who manage installations.
    $tech = User::factory()->create(['role' => 'technical']);
    $this->actingAs($tech)->get(route('installations.index'))->assertSee('1 failed');

    $up = true;
    $this->post(route('webhook-deliveries.retry', $delivery))->assertSessionHas('success');
    expect($delivery->fresh()->status)->toBe('delivered');
    Carbon::setTestNow();
});

test('status, priority, assignment and escalation are recorded, and a status change is sent to H-Mate', function () {
    Http::fake(['north.example.test/*' => Http::response('ok', 200)]);
    postTicket($this);
    $ticket = Ticket::sole();
    $viewer = User::factory()->create(['role' => 'viewer']);
    $this->actingAs($this->agent);

    $this->patch(route('tickets.update', $ticket), ['assigned_user_id' => $viewer->id])->assertSessionHasErrors('assigned_user_id');

    $this->patch(route('tickets.update', $ticket), [
        'status' => 'resolved', 'priority' => 'critical', 'assigned_user_id' => $this->agent->id,
        'department' => 'Technical', 'escalated' => 1,
    ])->assertSessionHasNoErrors();

    $ticket->refresh();
    expect($ticket->status)->toBe('resolved')
        ->and($ticket->resolved_at)->not->toBeNull()
        ->and($ticket->escalated_at)->not->toBeNull()
        ->and($ticket->assigned_user_id)->toBe($this->agent->id);
    Http::assertSent(fn (HttpRequest $r) => $r->header('X-Hub-Event')[0] === 'ticket.status' && $r['ticket']['status'] === 'resolved');

    $this->get(route('tickets.show', $ticket))->assertOk()
        ->assertSee('Status: New → Resolved')
        ->assertSee('Priority: High → Critical')
        ->assertSee('Assigned to Sara Support')
        ->assertSee('Escalated');

    // Saving with nothing changed adds no history and sends nothing.
    $sent = WebhookDelivery::count();
    $this->patch(route('tickets.update', $ticket), ['status' => 'resolved']);
    expect(WebhookDelivery::count())->toBe($sent);
});

test('tickets logged by staff stay in HUB and replies to them are not sent', function () {
    $this->actingAs($this->agent);
    $this->post(route('tickets.store'), [
        'client_id' => $this->client->id, 'branch_id' => $this->branch->id, 'subject' => 'Phoned in',
        'body' => 'Cannot log in', 'priority' => 'medium',
    ])->assertSessionHasNoErrors();
    $ticket = Ticket::sole();
    expect($ticket->source)->toBe('manual')->and($ticket->installation_id)->toBeNull();

    $this->post(route('tickets.reply', $ticket), ['body' => 'Reset done', 'internal' => 0])->assertSessionHas('success');
    expect(WebhookDelivery::count())->toBe(0);
});

test('response and resolution targets mark tickets overdue', function () {
    Carbon::setTestNow('2027-01-10 09:00:00');
    postTicket($this, ['priority' => 'critical']); // 1h first reply, 8h resolution
    $ticket = Ticket::sole();
    expect($ticket->isOverdue())->toBeFalse();

    Carbon::setTestNow('2027-01-10 10:30:00');
    expect($ticket->fresh()->isResponseOverdue())->toBeTrue();

    $ticket->forceFill(['first_response_at' => now()])->save();
    expect($ticket->fresh()->isResponseOverdue())->toBeFalse()
        ->and($ticket->fresh()->respondedLate())->toBeTrue()
        ->and($ticket->fresh()->isOverdue())->toBeFalse();

    Carbon::setTestNow('2027-01-10 17:30:00');
    expect($ticket->fresh()->isResolutionOverdue())->toBeTrue();
    Carbon::setTestNow();
});

test('installations: keys are shown once, replacing a key stops the old one, and only managers get in', function () {
    $tech = User::factory()->create(['role' => 'technical']);
    $this->actingAs($tech);

    $response = $this->post(route('installations.store'), [
        'client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-main', 'status' => 'active',
        'webhook_url' => 'https://main.example.test/hook',
    ])->assertSessionHasNoErrors();
    $issued = session('issued');
    $installation = Installation::where('instance_id', 'hm-main')->sole();
    expect($issued['api_key'])->toStartWith('hub_')
        ->and($installation->api_key_hash)->toBe(hash('sha256', $issued['api_key']))
        ->and($installation->getRawOriginal('webhook_secret'))->not->toBe($issued['webhook_secret']); // stored encrypted
    $response->assertRedirect(route('installations.show', $installation));

    postTicket($this, ['external_id' => 'X1'], $issued['api_key'])->assertCreated();
    $this->post(route('installations.api-key', $installation));
    postTicket($this, ['external_id' => 'X2'], $issued['api_key'])->assertUnauthorized();
    postTicket($this, ['external_id' => 'X3'], session('issued')['api_key'])->assertCreated();

    $this->post(route('installations.store'), ['client_id' => $this->client->id, 'name' => 'Dup', 'instance_id' => 'hm-main', 'status' => 'active'])
        ->assertSessionHasErrors('instance_id');

    foreach (['staff', 'support', 'viewer'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('installations.index'))->assertForbidden();
    }
    $this->actingAs(User::factory()->create(['role' => 'viewer']))->get(route('tickets.index'))->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'staff']))->post(route('tickets.reply', Ticket::first()), ['body' => 'x'])->assertForbidden();
});

test('reply attachments reach H-Mate through a signed link only', function () {
    Http::fake(['north.example.test/*' => Http::response('ok', 200)]);
    postTicket($this);
    $ticket = Ticket::sole();

    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), [
        'body' => 'Steps attached', 'internal' => 0,
        'files' => [\Illuminate\Http\UploadedFile::fake()->create('steps.pdf', 20, 'application/pdf')],
    ])->assertSessionHasNoErrors();

    $url = WebhookDelivery::sole()->payload['message']['attachments'][0]['url'];
    auth()->logout();
    $this->get($url)->assertOk()->assertDownload('steps.pdf');
    $this->get(strtok($url, '?'))->assertForbidden();

    // Files on internal notes are never served by the signed route.
    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), [
        'body' => 'internal file', 'internal' => 1,
        'files' => [\Illuminate\Http\UploadedFile::fake()->create('secret.pdf', 20, 'application/pdf')],
    ]);
    $internal = $ticket->messages()->where('is_internal', true)->sole()->attachments()->sole();
    auth()->logout();
    $this->get(URL::temporarySignedRoute('api.attachments.show', now()->addHour(), ['attachment' => $internal->id], absolute: false))->assertNotFound();
});

test('attachment links in webhooks use the public API address, not the address staff use', function () {
    config(['tickets.api_url' => 'https://hub-api.example.test/']);
    Http::fake(['*' => Http::response('ok', 200)]);
    postTicket($this)->assertCreated();
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->post('http://hub.office.test' . route('tickets.reply', $ticket, false), [
        'body' => 'Steps attached', 'internal' => 0,
        'files' => [\Illuminate\Http\UploadedFile::fake()->create('steps.pdf', 20, 'application/pdf')],
    ])->assertSessionHasNoErrors();

    $url = WebhookDelivery::sole()->payload['message']['attachments'][0]['url'];
    expect($url)->toStartWith('https://hub-api.example.test/api/v1/attachments/');

    // H-Mate fetches it through the tunnel, under the public hostname.
    auth()->logout();
    $this->get($url)->assertOk()->assertDownload('steps.pdf');
    $this->get(str_replace('signature=', 'signature=0', $url))->assertForbidden();

    // Without a public address set, links fall back to APP_URL.
    config(['tickets.api_url' => null, 'app.url' => 'https://hub.example.test']);
    expect(TicketWebhooks::attachmentPayload($ticket->messages()->whereHas('attachments')->sole()->attachments()->sole())['url'])
        ->toStartWith('https://hub.example.test/api/v1/attachments/');
});

test('the API is rate limited per installation', function () {
    config(['tickets.api.requests_per_minute' => 2]);
    postTicket($this, ['external_id' => 'R1'])->assertCreated();
    postTicket($this, ['external_id' => 'R2'])->assertCreated();
    postTicket($this, ['external_id' => 'R3'])->assertStatus(429);
});

test('the ticket and installation screens render', function () {
    Http::fake(['north.example.test/*' => Http::response('ok', 200)]);
    postTicket($this);
    $ticket = Ticket::sole();
    $tech = User::factory()->create(['role' => 'technical']);
    $this->actingAs($tech);

    $this->get(route('tickets.index'))->assertOk()->assertSee($ticket->number);
    $this->get(route('tickets.index', ['view' => 'all', 'q' => 'Printer']))->assertOk()->assertSee($ticket->number);
    $this->get(route('tickets.create'))->assertOk();
    $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('Send reply')->assertSee('North H-Mate');
    $this->get(route('installations.index'))->assertOk()->assertSee('hm-north-01');
    $this->get(route('installations.create'))->assertOk();
    $this->get(route('installations.show', $this->installation))->assertOk()->assertSee('Ends in …' . substr($this->key, -4));
    $this->get(route('installations.edit', $this->installation))->assertOk();
    $this->post(route('installations.ping', $this->installation))->assertSessionHas('success');
});

test('staff are told when a reply could not be delivered yet', function () {
    Http::fake(['north.example.test/*' => Http::response('down', 503)]);
    postTicket($this);
    $this->actingAs($this->agent)->post(route('tickets.reply', Ticket::sole()), ['body' => 'Hello', 'internal' => 0])
        ->assertSessionHas('error', fn ($message) => str_contains($message, 'HUB will keep retrying'));
});

test('webhook URLs on private, local or reserved addresses are refused when saved', function () {
    $this->actingAs(User::factory()->create(['role' => 'technical']));
    $form = ['client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-main', 'status' => 'active'];

    foreach ([
        'https://127.0.0.1/hook', 'https://localhost/hook', 'https://169.254.169.254/latest/meta-data',
        'https://10.0.0.5/hook', 'https://[::1]/hook', 'https://[::ffff:127.0.0.1]/hook', 'https://2130706433/hook',
    ] as $url) {
        $this->post(route('installations.store'), $form + ['webhook_url' => $url])->assertSessionHasErrors('webhook_url');
    }
    expect(Installation::where('instance_id', 'hm-main')->exists())->toBeFalse();

    $this->put(route('installations.update', $this->installation), [
        'client_id' => $this->client->id, 'name' => 'North H-Mate', 'instance_id' => 'hm-north-01', 'status' => 'active',
        'webhook_url' => 'https://192.168.1.10/hook',
    ])->assertSessionHasErrors('webhook_url');
    expect($this->installation->fresh()->webhook_url)->toBe('https://north.example.test/api/hub/webhook');

    // A developer can point HUB at an H-Mate on their own machine.
    config(['tickets.webhook_allow_private' => true]);
    $this->post(route('installations.store'), $form + ['webhook_url' => 'http://localhost:8000/hook'])->assertSessionHasNoErrors();
});

test('webhooks do not follow redirects and are not sent to private addresses', function () {
    Http::fake([
        'north.example.test/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        '*' => Http::response('instance credentials', 200),
    ]);
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), ['body' => 'Hello', 'internal' => 0]);

    Http::assertSentCount(1);
    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe('pending')->and($delivery->last_response_code)->toBe(302);

    // A URL saved before the check, or whose DNS now points inside, gets no request at all.
    $this->installation->forceFill(['webhook_url' => 'https://localhost/api/hub/webhook'])->save();
    $this->post(route('tickets.reply', $ticket), ['body' => 'Again', 'internal' => 0]);
    Http::assertSentCount(1);
    $refused = WebhookDelivery::latest('id')->first();
    expect($refused->status)->toBe('pending')
        ->and($refused->attempts)->toBe(1)
        ->and($refused->last_error)->toContain('not a public address');
});

test('a webhook connects to the address that was checked', function () {
    config(['tickets.webhook_allow_private' => true]);
    $this->installation->update(['webhook_url' => 'https://localhost:8443/api/hub/webhook']);
    $options = null;
    Http::fake(function ($request, $sent) use (&$options) {
        $options = $sent;

        return Http::response('ok', 200);
    });

    expect(TicketWebhooks::ping($this->installation)->status)->toBe('delivered')
        ->and($options['curl'][CURLOPT_RESOLVE])->toBe(['localhost:8443:127.0.0.1'])
        ->and($options['curl'][CURLOPT_IPRESOLVE])->toBe(CURL_IPRESOLVE_V4)
        ->and($options['allow_redirects'])->toBeFalse();
});

test('a retried delivery carries the ticket as it is now, not as it was when queued', function () {
    Carbon::setTestNow('2027-01-10 09:00:00');
    $up = false;
    Http::fake(function () use (&$up) { return $up ? Http::response('ok', 200) : Http::response('down', 503); });
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->patch(route('tickets.update', $ticket), ['status' => 'resolved'])->assertSessionHasNoErrors();
    $resolved = WebhookDelivery::sole();
    expect($resolved->status)->toBe('pending')->and($resolved->payload['ticket']['status'])->toBe('resolved');

    // The customer answers before H-Mate is back up, which opens the ticket again.
    Carbon::setTestNow('2027-01-10 09:00:30');
    $this->withToken($this->key)->postJson("/api/v1/tickets/{$ticket->number}/messages", ['body' => 'Still broken'])
        ->assertCreated()->assertJsonPath('ticket.updated_at', '2027-01-10T09:00:30+00:00');

    $up = true;
    Carbon::setTestNow('2027-01-10 09:01:00');
    $this->artisan('webhooks:retry')->assertSuccessful();

    Http::assertSent(fn (HttpRequest $r) => $r['delivery_id'] === $resolved->id
        && $r['ticket']['status'] === 'open'
        && $r['ticket']['updated_at'] === '2027-01-10T09:00:30+00:00');
    expect($resolved->fresh()->status)->toBe('delivered');
    Carbon::setTestNow();
});

test('retiring an installation stops its waiting deliveries, and it gets no test or retry', function () {
    Http::fake(['north.example.test/*' => Http::response('down', 503)]);
    postTicket($this);
    $this->actingAs($this->agent)->post(route('tickets.reply', Ticket::sole()), ['body' => 'Hello', 'internal' => 0]);
    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe('pending');

    $this->actingAs(User::factory()->create(['role' => 'technical']))->put(route('installations.update', $this->installation), [
        'client_id' => $this->client->id, 'name' => 'North H-Mate', 'instance_id' => 'hm-north-01', 'status' => 'retired',
        'webhook_url' => 'https://north.example.test/api/hub/webhook',
    ])->assertSessionHasNoErrors();
    $delivery->refresh();
    expect($delivery->status)->toBe('failed')
        ->and($delivery->next_attempt_at)->toBeNull()
        ->and($delivery->last_error)->toBe('Installation retired.');

    $this->post(route('installations.ping', $this->installation))->assertSessionHas('error');
    $this->post(route('webhook-deliveries.retry', $delivery))->assertSessionHas('error');
    Http::assertSentCount(1);
    expect(WebhookDelivery::count())->toBe(1)->and($delivery->fresh()->status)->toBe('failed');
});

test('a delivery waiting for a retry gives up when its installation is retired', function () {
    Http::fake(['north.example.test/*' => Http::response('down', 503)]);
    postTicket($this);
    $this->actingAs($this->agent)->post(route('tickets.reply', Ticket::sole()), ['body' => 'Hello', 'internal' => 0]);
    $this->installation->update(['status' => 'retired']);

    $this->travel(2)->minutes();
    $this->artisan('webhooks:retry')->assertSuccessful();

    Http::assertSentCount(1);
    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe('failed')
        ->and($delivery->next_attempt_at)->toBeNull()
        ->and($delivery->last_error)->toBe('Installation retired.');
});

test('a delivered webhook is not sent again by hand', function () {
    Http::fake(['north.example.test/*' => Http::response('ok', 200)]);
    postTicket($this);
    $this->actingAs($this->agent)->post(route('tickets.reply', Ticket::sole()), ['body' => 'Hello', 'internal' => 0]);
    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe('delivered');

    $this->actingAs(User::factory()->create(['role' => 'technical']))
        ->post(route('webhook-deliveries.retry', $delivery))->assertSessionHas('success', 'Already delivered; not sent again.');
    Http::assertSentCount(1);
    expect($delivery->fresh()->attempts)->toBe(1);
});

test('the every-minute retry does not pick up a delivery while it is still being sent', function () {
    $calls = 0;
    Http::fake(function () use (&$calls) {
        // The scheduler runs while H-Mate is still answering the first request.
        if (++$calls === 1) {
            TicketWebhooks::retryDue();
        }

        return Http::response('ok', 200);
    });
    postTicket($this);
    $this->actingAs($this->agent)->post(route('tickets.reply', Ticket::sole()), ['body' => 'Hello', 'internal' => 0]);

    expect($calls)->toBe(1)
        ->and(WebhookDelivery::sole()->attempts)->toBe(1)
        ->and(WebhookDelivery::sole()->status)->toBe('delivered');

    // The same for a retry by hand.
    $delivery = WebhookDelivery::sole();
    $delivery->forceFill(['status' => 'failed', 'next_attempt_at' => null])->save();
    $calls = 0;
    $this->actingAs(User::factory()->create(['role' => 'technical']))->post(route('webhook-deliveries.retry', $delivery))->assertSessionHas('success');
    expect($calls)->toBe(1)->and($delivery->fresh()->attempts)->toBe(2);
});

test('a ticket is stored and acknowledged even when the notification email cannot be sent', function () {
    Exceptions::fake();
    config([
        'tickets.notify' => ['support@jct.test'],
        'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1,
    ]);

    postTicket($this)->assertCreated();

    expect(Ticket::count())->toBe(1);
    Exceptions::assertReported(TransportException::class);
});

test('attachment fields sent as arrays get a 422, not a server error', function () {
    postTicket($this, ['attachments' => [['name' => ['a.txt'], 'content_base64' => base64_encode('x')]]])
        ->assertStatus(422)->assertJsonValidationErrors('attachments.0.name');
    postTicket($this, ['attachments' => [['name' => 'a.txt', 'content_base64' => ['x']]]])
        ->assertStatus(422)->assertJsonValidationErrors('attachments.0.content_base64');

    postTicket($this)->assertCreated();
    $this->withToken($this->key)->postJson('/api/v1/tickets/HM-1001/messages', ['body' => 'x', 'attachments' => [['name' => ['a.txt'], 'content_base64' => ['x']]]])
        ->assertStatus(422)->assertJsonValidationErrors(['attachments.0.name', 'attachments.0.content_base64']);
});

// The parallel request stores its row after this one's "already stored?" check and before its
// transaction starts. (A model `creating` listener would insert inside that transaction, and the
// failed insert would roll the competing row back with it.)
function parallelRequestStores(Closure $insert): void
{
    $done = false;
    DB::beforeStartingTransaction(function () use (&$done, $insert) {
        if (! $done) {
            $done = true;
            $insert();
        }
    });
}

test('a ticket or message stored by a parallel retry is returned, not a server error', function () {
    parallelRequestStores(fn () => DB::table('tickets')->insert([
        'number' => 'T-RACE-1', 'client_id' => $this->client->id, 'installation_id' => $this->installation->id,
        'external_id' => 'HM-1001', 'source' => 'hmate', 'subject' => 'Sent twice at once',
        'priority' => 'high', 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
    ]));
    postTicket($this)->assertOk()->assertJsonPath('number', 'T-RACE-1');
    $ticket = Ticket::sole();
    expect($ticket->messages()->count())->toBe(0);

    parallelRequestStores(fn () => DB::table('ticket_messages')->insert([
        'ticket_id' => $ticket->id, 'author_type' => 'customer', 'body' => 'Still broken', 'external_id' => 'MSG-7',
        'is_internal' => false, 'created_at' => now(), 'updated_at' => now(),
    ]));
    $this->withToken($this->key)->postJson("/api/v1/tickets/{$ticket->number}/messages", ['body' => 'Still broken', 'external_id' => 'MSG-7'])
        ->assertOk()->assertJsonPath('external_id', 'MSG-7');
    expect($ticket->messages()->count())->toBe(1);
});

test('a Windows path in an attachment name keeps only the file name, and the file downloads', function () {
    postTicket($this, ['attachments' => [['name' => 'C:\\HMate\\logs\\error.txt', 'content_base64' => base64_encode('E2 at 10:00')]]])
        ->assertCreated();
    $attachment = Ticket::sole()->messages()->sole()->attachments()->sole();
    expect($attachment->original_name)->toBe('error.txt');

    $this->actingAs($this->agent)->get(route('attachments.download', $attachment))->assertOk()->assertDownload('error.txt');
});

test('support can retry a reply delivery from the ticket page', function () {
    $up = false;
    Http::fake(function () use (&$up) {
        if (! $up) {
            return Http::response('down', 503);
        }
        TicketWebhooks::retryDue(); // the scheduler runs while this retry is being sent

        return Http::response('ok', 200);
    });
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), ['body' => 'Hello', 'internal' => 0]);
    $delivery = WebhookDelivery::sole();
    $retry = route('tickets.deliveries.retry', [$ticket, $delivery]);

    $this->get(route('tickets.show', $ticket))->assertOk()->assertSee($retry, false);
    $this->post(route('webhook-deliveries.retry', $delivery))->assertForbidden(); // support has no installation access

    $up = true;
    $this->post($retry)->assertRedirect(route('tickets.show', $ticket))->assertSessionHas('success', 'Delivered.');
    Http::assertSentCount(2);
    expect($delivery->fresh()->status)->toBe('delivered');
    $this->get(route('tickets.show', $ticket))->assertDontSee($retry, false);
    $this->post($retry)->assertSessionHas('success', 'Already delivered; not sent again.');
    Http::assertSentCount(2);

    // Only a delivery of this ticket, and only for users who work tickets.
    postTicket($this, ['external_id' => 'HM-2002']);
    $this->post(route('tickets.deliveries.retry', [Ticket::where('external_id', 'HM-2002')->sole(), $delivery]))->assertNotFound();
    $this->actingAs(User::factory()->create(['role' => 'viewer']))->post($retry)->assertForbidden();
});

test('H-Mate reading a ticket gets each attachment\'s type and a signed download link', function () {
    Http::fake(['north.example.test/*' => Http::response('ok', 200)]);
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), [
        'body' => 'Steps attached', 'internal' => 0,
        'files' => [\Illuminate\Http\UploadedFile::fake()->create('steps.pdf', 20, 'application/pdf')],
    ])->assertSessionHasNoErrors();
    auth()->logout();

    $attachment = $this->withToken($this->key)->getJson("/api/v1/tickets/{$ticket->number}")->assertOk()->json('messages.1.attachments.0');
    expect($attachment['name'])->toBe('steps.pdf')
        ->and($attachment['mime_type'])->toBe('application/pdf')
        ->and($attachment['url'] ?? null)->toBeString();
    $this->get($attachment['url'])->assertOk()->assertDownload('steps.pdf');
});

test('the automatic change to In Progress on the first reply is in the history', function () {
    Http::fake(['north.example.test/*' => Http::response('ok', 200)]);
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), ['body' => 'On it', 'internal' => 0]);

    $entry = Activity::where('log_name', 'tickets')->where('description', 'Status: New → In Progress')->sole();
    expect($entry->causer_id)->toBe($this->agent->id)
        ->and($entry->properties['field'])->toBe('status')
        ->and($entry->properties['to'])->toBe('in_progress');
    $this->get(route('tickets.show', $ticket))->assertSee('Status: New → In Progress');

    $this->post(route('tickets.reply', $ticket), ['body' => 'Again', 'internal' => 0]);
    expect(Activity::where('log_name', 'tickets')->where('description', 'like', 'Status:%')->count())->toBe(1);
});

test('delivery tries on the ticket page agree with the number', function () {
    Http::fake(['north.example.test/*' => Http::response('down', 503)]);
    postTicket($this);
    $ticket = Ticket::sole();
    $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), ['body' => 'Hello', 'internal' => 0]);
    $this->get(route('tickets.show', $ticket))->assertSee('Pending (1 try)')->assertDontSee('1 tries');

    $this->travel(2)->minutes();
    $this->artisan('webhooks:retry');
    $this->get(route('tickets.show', $ticket))->assertSee('Pending (2 tries)');
});

test('a webhook host that does not resolve, and any localhost name, is refused', function () {
    // curl would look an unresolved host up again on its own, unpinned.
    TicketWebhooks::$resolver = fn () => [];
    expect(TicketWebhooks::allowsUrl('https://gone.example.test/hook'))->toBeFalse();

    // Refused by name, whatever DNS says: curl maps *.localhost to 127.0.0.1 itself.
    TicketWebhooks::$resolver = fn () => ['93.184.215.14'];
    expect(TicketWebhooks::allowsUrl('http://hub-test.localhost:18089/hook'))->toBeFalse()
        ->and(TicketWebhooks::allowsUrl('https://localhost./hook'))->toBeFalse()
        ->and(TicketWebhooks::allowsUrl('https://north.example.test/hook'))->toBeTrue();

    config(['tickets.webhook_allow_private' => true]);
    TicketWebhooks::$resolver = fn () => [];
    expect(TicketWebhooks::allowsUrl('http://hub-test.localhost:18089/hook'))->toBeTrue();
});

test('a delivery sent by hand while the scheduled retry has it in its list is not sent twice', function () {
    $up = false;
    Http::fake(function () use (&$up) { return $up ? Http::response('ok', 200) : Http::response('down', 503); });
    postTicket($this);
    $this->actingAs($this->agent)->post(route('tickets.reply', Ticket::sole()), ['body' => 'Hello', 'internal' => 0]);
    WebhookDelivery::query()->update(['next_attempt_at' => now()->subMinute()]);
    Http::assertSentCount(1);

    // The scheduled run loaded the due list; before it reaches this row, staff retry it by hand.
    $listCopy = WebhookDelivery::sole();
    $pageCopy = WebhookDelivery::sole();
    $up = true;
    expect(TicketWebhooks::retryByHand($pageCopy))->toBe(['success', 'Delivered.']);
    Http::assertSentCount(2);

    expect(TicketWebhooks::attempt($listCopy))->toBeFalse();
    // A second click from a page loaded before the first finished.
    expect($listCopy->status)->toBe('pending')
        ->and(TicketWebhooks::retryByHand($listCopy))->toBe(['success', 'Already delivered; not sent again.']);
    Http::assertSentCount(2);
    expect(WebhookDelivery::sole())->status->toBe('delivered')->attempts->toBe(2);
});

test('a second click, or Retry now during a scheduled try, does not send while the first try is still waiting', function () {
    $up = false;
    $during = null;
    $sends = 0;
    Http::fake(function () use (&$up, &$during, &$sends) {
        $sends++;
        if ($up && $during) {
            // Runs while this try is still waiting for H-Mate's answer.
            [$run, $during] = [$during, null];
            $run();
        }

        return $up ? Http::response('ok', 200) : Http::response('down', 503);
    });
    postTicket($this);
    $this->actingAs($this->agent)->post(route('tickets.reply', Ticket::sole()), ['body' => 'Hello', 'internal' => 0]);
    expect($sends)->toBe(1);
    $up = true;

    $second = null;
    $during = function () use (&$second) { $second = TicketWebhooks::retryByHand(WebhookDelivery::sole()); };
    expect(TicketWebhooks::retryByHand(WebhookDelivery::sole()))->toBe(['success', 'Delivered.'])
        ->and($second)->toBe(['success', 'Already being sent; check again in a minute.'])
        ->and($sends)->toBe(2);

    // The scheduled retry is sending; staff press Retry now.
    WebhookDelivery::query()->update(['status' => 'pending', 'next_attempt_at' => now()->subMinute()]);
    $during = function () use (&$second) { $second = TicketWebhooks::retryByHand(WebhookDelivery::sole()); };
    expect(TicketWebhooks::retryDue())->toBe(1)
        ->and($second)->toBe(['success', 'Already being sent; check again in a minute.'])
        ->and($sends)->toBe(3);
});

test('a webhook host written with a final dot is pinned under that exact name', function () {
    TicketWebhooks::$resolver = fn () => ['93.184.215.14'];
    $options = (new ReflectionMethod(TicketWebhooks::class, 'curlOptions'))->invoke(null, 'https://north.example.test./hook');
    expect($options[CURLOPT_RESOLVE])->toBe(['north.example.test.:443:93.184.215.14']);
});

test('an IP address written with a final dot is refused, since curl would look it up as a name', function () {
    expect(TicketWebhooks::allowsUrl('https://93.184.215.14/hook'))->toBeTrue()
        ->and(TicketWebhooks::allowsUrl('https://93.184.215.14./hook'))->toBeFalse();
});
