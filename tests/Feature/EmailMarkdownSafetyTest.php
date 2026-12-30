<?php

use App\Mail\AccessDecided;
use App\Mail\AccessRequested;
use App\Mail\BackupsAtRisk;
use App\Mail\NewTicketNotification;
use App\Mail\PaymentsOverdue;
use App\Mail\SubscriptionEndingReminder;
use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Support\MailMarkdown;
use Carbon\Carbon;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;

// Typed into JCT HUB or sent by H-Mate: a link, bold, HTML, a table pipe and, on a new line, a heading.
const MDS_TYPED = "[x](https://evil.example) **bold** <b>html</b> a|b\n# head";
// How it reads in a table cell, on one line. Elsewhere it reads as typed, the line break kept.
const MDS_ONE_LINE = '[x](https://evil.example) **bold** <b>html</b> a|b # head';
// A multi-line Arabic note and an Arabic client name.
const MDS_ARABIC_NOTE = "الطابعة لا تعمل منذ الصباح.\n1. أعد تشغيل الخدمة\n2. افحص السجل";
const MDS_ARABIC_NAME = 'عيادة السلام';

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 09:00:00');
    Mail::fake();
    config(['commercial.overdue_notify' => ['accounts@example.com'], 'backups.notify' => ['it@example.com']]);
});

afterEach(fn () => Carbon::setTestNow());

// Every email that echoes stored text, with that text set to $typed wherever it can be ($name for
// names, if given): each entry is the mailable and what its own Markdown must still render (links,
// buttons, headings, bold labels).
function mdsEmails(string $typed, ?string $name = null): array
{
    $name ??= $typed;
    $client = Client::factory()->create(['name' => $name]);
    $branch = Branch::create(['client_id' => $client->id, 'name' => $name]);
    $tech = User::factory()->create(['role' => 'technical', 'name' => $name]);
    $admin = User::factory()->create(['role' => 'admin', 'name' => $name]);

    $ticket = new Ticket(['client_id' => $client->id, 'branch_id' => $branch->id, 'source' => 'manual', 'subject' => $typed, 'priority' => 'high', 'status' => 'open', 'reporter_name' => $name]);
    $ticket->forceFill(['number' => Ticket::nextNumber()])->save();

    $access = fn (array $state) => tap(
        new AccessRequest(['client_id' => $client->id, 'branch_id' => $branch->id, 'environment' => 'production', 'reason' => $typed, 'scope' => $typed, 'requested_minutes' => 120, 'technician_user_id' => $tech->id]),
        fn ($a) => $a->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id] + $state)->save()
    )->load('client', 'branch', 'requester', 'technician', 'approver');
    $decided = ['approver_user_id' => $admin->id, 'decided_at' => now(), 'decision_note' => $typed];
    $pending = $access(['status' => 'pending']);
    $approved = $access($decided + ['status' => 'approved', 'approved_minutes' => 60, 'expires_at' => now()->addHour()]);
    $rejected = $access($decided + ['status' => 'rejected']);

    $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2026-11-01', 'start_date' => '2026-11-01', 'value' => 600, 'currency' => 'USD']);
    $contract->number = Contract::nextNumber();
    $contract->save();
    $contract->instalments()->create(['due_date' => '2026-12-01', 'amount' => 300, 'description' => $typed, 'invoice_reference' => $typed]);
    $contract->instalments()->create(['due_date' => '2026-12-15', 'amount' => 300]);
    test()->artisan('payments:overdue')->assertSuccessful();

    BackupTarget::create(['client_id' => $client->id, 'branch_id' => $branch->id, 'name' => $typed, 'type' => 'nas', 'expected_every_hours' => 24])
        ->record('failed', null, null, 'manual', null);
    BackupTarget::create(['client_id' => $client->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24]);
    test()->artisan('backups:report')->assertSuccessful();

    $product = Product::create(['name' => $name, 'code' => 'MDS', 'is_active' => true]);
    $plan = SubscriptionPlan::create(['product_id' => $product->id, 'name' => $name, 'price' => 499]);
    $subscription = ClientProductSubscription::factory()->for($client)->create([
        'branch_id' => $branch->id, 'product_id' => $product->id, 'subscription_plan_id' => $plan->id, 'end_date' => '2027-01-18', 'price' => 499,
    ])->load('client', 'product', 'plan', 'branch');

    $href = fn (string $url) => 'href="' . $url . '"';

    return [
        'ticket' => [new NewTicketNotification($ticket->load('client', 'branch')), [$href(route('tickets.show', $ticket)), '<h1>New ticket ' . $ticket->number . '</h1>', '<p><strong>[x](https://evil.example)']],
        'requested' => [new AccessRequested($pending), [$href(route('access.show', $pending)), '<strong>Reason:</strong>', '<strong>Scope:</strong>']],
        'approved' => [new AccessDecided($approved), [$href(route('access.show', $approved)), '<em>Start session</em>', '<strong>Note:</strong>']],
        'rejected' => [new AccessDecided($rejected), [$href(route('access.show', $rejected)), '<strong>Reason:</strong>']],
        'overdue' => [Mail::sent(PaymentsOverdue::class)->sole(), [$href(route('contracts.index', ['view' => 'overdue'])), '<a href="' . route('contracts.show', $contract) . '">' . $contract->number . '</a>', '<strong>Total overdue:</strong>']],
        'backups' => [Mail::sent(BackupsAtRisk::class)->sole(), [$href(route('backups.index', ['view' => 'at_risk'])), '<h1>Backups needing attention</h1>']],
        'ending' => [new SubscriptionEndingReminder($subscription, 8), [$href(route('clients.show', $client->id)), '<strong>[x](https://evil.example)', 'Thanks,<br>']],
    ];
}

