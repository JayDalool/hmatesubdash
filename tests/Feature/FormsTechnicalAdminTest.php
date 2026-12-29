<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VaultCredential;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

// Add/edit forms for products, users, installations, backups, the credential vault and live access
// in the shared form pattern (components/form/*).

function ftaUser(string $role, array $granted = []): User
{
    return User::factory()->role($role)->create(['granted_permissions' => $granted ?: null]);
}

function ftaXpath($response, string $query): DOMNodeList
{
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());

    return (new DOMXPath($dom))->query($query);
}

function ftaAttr($response, string $query, string $attribute): ?string
{
    $node = ftaXpath($response, $query)->item(0);

    return $node && $node->hasAttribute($attribute) ? $node->getAttribute($attribute) : null;
}

// The links in the error summary, each checked to go to one element on the page.
function ftaSummaryTargets($response): array
{
    $targets = collect(ftaXpath($response, "//div[@role='alert']//a[starts-with(@href, '#')]"))
        ->map(fn ($a) => substr($a->getAttribute('href'), 1))->all();
    foreach ($targets as $id) {
        expect(ftaXpath($response, "//*[@id='{$id}']")->length)->toBe(1, "#{$id} is not on the page");
    }

    return $targets;
}

// A field in error: aria-invalid, and described by its error message, which is on the page.
function ftaExpectInvalid($response, string $id): void
{
    expect(ftaAttr($response, "//*[@id='{$id}']", 'aria-invalid'))->toBe('true', "#{$id} is not marked invalid")
        ->and(ftaAttr($response, "//*[@id='{$id}']", 'aria-describedby'))->toContain("{$id}-error")
        ->and(ftaXpath($response, "//*[@id='{$id}-error']")->length)->toBe(1);
}

function ftaSelected($response, string $id): ?string
{
    return ftaAttr($response, "//select[@id='{$id}']/option[@selected]", 'value');
}

// ---------------------------------------------------------------- Products

test('Add product and Edit product use the form pattern and only products.manage opens them', function () {
    $product = Product::create(['name' => 'Lab Link', 'code' => 'LABLINK', 'description' => 'Sends results', 'is_active' => false]);

    foreach ([ftaUser('admin'), ftaUser('staff', ['products.manage'])] as $user) {
        $this->actingAs($user);
        $page = $this->get(route('products.create'))->assertOk()
            ->assertSeeInOrder(['Add product', 'Product', 'Name', 'Code', 'optional', 'Description', 'optional', 'Status', 'Active', 'Cancel', 'Save product']);
        expect(ftaXpath($page, "//form[@action='" . route('products.store') . "']//input[@id='name'][@name='name'][@required]")->length)->toBe(1)
            ->and(ftaXpath($page, "//input[@id='code'][@required]")->length)->toBe(0)
            ->and(ftaAttr($page, "//input[@id='code']", 'aria-describedby'))->toBe('code-help')
            // A new product starts active.
            ->and(ftaXpath($page, "//input[@id='is_active'][@type='checkbox'][@name='is_active'][@value='1'][@checked]")->length)->toBe(1);

        $page = $this->get(route('products.edit', $product))->assertOk()
            ->assertSeeInOrder(['Edit Lab Link', 'Product', 'Name', 'Code', 'Description', 'Status', 'Active', 'Save changes', 'Delete product']);
        expect(ftaAttr($page, "//input[@id='name']", 'value'))->toBe('Lab Link')
            ->and(ftaXpath($page, "//input[@id='code'][@required]")->item(0)->getAttribute('value'))->toBe('LABLINK')
            ->and(trim(ftaXpath($page, "//textarea[@id='description']")->item(0)->textContent))->toBe('Sends results')
            ->and(ftaXpath($page, "//input[@id='is_active'][@checked]")->length)->toBe(0)
            ->and(ftaAttr($page, "//form[.//input[@name='_method'][@value='PUT']]", 'action'))->toBe(route('products.update', $product));
        // The delete is unchanged: same route and confirm.
        $page->assertSee('action="' . route('products.destroy', $product) . '" class="mt-3"', false)->assertSee("confirm('Delete this product?')", false);
    }

    foreach (['staff', 'technical', 'support', 'viewer'] as $role) {
        $this->actingAs(ftaUser($role));
        $this->get(route('products.create'))->assertForbidden();
        $this->get(route('products.edit', $product))->assertForbidden();
    }
});

