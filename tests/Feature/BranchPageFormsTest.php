<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Str;

// The contact and payment forms on the branch page: a refused add or edit opens again with what was
// typed (as on the client page), the other forms stay closed with stored values, and text inputs stop
// at the length the server takes.

beforeEach(function () {
    $this->client = Client::factory()->create(['name' => 'Cedar Clinic']);
    $this->branch = Branch::create(['client_id' => $this->client->id, 'name' => 'North', 'location' => 'Selkirk']);
    $this->dana = $this->client->contacts()->create(['name' => 'Dana Desk', 'phone' => '204-555-0100', 'branch_id' => $this->branch->id]);
    $this->lee = $this->client->contacts()->create(['name' => 'Lee Front', 'email' => 'lee@example.com', 'branch_id' => $this->branch->id]);
    $this->first = $this->client->payments()->create(['amount' => 120, 'paid_at' => '2027-01-10', 'method' => 'cash', 'branch_id' => $this->branch->id]);
    $this->second = $this->client->payments()->create(['amount' => 80, 'paid_at' => '2027-02-10', 'method' => 'card', 'branch_id' => $this->branch->id]);
    $this->page = fn (string $tab) => route('branches.show', [$this->client, $this->branch, 'tab' => $tab]);
    $this->actingAs(User::factory()->role('admin')->create());
});

// One panel of the page: its Alpine state, whether its add form is open, and each edit row (open, html).
function branchFormsPanel(string $html, string $panel): array
{
    $next = ['contacts' => 'id="panel-payments"', 'payments' => 'id="panel-subscription"'][$panel];
    $part = Str::betweenFirst($html, 'id="panel-' . $panel . '"', $next);
    $addForm = Str::betweenFirst($part, '<form id="' . ['contacts' => 'contact', 'payments' => 'payment'][$panel] . '-form"', '>');
    preg_match_all('/<tr x-show="editing === (\d+)"([^>]*)>(.*?)<\/tr>/s', $part, $m, PREG_SET_ORDER);

    return [
        'state' => Str::betweenFirst($part, 'x-data="', '"'),
        'adding' => ! str_contains($addForm, 'style="display: none"'),
        'add' => Str::betweenFirst($part, $addForm, '</form>'),
        'rows' => collect($m)->mapWithKeys(fn ($row) => [(int) $row[1] => ['open' => ! str_contains($row[2], 'x-cloak'), 'html' => $row[3]]])->all(),
    ];
}

test('without a refused form every contact and payment form is closed and shows stored values', function () {
    $html = $this->get(($this->page)('contacts'))->assertOk()->getContent();

    $contacts = branchFormsPanel($html, 'contacts');
    expect($contacts['state'])->toBe('{ adding: false, editing: null }')
        ->and($contacts['adding'])->toBeFalse()
        ->and(collect($contacts['rows'])->pluck('open')->all())->toBe([false, false])
        ->and($contacts['rows'][$this->dana->id]['html'])->toContain('value="Dana Desk"', 'value="204-555-0100"', 'name="_form" value="contact-' . $this->dana->id . '"')
        ->and($contacts['add'])->toContain('name="_form" value="contact"')
        ->and(Str::betweenFirst($contacts['add'], 'id="contact-name"', '>'))->toContain('value=""');

    $payments = branchFormsPanel($html, 'payments');
    expect($payments['state'])->toBe('{ adding: false, editing: null }')
        ->and($payments['adding'])->toBeFalse()
        ->and(collect($payments['rows'])->pluck('open')->all())->toBe([false, false])
        ->and($payments['rows'][$this->first->id]['html'])->toContain('value="120.00"', 'value="2027-01-10"', '<option value="cash" selected>', 'name="_form" value="payment-' . $this->first->id . '"')
        ->and($payments['add'])->toContain('name="_form" value="payment"', 'value="' . now()->toDateString() . '"');
});