// The text a reader sees: a <br> is a line break, any other run of whitespace one space.
function mdsText(string $html): string
{
    $html = preg_replace(['/\s+/', '/ ?<br ?\/?> ?/i'], [' ', "\n"], $html);

    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES));
}

// The plain-text part, without the two spaces each line break carries for the HTML part.
function mdsPlain(string $text): string
{
    return preg_replace('/ +\n/', "\n", $text);
}

test('stored text shows as typed, not as a link, bold, HTML or heading', function (string $name, string $shown) {
    [$mail] = mdsEmails(MDS_TYPED)[$name];
    [$html, $text] = (fn () => $this->renderForAssertions())->call($mail);

    expect($html)->not->toContain('<a href="https://evil.example')->not->toContain('<strong>bold')
        ->not->toContain('<b>')->not->toMatch('/<h1[^>]*>\s*head/')
        ->and(mdsText($html))->toContain($shown)
        ->and(mdsPlain($text))->toContain($shown);
})->with([
    'ticket' => ['ticket', MDS_TYPED], 'requested' => ['requested', MDS_TYPED], 'approved' => ['approved', MDS_TYPED],
    'rejected' => ['rejected', MDS_TYPED], 'overdue' => ['overdue', MDS_ONE_LINE], 'backups' => ['backups', MDS_ONE_LINE],
    'ending' => ['ending', MDS_TYPED],
]);

test('the email\'s own links and formatting still render', function (string $name) {
    [$mail, $shows] = mdsEmails(MDS_TYPED)[$name];
    $html = preg_replace('/ style="[^"]*"/', '', $mail->render());

    foreach ($shows as $markup) {
        expect($html)->toContain($markup);
    }
})->with(['ticket', 'requested', 'approved', 'rejected', 'overdue', 'backups', 'ending']);

test('Markdown syntax in a value stays plain text', function (string $typed) {
    foreach (['' => '', '**Label:** ' => 'Label: '] as $before => $shown) {
        $html = (string) Markdown::parse($before . MailMarkdown::text($typed));

        expect(preg_replace('#</?(p|strong)>|<br />#', '', $html))->not->toContain('<')
            ->and(mdsText($html))->toBe(trim(preg_replace(['/\r\n?/', '/[ \t]*\n[ \t]*/', '/[ \t]+/'], ["\n", "\n", ' '], $shown . $typed)));
    }
})->with([
    'heading' => '# heading', 'setext =' => "Title\n===", 'setext -' => "Title\n---", 'bullet -' => '- item', 'bullet +' => '+ item',
    'bullet *' => '* item', 'ordered .' => '1. item', 'ordered )' => '12) item', 'block quote' => '> quote', 'rule *' => '***',
    'rule _' => '___', 'rule -' => '- - -', 'backtick fence' => "```\ncode\n```", 'tilde fence' => "~~~\ncode\n~~~",
    'indented code' => '    code', 'tab code' => "\tcode", 'indented code after a blank line' => "line\n\n    code",
    'CRLF line break' => "a\r\n- b", 'CR line break' => "a\r- b",
    'link' => '[x](https://evil.example)', 'image' => '![x](https://evil.example/x.png)', 'reference link' => "[x]\n\n[x]: https://evil.example",
    'autolink' => '<https://evil.example>', 'inline HTML' => '<b>html</b>', 'HTML block' => '<div>block</div>', 'code span' => '`code`',
    'emphasis' => '*em* _em_ **bold** __bold__', 'backslash escape' => 'a\\*b', 'backslash line break' => "a\\\nb",
    'entities' => '&amp; &copy; &#42;', 'quotes and #' => "O'Neil \"Clinic\" #2", 'table' => "| a | b |\n|---|---|\n| 1 | 2 |",
]);

