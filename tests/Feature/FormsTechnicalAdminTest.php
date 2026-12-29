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