test('a refused contact add opens the add form again with what was typed', function () {
    $html = $this->from(($this->page)('contacts'))->followingRedirects()
        ->post(route('clients.contacts.store', $this->client), [
            '_form' => 'contact', 'branch_id' => $this->branch->id, 'name' => '', 'email' => 'desk@example.com', 'phone' => '204-555-0111', 'location' => 'Front desk',
        ])
        ->assertOk()->assertSee('The name field is required.')->getContent();
    expect(Contact::count())->toBe(2);

    $contacts = branchFormsPanel($html, 'contacts');
    expect($contacts['state'])->toBe('{ adding: true, editing: null }')
        ->and($contacts['adding'])->toBeTrue()
        ->and($contacts['add'])->toContain('value="desk@example.com"', 'value="204-555-0111"', 'value="Front desk"')
        // The edit rows and the payment forms keep their stored values and stay closed.
        ->and(collect($contacts['rows'])->pluck('open')->all())->toBe([false, false])
        ->and($contacts['rows'][$this->lee->id]['html'])->toContain('value="Lee Front"', 'value="lee@example.com"')
        ->and(branchFormsPanel($html, 'payments')['adding'])->toBeFalse();

    // A tampered list (name[]=x) opens the form with no value for it.
    $html = $this->from(($this->page)('contacts'))->followingRedirects()
        ->post(route('clients.contacts.store', $this->client), ['_form' => 'contact', 'branch_id' => $this->branch->id, 'name' => ['x'], 'phone' => '204-555-0122'])
        ->assertOk()->getContent();
    $add = branchFormsPanel($html, 'contacts')['add'];
    expect(Str::betweenFirst($add, 'id="contact-name"', '>'))->toContain('value=""')
        ->and($add)->toContain('value="204-555-0122"');
});

test('a refused contact edit opens that contact again with what was typed', function () {
    // The phone field takes 20 characters.
    $html = $this->from(($this->page)('contacts'))->followingRedirects()
        ->put(route('contacts.update', $this->dana), [
            '_form' => "contact-{$this->dana->id}", 'name' => 'Dana Reyes', 'email' => 'dana@example.com', 'phone' => '+1 204 555 0100 ext. 4321', 'location' => 'Front desk',
        ])
        ->assertOk()->assertSee('The phone field must not be greater than 20 characters.')->getContent();
    expect($this->dana->fresh()->name)->toBe('Dana Desk');

    $contacts = branchFormsPanel($html, 'contacts');
    expect($contacts['state'])->toBe("{ adding: false, editing: {$this->dana->id} }")
        ->and($contacts['rows'][$this->dana->id]['open'])->toBeTrue()
        ->and($contacts['rows'][$this->dana->id]['html'])->toContain('value="Dana Reyes"', 'value="dana@example.com"', 'value="+1 204 555 0100 ext. 4321"', 'value="Front desk"')
        ->and($contacts['rows'][$this->lee->id]['open'])->toBeFalse()
        ->and($contacts['rows'][$this->lee->id]['html'])->toContain('value="Lee Front"', 'value="lee@example.com"')
        ->and($contacts['adding'])->toBeFalse()
        ->and(Str::betweenFirst($contacts['add'], 'id="contact-name"', '>'))->toContain('value=""');

    // A list for the name opens the row with no value for it.
    $html = $this->from(($this->page)('contacts'))->followingRedirects()
        ->put(route('contacts.update', $this->dana), ['_form' => "contact-{$this->dana->id}", 'name' => ['x'], 'phone' => '204-555-0111'])->assertOk()->getContent();
    $row = branchFormsPanel($html, 'contacts')['rows'][$this->dana->id];
    expect($row['open'])->toBeTrue()->and($row['html'])->toContain('name="name" maxlength="255" value=""', 'value="204-555-0111"');
});