test('line breaks and blank lines show as typed, inside the template\'s own markup', function () {
    expect((string) Markdown::parse('**Reason:** ' . MailMarkdown::text("one\ntwo\n\nthree")))
        ->toBe("<p><strong>Reason:</strong> one<br />\ntwo<br />\n<br />\nthree</p>\n")
        ->and((string) Markdown::parse('**' . MailMarkdown::text("one\n \ntwo") . '**'))
        ->toBe("<p><strong>one<br />\n<br />\ntwo</strong></p>\n");
});

test('Arabic text shows exactly as typed, its line breaks kept', function (string $name, ?string $shown) {
    [$mail] = mdsEmails(MDS_ARABIC_NOTE, MDS_ARABIC_NAME)[$name];
    [$html, $text] = (fn () => $this->renderForAssertions())->call($mail);

    expect($html)->not->toContain('<ol')
        ->and(mdsText($html))->toContain(MDS_ARABIC_NAME)->toContain($shown ?? MDS_ARABIC_NAME)
        ->and(mdsPlain($text))->toContain(MDS_ARABIC_NAME)->toContain($shown ?? MDS_ARABIC_NAME);
})->with([
    'ticket' => ['ticket', MDS_ARABIC_NOTE], 'requested' => ['requested', MDS_ARABIC_NOTE], 'approved' => ['approved', MDS_ARABIC_NOTE],
    'rejected' => ['rejected', MDS_ARABIC_NOTE], 'overdue' => ['overdue', str_replace("\n", ' ', MDS_ARABIC_NOTE)],
    'backups' => ['backups', str_replace("\n", ' ', MDS_ARABIC_NOTE)], 'ending (names only)' => ['ending', null],
]);

test('a | or line break cannot break a table row', function (string $name, array $rows) {
    [$mail] = mdsEmails(MDS_TYPED)[$name];
    $dom = new DOMDocument;
    @$dom->loadHTML($mail->render());
    $xpath = new DOMXPath($dom);
    $cells = fn (string $query) => collect($xpath->query($query))->map(fn (DOMNode $tr) => collect($xpath->query('td', $tr))
        ->map(fn (DOMNode $td) => trim(preg_replace('/\s+/', ' ', $td->textContent)))->all())->all();

    expect($cells('//div[@class="table"]//tbody/tr'))->toBe($rows);
})->with([
    'overdue' => ['overdue', [
        [MDS_ONE_LINE, 'C-2027-0001', MDS_ONE_LINE . ' · invoice ' . MDS_ONE_LINE, '2026-12-01', '40', '300.00 USD'],
        [MDS_ONE_LINE, 'C-2027-0001', '2 of 2', '2026-12-15', '26', '300.00 USD'],
    ]],
    'backups' => ['backups', [
        [MDS_ONE_LINE . ' · ' . MDS_ONE_LINE, MDS_ONE_LINE, 'Failed', 'never'],
        [MDS_ONE_LINE, 'Nightly', 'No result yet', 'never'],
    ]],
    'ending' => ['ending', [['Product', MDS_ONE_LINE], ['Plan', MDS_ONE_LINE], ['Branch', MDS_ONE_LINE], ['Ends', '18 January 2027'], ['Renewal price', '499.00 per month']]],
]);

test('a # at the end of a client name stays in the heading', function () {
    [$mail] = mdsEmails('Printer offline', 'Clinic #')['ending'];

    expect(preg_replace('/ style="[^"]*"/', '', $mail->render()))->toContain('<h1>Clinic #</h1>');
});