test('a refused product save keeps what was typed, marks the field and links to it from the summary', function () {
    $product = Product::create(['name' => 'Lab Link', 'code' => 'LABLINK', 'is_active' => true]);
    $this->actingAs(ftaUser('admin'));

    // Active unticked sends nothing; the refused page keeps it unticked.
    $this->from(route('products.create'))->post(route('products.store'), ['name' => '', 'code' => 'LAB <b>', 'description' => 'Results to the clinic'])
        ->assertRedirect(route('products.create'))->assertSessionHasErrors(['name' => 'The name field is required.']);
    $page = $this->get(route('products.create'))->assertOk()->assertSeeText('The product was not saved.')->assertDontSee('LAB <b>', false);
    expect(ftaSummaryTargets($page))->toBe(['name'])
        ->and(ftaAttr($page, "//input[@id='code']", 'value'))->toBe('LAB <b>')
        ->and(ftaAttr($page, "//input[@id='code']", 'aria-invalid'))->toBeNull()
        ->and(trim(ftaXpath($page, "//textarea[@id='description']")->item(0)->textContent))->toBe('Results to the clinic')
        ->and(ftaXpath($page, "//input[@id='is_active'][@checked]")->length)->toBe(0);
    ftaExpectInvalid($page, 'name');

    // Readable names in messages.
    $this->post(route('products.store'), ['name' => 'Spare', 'is_active' => 'maybe'])
        ->assertSessionHasErrors(['is_active' => 'The active field must be true or false.']);

    $this->from(route('products.edit', $product))->put(route('products.update', $product), ['name' => 'Lab Link 2', 'code' => ''])
        ->assertRedirect(route('products.edit', $product))->assertSessionHasErrors(['code' => 'The code field is required.']);
    $page = $this->get(route('products.edit', $product))->assertOk()->assertSeeText('The product was not saved.');
    expect(ftaSummaryTargets($page))->toBe(['code'])
        ->and(ftaAttr($page, "//input[@id='name']", 'value'))->toBe('Lab Link 2')
        ->and(ftaXpath($page, "//input[@id='is_active'][@checked]")->length)->toBe(0);
    ftaExpectInvalid($page, 'code');
    expect($product->fresh()->only('name', 'is_active'))->toBe(['name' => 'Lab Link', 'is_active' => true]);

    // A valid save still goes to the list.
    $this->post(route('products.store'), ['name' => 'HR Mate', 'is_active' => '1'])->assertRedirect(route('products.index'));
    expect(Product::where('name', 'HR Mate')->value('code'))->toBe('HR_MATE');
    $this->put(route('products.update', $product), ['name' => 'Lab Link', 'code' => 'LABLINK'])->assertRedirect(route('products.index'));
    expect($product->fresh()->is_active)->toBeFalse();
});

// ---------------------------------------------------------------- Users

test('Add user and Edit user use the form pattern and only users.manage opens them', function () {
    $admin = ftaUser('admin');
    $staff = ftaUser('staff', ['credentials.view']);
    $this->actingAs($admin);

    $page = $this->get(route('users.create'))->assertOk()
        ->assertSeeInOrder(['Add user', 'Account', 'Name', 'Email', 'Password', 'At least 8 characters.', 'Confirm password', 'Role', 'Cancel', 'Create user']);
    foreach (['password', 'password_confirmation'] as $id) {
        expect(ftaXpath($page, "//input[@id='{$id}'][@name='{$id}'][@type='password'][@required][@autocomplete='new-password']")->length)->toBe(1)
            ->and(ftaAttr($page, "//input[@id='{$id}']", 'value'))->toBeNull();
    }
    expect(ftaSelected($page, 'role'))->toBe('viewer')
        ->and(collect(ftaXpath($page, "//select[@id='role']/option"))->map->getAttribute('value')->all())->toBe(array_keys(config('permissions.roles')));

    $page = $this->get(route('users.edit', $staff))->assertOk()
        ->assertSeeInOrder(['Edit ' . $staff->name, 'Account', 'Password', 'optional', 'New password', 'Confirm new password', 'Role',
            "Changing the role resets this user's individual permissions", 'Individual permissions', 'Save changes'])
        ->assertDontSee('This is your own account');
    $boxes = ftaXpath($page, "//input[@type='checkbox'][@name='permissions[]']");
    expect($boxes->length)->toBe(count(config('permissions.permissions')))
        ->and($boxes->item(0)->getAttribute('id'))->toBe('permissions')
        ->and(collect($boxes)->filter->hasAttribute('checked')->map->getAttribute('value')->values()->all())->toBe($staff->effectivePermissions())
        ->and(collect($boxes)->filter->hasAttribute('disabled')->count())->toBe(0)
        ->and(ftaSelected($page, 'role'))->toBe('staff')
        ->and(ftaXpath($page, "//select[@id='role'][@disabled]")->length)->toBe(0)
        ->and(ftaXpath($page, "//input[@id='password'][@required]")->length)->toBe(0);

    // Your own role and permissions are read-only.
    $page = $this->get(route('users.edit', $admin))->assertOk()->assertSee('This is your own account. Another admin has to change your role or permissions.');
    expect(ftaXpath($page, "//select[@id='role'][@disabled]")->length)->toBe(1)
        ->and(ftaXpath($page, "//input[@name='permissions[]'][not(@disabled)]")->length)->toBe(0);

    foreach (['staff', 'technical', 'support', 'viewer'] as $role) {
        $this->actingAs(ftaUser($role));
        $this->get(route('users.create'))->assertForbidden();
        $this->get(route('users.edit', $staff))->assertForbidden();
    }
});