test('a refused payment add opens the add form again with what was typed', function () {
    $html = $this->from(($this->page)('payments'))->followingRedirects()
        ->post(route('clients.payments.store', $this->client), ['_form' => 'payment', 'branch_id' => $this->branch->id, 'amount' => '0', 'paid_at' => '2027-03-10', 'method' => 'cheque'])
        ->assertOk()->assertSee('The amount field must be at least 0.01.')->getContent();
    expect(Payment::count())->toBe(2);

    $payments = branchFormsPanel($html, 'payments');
    expect($payments['state'])->toBe('{ adding: true, editing: null }')
        ->and($payments['adding'])->toBeTrue()
        ->and($payments['add'])->toContain('value="0"', 'value="2027-03-10"', '<option value="cheque" selected>')
        ->and(collect($payments['rows'])->pluck('open')->all())->toBe([false, false])
        ->and($payments['rows'][$this->second->id]['html'])->toContain('value="80.00"', '<option value="card" selected>')
        ->and(branchFormsPanel($html, 'contacts')['adding'])->toBeFalse();

    // Lists show as empty: no amount, no date and no method.
    $html = $this->from(($this->page)('payments'))->followingRedirects()
        ->post(route('clients.payments.store', $this->client), ['_form' => 'payment', 'branch_id' => $this->branch->id, 'amount' => ['5'], 'paid_at' => ['2027-03-10'], 'method' => ['cash']])
        ->assertOk()->getContent();
    $add = branchFormsPanel($html, 'payments')['add'];
    expect(Str::betweenFirst($add, 'id="payment-amount"', '>'))->toContain('value=""')
        ->and(Str::betweenFirst($add, 'id="payment-paid-at"', '>'))->toContain('value=""')
        ->and($add)->not->toContain(' selected>');
});

test('a refused payment edit opens that payment again with what was typed', function () {
    $html = $this->from(($this->page)('payments'))->followingRedirects()
        ->put(route('payments.update', $this->first), ['_form' => "payment-{$this->first->id}", 'amount' => 'lots', 'paid_at' => '2027-01-11', 'method' => 'online'])
        ->assertOk()->assertSee('The amount field must be a number.')->getContent();
    expect((float) $this->first->fresh()->amount)->toBe(120.0);

    $payments = branchFormsPanel($html, 'payments');
    expect($payments['state'])->toBe("{ adding: false, editing: {$this->first->id} }")
        ->and($payments['rows'][$this->first->id]['open'])->toBeTrue()
        ->and($payments['rows'][$this->first->id]['html'])->toContain('value="lots"', 'value="2027-01-11"', '<option value="online" selected>')
        ->and($payments['rows'][$this->second->id]['open'])->toBeFalse()
        ->and($payments['rows'][$this->second->id]['html'])->toContain('value="80.00"', 'value="2027-02-10"', '<option value="card" selected>')
        ->and($payments['adding'])->toBeFalse();
});

// maxlength on the branch page's contact inputs stops in the browser what ContactController would refuse.
// The payment forms here have only a number, a date and a select, which maxlength does not apply to.
test('the contact inputs on the branch page limit text as the server does', function () {
    $html = $this->get(($this->page)('contacts'))->assertOk()->getContent();
    $limits = function (string $formTag) use ($html) {
        preg_match_all('/<input[^>]*\sname="(name|email|phone|location)"[^>]*>/', Str::betweenFirst($html, $formTag, '</form>'), $m);

        return collect($m[1])->combine(collect($m[0])->map(fn ($tag) => (int) Str::betweenFirst($tag, 'maxlength="', '"')))->all();
    };
    $add = $limits('<form id="contact-form"');
    expect($add)->toBe(['name' => 255, 'email' => 255, 'phone' => 20, 'location' => 255])
        ->and($limits('<form id="contact-' . $this->dana->id . '"'))->toBe($add);

    // One character more is refused, with the same limit.
    $over = fn (string $field, int $max) => "The {$field} field must not be greater than {$max} characters.";
    foreach ($add as $field => $max) {
        $input = [$field => str_repeat('a', $max + 1)] + ['name' => 'Dana Desk'];
        $this->from(($this->page)('contacts'))->post(route('clients.contacts.store', $this->client), ['_form' => 'contact', 'branch_id' => $this->branch->id] + $input)
            ->assertSessionHasErrors([$field => $over($field, $max)]);
        $this->from(($this->page)('contacts'))->put(route('contacts.update', $this->dana), ['_form' => "contact-{$this->dana->id}"] + $input)
            ->assertSessionHasErrors([$field => $over($field, $max)]);
    }
});