test('a refused user save keeps what was typed but never the password, and the access rules stay', function () {
    $admin = ftaUser('admin');
    $staff = ftaUser('staff');
    $this->actingAs($admin);

    $this->from(route('users.create'))->post(route('users.store'), [
        'name' => 'New Tech', 'email' => 'not-an-email', 'role' => 'technical',
        'password' => 'a-long-password-123', 'password_confirmation' => 'something-else-456',
    ])->assertRedirect(route('users.create'))->assertSessionHasErrors(['email', 'password' => 'The password field confirmation does not match.']);
    $page = $this->get(route('users.create'))->assertOk()->assertSeeText('The user was not saved.')
        ->assertDontSee('a-long-password-123')->assertDontSee('something-else-456');
    expect(ftaSummaryTargets($page))->toBe(['email', 'password'])
        ->and(ftaAttr($page, "//input[@id='name']", 'value'))->toBe('New Tech')
        ->and(ftaAttr($page, "//input[@id='email']", 'value'))->toBe('not-an-email')
        ->and(ftaSelected($page, 'role'))->toBe('technical')
        ->and(ftaAttr($page, "//input[@id='password']", 'value'))->toBeNull();
    ftaExpectInvalid($page, 'email');
    ftaExpectInvalid($page, 'password');

    // The boxes come back as they were sent, also with none ticked.
    $this->from(route('users.edit', $staff))->put(route('users.update', $staff), [
        'name' => $staff->name, 'email' => 'bad', 'role' => 'staff', 'permissions' => ['clients.view', 'backups.view'],
    ])->assertSessionHasErrors('email');
    $page = $this->get(route('users.edit', $staff))->assertOk();
    expect(collect(ftaXpath($page, "//input[@name='permissions[]'][@checked]"))->map->getAttribute('value')->all())->toBe(['clients.view', 'backups.view']);
    ftaExpectInvalid($page, 'email');

    $this->from(route('users.edit', $staff))->put(route('users.update', $staff), ['name' => '', 'email' => $staff->email, 'role' => 'staff'])
        ->assertSessionHasErrors('name');
    $page = $this->get(route('users.edit', $staff))->assertOk();
    expect(ftaXpath($page, "//input[@name='permissions[]'][@checked]")->length)->toBe(0)
        ->and(ftaSummaryTargets($page))->toBe(['name']);

    // Your own boxes are not sent, so they keep showing what you can do.
    $this->from(route('users.edit', $admin))->put(route('users.update', $admin), ['name' => $admin->name, 'email' => 'bad'])->assertSessionHasErrors('email');
    $page = $this->get(route('users.edit', $admin))->assertOk();
    expect(ftaXpath($page, "//input[@name='permissions[]'][@checked]")->length)->toBe(count(config('permissions.permissions')))
        ->and(ftaSelected($page, 'role'))->toBe('admin');

    // A permission that does not exist reads as one, in the summary and at the boxes.
    $this->from(route('users.edit', $staff))->put(route('users.update', $staff), [
        'name' => $staff->name, 'email' => $staff->email, 'role' => 'staff', 'permissions' => ['clients.view', 'no.such'],
    ])->assertSessionHasErrors(['permissions.1' => 'The selected permission is invalid.']);
    $page = $this->get(route('users.edit', $staff))->assertOk()->assertSeeText('The user was not saved.');
    expect(trim(ftaXpath($page, "//p[@id='permissions-error']")->item(0)->textContent))->toBe('The selected permission is invalid.')
        ->and(ftaAttr($page, '//fieldset', 'aria-describedby'))->toBe('permissions-error');

    // Valid saves still go to the list and are logged without the password.
    $logged = Activity::where('log_name', 'users')->count();
    $this->post(route('users.store'), [
        'name' => 'New Tech', 'email' => 'new.tech@example.com', 'role' => 'technical',
        'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123',
    ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));
    $this->put(route('users.update', $staff), [
        'name' => $staff->name, 'email' => $staff->email, 'role' => 'support',
        'password' => 'another-password-789', 'password_confirmation' => 'another-password-789',
    ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));
    expect($staff->fresh()->role)->toBe('support')
        ->and(Activity::where('log_name', 'users')->count())->toBe($logged + 3)
        ->and(json_encode(Activity::where('log_name', 'users')->get()->pluck('properties')))->not->toContain('password-');
});

// ---------------------------------------------------------------- Installations

test('Add installation and Edit installation use the form pattern, show no key or secret, and only installations.manage opens them', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $installation = Installation::create(['client_id' => $cedar->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active', 'ram_gb' => 16]);
    $key = $installation->issueApiKey();
    $secret = $installation->issueWebhookSecret();

    foreach (['admin', 'technical'] as $role) {
        $this->actingAs(ftaUser($role));
        $page = $this->get(route('installations.create', ['client_id' => $cedar->id]))->assertOk()
            ->assertSeeText('An API key and webhook secret are created when you save. They are shown once.')
            ->assertSeeInOrder(['Add installation', 'Installation', 'Name', 'Installation id', 'Status', 'Product', 'Notes',
                'Client', 'Branch', 'Webhook', 'Webhook URL', 'Server profile', 'Do not put passwords here.', 'Technical notes', 'Cancel', 'Create installation']);
        expect(ftaSelected($page, 'client_id'))->toBe((string) $cedar->id)
            ->and(ftaXpath($page, "//form[@action='" . route('installations.store') . "']//input[@id='instance_id'][@required]")->length)->toBe(1)
            ->and(ftaXpath($page, "//input[@id='ram_gb'][@type='number']")->length)->toBe(1);

        $page = $this->get(route('installations.edit', $installation))->assertOk()
            ->assertSeeInOrder(['Edit Main', 'Installation', 'Client', 'Webhook', 'Server profile', 'Save changes'])
            ->assertDontSeeText('They are shown once.')
            ->assertDontSee($key)->assertDontSee($secret)->assertDontSee($installation->api_key_hash);
        expect(ftaAttr($page, "//input[@id='instance_id']", 'value'))->toBe('hm-1')
            ->and(ftaAttr($page, "//input[@id='ram_gb']", 'value'))->toBe('16')
            ->and(ftaSelected($page, 'client_id'))->toBe((string) $cedar->id)
            ->and(ftaAttr($page, "//a[.='Cancel']", 'href'))->toBe(route('installations.show', $installation))
            ->and(ftaAttr($page, "//form[.//input[@name='_method'][@value='PUT']]", 'action'))->toBe(route('installations.update', $installation));
    }

    foreach (['staff', 'support', 'viewer'] as $role) {
        $this->actingAs(ftaUser($role));
        $this->get(route('installations.create'))->assertForbidden();
        $this->get(route('installations.edit', $installation))->assertForbidden();
    }
});

test('a refused installation save keeps what was typed and names the fields as the form does', function () {
    $cedar = Client::factory()->create();
    $north = Branch::create(['client_id' => $cedar->id, 'name' => 'North']);
    $elsewhere = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'Elsewhere']);
    $this->actingAs(ftaUser('technical'));

    $this->from(route('installations.create'))->post(route('installations.store'), [
        'client_id' => '', 'branch_id' => $north->id, 'name' => 'Main <b>', 'instance_id' => '', 'status' => 'active',
        'webhook_url' => 'not a url', 'ram_gb' => 'lots', 'server_name' => 'SRV-01',
    ])->assertRedirect(route('installations.create'))->assertSessionHasErrors([
        'client_id' => 'The client field is required.',
        'instance_id' => 'The installation id field is required.',
        'webhook_url' => 'The webhook URL field must be a valid URL.',
        'ram_gb' => 'The RAM (GB) field must be an integer.',
    ]);
    $page = $this->get(route('installations.create'))->assertOk()->assertSeeText('The installation was not saved.')->assertDontSee('Main <b>', false);
    // Without a client the branch cannot be checked against it either.
    expect(ftaSummaryTargets($page))->toBe(['instance_id', 'client_id', 'branch_id', 'webhook_url', 'ram_gb'])
        ->and(ftaAttr($page, "//input[@id='name']", 'value'))->toBe('Main <b>')
        ->and(ftaAttr($page, "//input[@id='server_name']", 'value'))->toBe('SRV-01')
        ->and(ftaAttr($page, "//input[@id='ram_gb']", 'value'))->toBe('lots')
        ->and(ftaAttr($page, "//input[@id='webhook_url']", 'aria-describedby'))->toBe('webhook_url-help webhook_url-error');
    foreach (['instance_id', 'client_id', 'branch_id', 'webhook_url', 'ram_gb'] as $id) {
        ftaExpectInvalid($page, $id);
    }
    // The branch list is drawn by Alpine; the chosen branch comes back in its :selected.
    $page->assertSee("String(b.id) === '{$north->id}'", false);

    $this->post(route('installations.store'), ['client_id' => $cedar->id, 'branch_id' => $elsewhere->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active', 'product_id' => 999])
        ->assertSessionHasErrors(['branch_id' => 'The selected branch is invalid.', 'product_id' => 'The selected product is invalid.']);

    // Valid saves still go to the installation page; a new one shows its key and secret there once.
    $this->post(route('installations.store'), ['client_id' => $cedar->id, 'branch_id' => $north->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active', 'environment' => 'production'])
        ->assertSessionHasNoErrors()->assertSessionHas('issued')->assertRedirect(route('installations.show', Installation::sole()));
    $installation = Installation::sole();
    $this->put(route('installations.update', $installation), ['client_id' => $cedar->id, 'branch_id' => '', 'name' => 'Main clinic', 'instance_id' => 'hm-1', 'status' => 'active'])
        ->assertSessionHasNoErrors()->assertRedirect(route('installations.show', $installation));
    expect($installation->fresh()->only('name', 'branch_id'))->toBe(['name' => 'Main clinic', 'branch_id' => null]);
});

// ---------------------------------------------------------------- Backups

test('Add backup and Edit backup use the form pattern, ask the status only when adding, and need backups.edit', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $target = BackupTarget::create(['client_id' => $cedar->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24, 'location' => 'Rack 2']);

    foreach ([ftaUser('admin'), ftaUser('technical'), ftaUser('support', ['backups.edit'])] as $user) {
        $this->actingAs($user);
        $page = $this->get(route('backups.create', ['client_id' => $cedar->id]))->assertOk()
            ->assertSeeInOrder(['Add backup', 'Client', 'Branch', 'Installation', 'Backup', 'Name', 'Type', 'Schedule', 'Expected every (hours)',
                'Out of date when the last success is older than this plus ' . config('backups.grace_hours') . ' hours.',
                'Current status', 'Details', 'optional', 'Storage location', 'Capacity (GB)', 'Configuration', 'Notes', 'Cancel', 'Save backup']);
        expect(ftaSelected($page, 'client_id'))->toBe((string) $cedar->id)
            ->and(ftaSelected($page, 'status'))->toBe('pending')
            ->and(ftaAttr($page, "//input[@id='expected_every_hours']", 'value'))->toBe('24');

        $page = $this->get(route('backups.edit', $target))->assertOk()
            ->assertSeeInOrder(['Edit Nightly', 'Client', 'Backup', 'Details', 'Save changes'])->assertDontSeeText('Current status');
        expect(ftaXpath($page, "//*[@name='status']")->length)->toBe(0)
            ->and(ftaAttr($page, "//input[@id='location']", 'value'))->toBe('Rack 2')
            ->and(ftaSelected($page, 'type'))->toBe('nas')
            ->and(ftaAttr($page, "//a[.='Cancel']", 'href'))->toBe(route('backups.show', $target));
    }

    foreach (['staff', 'support', 'viewer'] as $role) {
        $this->actingAs(ftaUser($role));
        $this->get(route('backups.create'))->assertForbidden();
        $this->get(route('backups.edit', $target))->assertForbidden();
    }
});

test('a refused backup save keeps what was typed and names the fields as the form does', function () {
    $cedar = Client::factory()->create();
    $target = BackupTarget::create(['client_id' => $cedar->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24]);
    $this->actingAs(ftaUser('technical'));
    $form = ['client_id' => $cedar->id, 'name' => 'Weekly', 'type' => 'cloud', 'expected_every_hours' => 168, 'status' => 'successful'];

    $this->from(route('backups.create'))->post(route('backups.store'), ['client_id' => '', 'expected_every_hours' => 0, 'capacity_gb' => 4294967296] + $form + ['location' => 'NAS <b>'])
        ->assertRedirect(route('backups.create'))->assertSessionHasErrors([
            'client_id' => 'The client field is required.',
            'expected_every_hours' => 'The expected interval field must be at least 1.',
            'capacity_gb' => 'The capacity (GB) field must not be greater than 4294967295.',
        ]);
    $page = $this->get(route('backups.create'))->assertOk()->assertSeeText('The backup was not saved.')->assertDontSee('NAS <b>', false);
    expect(ftaSummaryTargets($page))->toBe(['client_id', 'expected_every_hours', 'capacity_gb'])
        ->and(ftaAttr($page, "//input[@id='name']", 'value'))->toBe('Weekly')
        ->and(ftaAttr($page, "//input[@id='location']", 'value'))->toBe('NAS <b>')
        ->and(ftaSelected($page, 'type'))->toBe('cloud')
        ->and(ftaSelected($page, 'status'))->toBe('successful');
    foreach (['client_id', 'expected_every_hours', 'capacity_gb'] as $id) {
        ftaExpectInvalid($page, $id);
    }

    $this->post(route('backups.store'), ['status' => 'unknown'] + $form)->assertSessionHasErrors(['status' => 'The selected current status is invalid.']);

    $this->from(route('backups.edit', $target))->put(route('backups.update', $target), ['name' => ''] + $form)
        ->assertSessionHasErrors(['name' => 'The name field is required.']);
    $page = $this->get(route('backups.edit', $target))->assertOk();
    expect(ftaSummaryTargets($page))->toBe(['name'])
        ->and(ftaXpath($page, "//*[@name='status']")->length)->toBe(0)
        ->and(ftaAttr($page, "//input[@id='expected_every_hours']", 'value'))->toBe('168');

    // Valid saves still go to the backup page.
    $this->post(route('backups.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('backups.show', BackupTarget::where('name', 'Weekly')->sole()));
    $this->put(route('backups.update', $target), $form + ['name' => 'Nightly'])->assertSessionHasNoErrors()->assertRedirect(route('backups.show', $target));
    expect($target->fresh()->expected_every_hours)->toBe(168);
});

// ---------------------------------------------------------------- Credential vault

test('Add credential and Edit credential use the form pattern, never fill in the secret, and need credentials.edit', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $credential = new VaultCredential(['client_id' => $cedar->id, 'label' => 'Server administrator', 'kind' => 'server', 'username' => 'administrator']);
    $credential->secret = 'S3cret-Pass!';
    $credential->save();

    foreach (['admin', 'technical'] as $role) {
        $this->actingAs(ftaUser($role));
        $page = $this->get(route('vault.create', ['client_id' => $cedar->id]))->assertOk()
            ->assertSeeInOrder(['Add credential', 'The secret is encrypted when saved.', 'Client', 'Branch', 'Installation',
                'Credential', 'Label', 'Kind', 'Username', 'Host / URL', 'Notes', 'Secret', 'The password, key or token.', 'Cancel', 'Save credential']);
        expect(ftaSelected($page, 'client_id'))->toBe((string) $cedar->id)
            ->and(ftaAttr($page, '//form[@autocomplete]', 'autocomplete'))->toBe('off')
            ->and(ftaXpath($page, "//input[@id='secret'][@name='secret'][@type='password'][@autocomplete='new-password'][@required]")->length)->toBe(1)
            ->and(ftaAttr($page, "//input[@id='username']", 'autocomplete'))->toBe('off');

        $page = $this->get(route('vault.edit', $credential))->assertOk()->assertDontSee('S3cret-Pass!')
            ->assertSeeInOrder(['Edit Server administrator', 'Client', 'Credential', 'Secret', 'New secret', 'optional', 'Leave empty to keep the current one.', 'Save changes', 'Delete credential']);
        expect(ftaXpath($page, "//input[@id='secret'][@type='password'][@autocomplete='new-password'][not(@required)]")->length)->toBe(1)
            ->and(ftaAttr($page, "//input[@id='secret']", 'value'))->toBeNull()
            ->and(ftaAttr($page, "//input[@id='username']", 'value'))->toBe('administrator');
        // The delete keeps its route and confirm.
        $page->assertSee('action="' . route('vault.destroy', $credential) . '"', false)->assertSee("confirm('Delete this credential?')", false);
    }

    foreach (['staff', 'support', 'viewer'] as $role) {
        $this->actingAs(ftaUser($role));
        $this->get(route('vault.create'))->assertForbidden();
        $this->get(route('vault.edit', $credential))->assertForbidden();
    }
});

test('a refused credential save keeps what was typed except the secret, and an empty secret keeps the stored one', function () {
    $cedar = Client::factory()->create();
    $other = Installation::create(['client_id' => Client::factory()->create()->id, 'name' => 'Elsewhere', 'instance_id' => 'hm-9', 'status' => 'active']);
    $this->actingAs(ftaUser('technical'));
    $form = ['client_id' => $cedar->id, 'label' => 'Server administrator', 'kind' => 'database', 'username' => 'sa', 'host' => 'db.example.com'];

    $this->from(route('vault.create'))->post(route('vault.store'), ['label' => '', 'secret' => 'S3cret-Pass!'] + $form)
        ->assertRedirect(route('vault.create'))->assertSessionHasErrors(['label' => 'The label field is required.']);
    $page = $this->get(route('vault.create'))->assertOk()->assertSeeText('The credential was not saved.')->assertDontSee('S3cret-Pass!');
    expect(ftaSummaryTargets($page))->toBe(['label'])
        ->and(ftaAttr($page, "//input[@id='secret']", 'value'))->toBeNull()
        ->and(ftaAttr($page, "//input[@id='username']", 'value'))->toBe('sa')
        ->and(ftaSelected($page, 'kind'))->toBe('database')
        ->and(ftaSelected($page, 'client_id'))->toBe((string) $cedar->id);
    ftaExpectInvalid($page, 'label');

    $this->from(route('vault.create'))->post(route('vault.store'), ['client_id' => '', 'installation_id' => $other->id] + $form)
        ->assertSessionHasErrors(['client_id' => 'The client field is required.', 'secret' => 'The secret field is required.']);
    $page = $this->get(route('vault.create'))->assertOk();
    expect(ftaSummaryTargets($page))->toBe(['client_id', 'installation_id', 'secret']);
    ftaExpectInvalid($page, 'secret');
    $this->post(route('vault.store'), ['installation_id' => $other->id, 'secret' => 'x'] + $form)
        ->assertSessionHasErrors(['installation_id' => 'The selected installation is invalid.']);

    // A valid save goes back to the vault list for the client; an empty secret on edit keeps the stored one.
    $this->post(route('vault.store'), ['secret' => 'S3cret-Pass!'] + $form)->assertRedirect(route('vault.index', ['client_id' => $cedar->id]));
    $credential = VaultCredential::sole();
    $this->from(route('vault.edit', $credential))->put(route('vault.update', $credential), ['label' => '', 'secret' => 'N3w-Secret!'] + $form)->assertSessionHasErrors('label');
    $page = $this->get(route('vault.edit', $credential))->assertOk()->assertDontSee('N3w-Secret!')->assertDontSee('S3cret-Pass!');
    expect(ftaSummaryTargets($page))->toBe(['label']);
    $this->put(route('vault.update', $credential), ['label' => 'Database sa', 'secret' => ''] + $form)->assertRedirect(route('vault.index', ['client_id' => $cedar->id]));
    expect($credential->fresh()->secret)->toBe('S3cret-Pass!')->and($credential->fresh()->label)->toBe('Database sa');
});

// ---------------------------------------------------------------- Live access

test('Request access uses the form pattern, keeps the client and ticket prefill, and needs access.request', function () {
    Mail::fake();
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $branch = Branch::create(['client_id' => $cedar->id, 'name' => 'North']);
    $ticket = new Ticket(['client_id' => $cedar->id, 'branch_id' => $branch->id, 'source' => 'manual', 'subject' => 'Slow', 'priority' => 'high', 'status' => 'open']);
    $ticket->forceFill(['number' => Ticket::nextNumber(), 'client_id' => $cedar->id])->save();

    foreach (['admin', 'technical', 'support'] as $role) {
        $user = ftaUser($role);
        $this->actingAs($user);
        $page = $this->get(route('access.create', ['client_id' => $cedar->id]))->assertOk()
            ->assertSeeText('A senior administrator approves the request. Access is only for this customer, this task and the approved time.')
            ->assertSeeInOrder(['Request access', 'Customer', 'Environment', 'Branch', 'Target installation', 'Technician and time', 'Technician',
                'Duration needed (minutes)', 'The work', 'Reason', 'Scope', 'What will be accessed and changed.', 'Cancel', 'Send for approval'])
            ->assertDontSeeText('The ticket is linked to this request.');
        expect(ftaSelected($page, 'client_id'))->toBe((string) $cedar->id)
            ->and(ftaSelected($page, 'environment'))->toBe('production')
            ->and(ftaSelected($page, 'technician_user_id'))->toBe((string) $user->id)
            ->and(ftaXpath($page, "//input[@id='requested_minutes'][@type='number'][@min='15'][@step='15'][@required][@value='60']")->length)->toBe(1)
            ->and(ftaXpath($page, "//input[@name='ticket_id']")->length)->toBe(0);

        $page = $this->get(route('access.create', ['ticket_id' => $ticket->id]))->assertOk()->assertSeeText('The ticket is linked to this request.');
        expect(ftaSelected($page, 'client_id'))->toBe((string) $cedar->id)
            ->and(ftaAttr($page, "//input[@type='hidden'][@name='ticket_id']", 'value'))->toBe((string) $ticket->id);
        $page->assertSee("String(b.id) === '{$branch->id}'", false);
    }

    foreach (['staff', 'viewer'] as $role) {
        $this->actingAs(ftaUser($role));
        $this->get(route('access.create'))->assertForbidden();
    }
});

test('a refused access request keeps what was typed and names the fields as the form does', function () {
    Mail::fake();
    $cedar = Client::factory()->create();
    $tech = ftaUser('technical');
    $otherTicket = new Ticket(['client_id' => Client::factory()->create()->id, 'source' => 'manual', 'subject' => 'Other', 'priority' => 'low', 'status' => 'open']);
    $otherTicket->forceFill(['number' => Ticket::nextNumber()])->save();
    $this->actingAs($tech);
    $form = ['client_id' => $cedar->id, 'environment' => 'test', 'reason' => 'Printer service crashes', 'scope' => 'Restart print spooler', 'requested_minutes' => 120, 'technician_user_id' => $tech->id];
    $from = route('access.create', ['client_id' => $cedar->id]);

    $this->from($from)->post(route('access.store'), ['client_id' => '', 'requested_minutes' => 5, 'scope' => ''] + $form)
        ->assertRedirect($from)->assertSessionHasErrors([
            'client_id' => 'The customer field is required.',
            'requested_minutes' => 'The duration field must be at least 15.',
            'scope' => 'The scope field is required.',
        ]);
    $page = $this->get($from)->assertOk()->assertSeeText('The access request was not saved.');
    expect(ftaSummaryTargets($page))->toBe(['client_id', 'requested_minutes', 'scope'])
        ->and(trim(ftaXpath($page, "//textarea[@id='reason']")->item(0)->textContent))->toBe('Printer service crashes')
        ->and(ftaSelected($page, 'environment'))->toBe('test')
        ->and(ftaAttr($page, "//input[@id='requested_minutes']", 'value'))->toBe('5')
        // An emptied customer stays empty rather than going back to the link's.
        ->and(ftaSelected($page, 'client_id'))->toBeNull();
    foreach (['client_id', 'requested_minutes', 'scope'] as $id) {
        ftaExpectInvalid($page, $id);
    }

    // An error with no field of its own is said in the summary.
    $this->from($from)->post(route('access.store'), ['ticket_id' => $otherTicket->id, 'technician_user_id' => ftaUser('viewer')->id] + $form)
        ->assertSessionHasErrors(['ticket_id' => 'The selected ticket is invalid.', 'technician_user_id' => 'The selected technician is invalid.']);
    $page = $this->get($from)->assertOk()->assertSeeText('The selected ticket is invalid.');
    expect(ftaSummaryTargets($page))->toBe(['technician_user_id']);
    ftaExpectInvalid($page, 'technician_user_id');

    // A valid request still goes to its page.
    $this->post(route('access.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('access.show', AccessRequest::sole()));
});
