<?php

namespace Database\Seeders;

use App\Http\Controllers\SubscriptionLifecycleController;
use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\DocumentNumber;
use App\Models\Installation;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VaultCredential;
use App\Services\TicketDesk;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Made-up data for showing every screen in a demo. Run on an empty database:
 *
 *   php artisan migrate:fresh --seed --seeder=DemoSeeder
 *
 * Records are written the way the screens write them: the same models, document numbers,
 * encrypted secrets, hashed API key, subscription logs and activity log. The clock is moved to
 * when each thing happened, so histories, ticket targets and timelines read naturally, and every
 * date is relative to the day it runs. Companies, people, emails (@example.com), phone numbers
 * (555) and secrets are all fake.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    // Stored only as its hash, like a key from issueApiKey(); fixed so the presenter can use it.
    public const API_KEY = 'hub_demo_northgate_not_a_real_key_0001';

    public const API_URL = 'http://127.0.0.1:8000/api/v1/tickets';

    // The ticket the printed curl command sends.
    public const API_TICKET = [
        'external_id' => 'HM-4520',
        'subject' => 'Patient search is slow at the front desk',
        'body' => 'Searching for a patient by phone number takes about 20 seconds since today.',
        'priority' => 'medium',
        'category' => 'Performance',
        'reporter' => ['name' => 'Reception Desk', 'email' => 'reception.northgate@example.com'],
        'message_external_id' => 'HM-MSG-9990',
    ];

    private const USERS = [
        'admin' => ['Dana Whitfield', 'test@example.com'],
        'staff' => ['Sam Carter', 'staff@example.com'],
        'technical' => ['Lee Navarro', 'tech@example.com'],
        'support' => ['Priya Raman', 'support@example.com'],
        'viewer' => ['Jordan Blake', 'viewer@example.com'],
    ];

    // SubscriptionLifecycleController::DONE
    private const DONE = ['upgrade' => 'upgraded', 'downgrade' => 'downgraded', 'renew' => 'renewed', 'suspend' => 'suspended', 'cancel' => 'cancelled'];

    private Carbon $now;

    private Carbon $today;

    /** @var array<string, User> by role */
    private array $users = [];

    private Product $hmate;

    /** @var array<string, SubscriptionPlan> by name */
    private array $plans = [];

    /** @var array<string, Client> */
    private array $clients = [];

    /** @var array<string, Branch> */
    private array $branches = [];

    /** @var array<string, ClientProductSubscription> */
    private array $subscriptions = [];

    /** @var array<string, Ticket> */
    private array $tickets = [];

    private Installation $installation;

    public function run(): void
    {
        // Only on a laptop or in tests: every demo account's password is "password" and the demo
        // API key is public. Thrown, so the command exits with an error rather than 0.
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('DemoSeeder runs only where APP_ENV is local or testing (here it is "' . app()->environment()
                . '"): it adds made-up records, accounts whose password is "password" and a public demo API key.');
        }
        if (User::exists() || Client::exists()) {
            throw new \RuntimeException('DemoSeeder needs an empty database. To start over with demo data, run '
                . 'php artisan migrate:fresh --seed --seeder=DemoSeeder. That deletes everything in this database first.');
        }

        $clockBefore = Carbon::getTestNow();
        $this->now = now();
        $this->today = today();
        // New H-Mate tickets email the addresses configured here; demo tickets must not.
        config(['tickets.notify' => []]);

        try {
            // One transaction, so a failure part-way leaves the database empty rather than half seeded.
            DB::transaction(function () {
                $this->users();
                $this->products();
                $this->clients();
                $this->subscriptions();
                $this->leads();
                $this->commercial();
                $this->installationAndTickets();
                $this->backups();
                $this->liveAccess();
                $this->vault();
            });
        } finally {
            Carbon::setTestNow($clockBefore);
        }

        $this->report();
    }

    public static function curlCommand(): string
    {
        return 'curl -i -X POST ' . self::API_URL . " \\\n"
            . "  -H 'Authorization: Bearer " . self::API_KEY . "' \\\n"
            . "  -H 'Content-Type: application/json' \\\n"
            . "  -d '" . json_encode(self::API_TICKET, JSON_UNESCAPED_SLASHES) . "'";
    }

    // ---------------------------------------------------------------- users and products

    private function users(): void
    {
        foreach (self::USERS as $role => [$name, $email]) {
            // The first admin comes from `php artisan user:create`; the others from the Users screen.
            $this->at($role === 'admin' ? $this->day(-400, '09:00') : $this->day(-399, '09:30'));
            $user = new User(['name' => $name, 'email' => $email, 'password' => self::PASSWORD]);
            $user->role = $role;
            $user->save();
            $this->users[$role] = $user;

            if ($role !== 'admin') {
                activity('users')->causedBy($this->users['admin'])->performedOn($user)
                    ->withProperties(['new' => ['name' => $name, 'email' => $email, 'role' => $role, 'granted_permissions' => [], 'revoked_permissions' => []]])
                    ->log('created user');
            }
        }
    }

    private function products(): void
    {
        // H-Mate with its PLUS, PRO and PREMIUM monthly plans.
        $this->at($this->day(-400, '09:10'));
        $this->call(SubscriptionPlanSeeder::class);

        $this->hmate = Product::where('code', 'HMATE')->firstOrFail();
        $this->plans = SubscriptionPlan::where('product_id', $this->hmate->id)->get()->keyBy('name')->all();
    }

    // ---------------------------------------------------------------- clients

    private function clients(): void
    {
        $sam = $this->users['staff'];
        $priya = $this->users['support'];

        // Oldest first, so ids follow the order they were added. Oakwood comes later, from a lead.
        $cedar = $this->client('cedar', 'Cedar Pharmacy', 'Cedar Park', 305, 'https://cedar-pharmacy.example.com', 'hmate_cedar');
        $this->contact($cedar, 'Rita Morales', 'rita.morales@example.com', '555-0111', 'Head office');

        $riverside = $this->client('riverside', 'Riverside Eye Center', 'Riverside', 255);
        $this->contact($riverside, 'Dr. Paul Mercer', 'paul.mercer@example.com', '555-0141', null);

        $northgate = $this->client('northgate', 'Northgate Dental Clinic', 'Northgate', 205, 'https://northgate-dental.example.com', 'hmate_northgate');
        $this->contact($northgate, 'Dr. Elena Ward', 'elena.ward@example.com', '555-0101', 'Main clinic');
        $this->contact($northgate, 'Reception Desk', 'reception.northgate@example.com', '555-0102', 'Main clinic');

        $midtown = $this->client('midtown', 'Midtown Pediatrics', 'Midtown', 103);
        $this->contact($midtown, 'Grace Kim', 'grace.kim@example.com', '555-0171', null);

        $lakeside = $this->client('lakeside', 'Lakeside Medical Lab', 'Lakeside', 75, null, 'hmate_lakeside');
        $this->contact($lakeside, 'Victor Hale', 'victor.hale@example.com', '555-0121', 'Lab office');

        $hillcrest = $this->client('hillcrest', 'Hillcrest Family Practice', 'Hillcrest', 62);
        $this->contact($hillcrest, 'Dr. Amira Cole', 'amira.cole@example.com', '555-0151', null);

        $harbor = $this->client('harbor', 'Harbor View Physiotherapy', 'Harbor View', 22);
        $this->contact($harbor, 'Nora Quinn', 'nora.quinn@example.com', '555-0131', null);

        // Branches (BranchController::store), then their contacts.
        $this->branches['westside'] = $this->branch($northgate, 'Westside Branch', 'Westside', $this->day(-52, '11:00'));
        $this->contact($northgate, 'Tom Becker', 'tom.becker@example.com', '555-0103', 'Westside', $this->branches['westside']);
        $this->branches['airport'] = $this->branch($northgate, 'Airport Road Branch', 'Airport Road', $this->day(-30, '12:00'));
        $this->branches['east'] = $this->branch($hillcrest, 'East Clinic', 'Hillcrest East', $this->day(-62, '10:20'));
        $this->contact($hillcrest, 'Ben Ortiz', 'ben.ortiz@example.com', '555-0152', 'East Clinic', $this->branches['east']);
        $this->branches['station'] = $this->branch($cedar, 'Station Road', 'Station Road', $this->day(-7, '15:30'));
        $this->contact($cedar, 'Ken Ito', 'ken.ito@example.com', '555-0112', 'Station Road', $this->branches['station']);

        // Comments on the client page (NoteController::store).
        $this->note($northgate, $sam, 'Moved to PRO for the pharmacy module. The difference was paid by bank transfer.', $this->day(-60, '11:40'));
        $this->note($riverside, $sam, 'Not renewing at the end of the term; their group is moving to one system.', $this->day(-14, '16:25'));
        $this->note($harbor, $sam, 'Suspended until the first monthly invoice is paid. Reactivate on the license page once it arrives.', $this->day(-3, '09:20'));
        $this->note($northgate, $priya, 'Reminder SMS problem open; see the ticket. Lee is checking the server.', $this->day(-1, '09:15'));
    }

    // ClientController::store (by staff, so no database details), then DbCredentialController::store.
    private function client(string $key, string $name, string $location, int $daysAgo, ?string $link = null, ?string $dbName = null): Client
    {
        $this->at($this->day(-$daysAgo, '09:40'));
        $client = Client::create(['name' => $name, 'location' => $location, 'link' => $link]);

        if ($dbName) {
            $this->at($this->day(-$daysAgo, '15:10'));
            $client->update([
                'db_host' => str_replace('_', '-', $dbName) . '.db.example.com',
                'db_port' => '3306',
                'db_name' => $dbName,
                'db_username' => 'hmate_app',
                'db_password' => 'demo-db-password-not-real',
                'link' => $link,
            ]);
        }

        return $this->clients[$key] = $client;
    }

    private function branch(Client $client, string $name, string $location, Carbon $when): Branch
    {
        $this->at($when);

        return $client->branches()->create(['name' => $name, 'location' => $location]);
    }

    private function contact(Client $client, string $name, string $email, string $phone, ?string $location, ?Branch $branch = null): void
    {
        $client->contacts()->create(['name' => $name, 'email' => $email, 'phone' => $phone, 'location' => $location, 'branch_id' => $branch?->id]);
    }

    private function note(Client $client, User $user, string $text, Carbon $when): void
    {
        $this->at($when);
        $client->notes()->create(['note' => $text, 'user_id' => $user->id]);
    }

    // ---------------------------------------------------------------- subscriptions

    private function subscriptions(): void
    {
        $c = $this->clients;

        // Started on the client's or branch's Subscription tab, oldest first.
        $this->subscriptions['cedar'] = $this->startSubscription($c['cedar'], null, 'PREMIUM', 'annual', 300);       // expiring soon
        $this->subscriptions['riverside'] = $this->startSubscription($c['riverside'], null, 'PRO', 'annual', 250);   // cancelled below
        $this->subscriptions['northgate'] = $this->startSubscription($c['northgate'], null, 'PLUS', 'annual', 200);  // upgraded below
        $this->subscriptions['midtown'] = $this->startSubscription($c['midtown'], null, 'PLUS', 'annual', 100, 10);  // active
        $this->subscriptions['lakeside'] = $this->startSubscription($c['lakeside'], null, 'PRO', 'monthly', 70);     // expired
        $this->subscriptions['westside'] = $this->startSubscription($c['northgate'], $this->branches['westside'], 'PLUS', 'monthly', 50); // renewed below
        $this->subscriptions['harbor'] = $this->startSubscription($c['harbor'], null, 'PLUS', 'monthly', 20);        // suspended below

        // Changes made on the license page.
        $this->lifecycle($this->subscriptions['northgate'], 'change_plan', $this->day(-60, '11:30'), 'Added the pharmacy module.', $this->plans['PRO']);
        $this->lifecycle($this->subscriptions['westside'], 'renew', $this->day(-22, '10:00'), null);
        $this->lifecycle($this->subscriptions['riverside'], 'cancel', $this->day(-14, '16:20'), 'Will not renew at the end of the term: their group is moving to one system.');
        $this->lifecycle($this->subscriptions['harbor'], 'suspend', $this->day(-3, '09:15'), 'First monthly invoice unpaid after two reminders.');
    }

    // SubscriptionController::update, which starts a subscription and records it in the history.
    private function startSubscription(Client $client, ?Branch $branch, string $planName, string $term, int $daysAgo, float $discount = 0): ClientProductSubscription
    {
        $plan = $this->plans[$planName];
        $this->at($this->day(-$daysAgo, '10:30'));

        $listPrice = $term === 'annual' ? $plan->price * 12 : $plan->price;
        $finalPrice = $listPrice - ($listPrice * $discount / 100);
        $start = today();
        $end = $term === 'annual' ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();

        $subscription = new ClientProductSubscription([
            'client_id' => $client->id,
            'branch_id' => $branch?->id,
            'product_id' => $plan->product_id,
        ]);
        $subscription->fill([
            'subscription_plan_id' => $plan->id,
            'start_date' => $start,
            'end_date' => $end,
            'term' => $term,
            'list_price' => $listPrice,
            'discount_percent' => $discount,
            'price' => $finalPrice,
            'status' => ClientProductSubscription::dateStatus($end, $term),
        ])->save();

        SubscriptionHistory::create([
            'client_id' => $client->id,
            'branch_id' => $branch?->id,
            'client_product_subscription_id' => $subscription->id,
            'plan_name' => $plan->name,
            'old_price' => 0,
            'new_price' => $subscription->price ?? 0,
            'discount_percent' => $subscription->discount_percent ?? 0,
            'start_date' => $subscription->start_date,
            'end_date' => $subscription->end_date,
            'note' => 'Subscription started',
            'changed_by_user_id' => $this->users['staff']->id,
            'changed_at' => now(),
        ]);

        return $subscription;
    }

    // SubscriptionLifecycleController::store for the actions used here, with its log row and activity.
    private function lifecycle(ClientProductSubscription $license, string $action, Carbon $when, ?string $reason, ?SubscriptionPlan $plan = null): void
    {
        $user = $this->users['staff'];
        $this->at($when);
        $effective = today();
        $before = $this->snapshot($license);

        $logged = DB::transaction(function () use ($license, $action, $plan, $effective, $before, $reason, $user) {
            switch ($action) {
                case 'change_plan':
                    $oldList = (float) $license->list_price;
                    $list = round((float) $plan->price * ($license->term === 'annual' ? 12 : 1), 2);
                    $license->subscription_plan_id = $plan->id;
                    $license->list_price = $list;
                    $license->price = round($list * (1 - (float) $license->discount_percent / 100), 2);
                    $logged = $list >= $oldList ? 'upgrade' : 'downgrade';
                    break;
                case 'renew':
                    $license->end_date = SubscriptionLifecycleController::renewedEnd($license);
                    if ($license->status !== 'suspended') {
                        $license->status = 'active';
                        $license->status = $license->calculated_status;
                    }
                    $logged = 'renew';
                    break;
                case 'suspend':
                    $license->status = 'suspended';
                    $logged = 'suspend';
                    break;
                case 'cancel':
                    $license->status = 'cancelled';
                    $logged = 'cancel';
                    break;
            }
            $license->save();

            ClientProductSubscriptionLog::create([
                'client_product_subscription_id' => $license->id,
                'client_id' => $license->client_id,
                'product_id' => $license->product_id,
                'changed_by_user_id' => $user->id,
                'action' => $logged,
                'effective_date' => $effective,
                'old_values' => $before,
                'new_values' => $this->snapshot($license),
                'note' => $reason,
            ]);

            return $logged;
        });

        activity('subscription')
            ->causedBy($user)
            ->performedOn($license)
            ->withProperties(['action' => $logged, 'effective_date' => $effective->toDateString(), 'reason' => $reason])
            ->log('Subscription ' . self::DONE[$logged]);
    }

    private function snapshot(ClientProductSubscription $license): array
    {
        return [
            'status' => $license->status,
            'subscription_plan_id' => $license->subscription_plan_id,
            'list_price' => $license->list_price,
            'price' => $license->price,
            'end_date' => $license->end_date?->toDateString(),
        ];
    }

    // ---------------------------------------------------------------- leads

    private function leads(): void
    {
        $this->lead([
            'company_name' => 'Brookside Dental Studio', 'contact_name' => 'Maya Lin', 'email' => 'maya.lin@example.com',
            'phone' => '555-0161', 'location' => 'Brookside', 'source' => 'Website', 'subscription_plan_id' => $this->plans['PLUS']->id,
            'branches_count' => 1, 'expected_value' => 5988, 'next_follow_up_on' => $this->date(2),
            'notes' => 'Filled in the website form. Wants to see appointments and billing.',
        ], $this->day(-1, '16:00'));

        $summit = $this->lead([
            'company_name' => 'Summit Orthopedic Center', 'contact_name' => 'Daniel Reyes', 'email' => 'daniel.reyes@example.com',
            'phone' => '555-0162', 'location' => 'Summit Hill', 'source' => 'Referral', 'subscription_plan_id' => $this->plans['PRO']->id,
            'branches_count' => 2, 'expected_value' => 23976, 'next_follow_up_on' => $this->date(-7),
            'notes' => 'Referred by Northgate Dental Clinic. Two sites that share patient records.',
        ], $this->day(-12, '10:00'));
        $this->leadActivity($summit, 'call', 'Call with the practice manager. Two sites, shared patient records. Sending the PRO feature list.', $this->day(-10, '11:15'));
        $this->leadStage($summit, 'contacted', $this->day(-10, '11:20'));
        $this->leadActivity($summit, 'email', 'Sent the PRO feature list and the price per branch. Asked for a call this week.', $this->day(-7, '09:40'), $this->date(0));

        $greenfield = $this->lead([
            'company_name' => 'Greenfield Diagnostics', 'contact_name' => 'Helen Price', 'email' => 'helen.price@example.com',
            'phone' => '555-0163', 'location' => 'Greenfield', 'source' => 'Exhibition', 'subscription_plan_id' => $this->plans['PREMIUM']->id,
            'branches_count' => 3, 'expected_value' => 53964, 'next_follow_up_on' => $this->date(-20),
            'notes' => 'Met at the health exhibition. Three labs; interested in the laboratory module.',
        ], $this->day(-30, '14:00'));
        $this->leadStage($greenfield, 'contacted', $this->day(-28, '10:30'));
        $this->leadActivity($greenfield, 'meeting', 'Demo at their main lab with the lab director and IT lead. Questions about result printing and backups.', $this->day(-20, '13:00'));
        $this->leadStage($greenfield, 'negotiation', $this->day(-18, '09:50'));
        $this->leadActivity($greenfield, 'email', 'They asked for 10% off for three branches. Checking with management.', $this->day(-8, '15:30'), $this->date(5));

        // Won and converted: the client and its draft quotation come from here (see commercial()).
        $oakwood = $this->lead([
            'company_name' => "Oakwood Women's Health Center", 'contact_name' => 'Laila Haddad', 'email' => 'laila.haddad@example.com',
            'phone' => '555-0181', 'location' => 'Oakwood', 'source' => 'Referral', 'subscription_plan_id' => $this->plans['PRO']->id,
            'branches_count' => 1, 'expected_value' => 11988, 'next_follow_up_on' => $this->date(-16),
            'notes' => 'Moving from paper records. Wants to start next month.',
        ], $this->day(-25, '11:00'));
        $this->leadStage($oakwood, 'contacted', $this->day(-22, '10:10'));
        $this->leadActivity($oakwood, 'meeting', 'Visited the center. They need appointments, patient records and billing first.', $this->day(-16, '12:00'));
        $this->leadStage($oakwood, 'negotiation', $this->day(-15, '09:30'));
        $this->leadStage($oakwood, 'won', $this->day(-4, '10:40'));
        $this->convertLead($oakwood, $this->day(-4, '10:45'));
    }

    // LeadController::store
    private function lead(array $attributes, Carbon $when): Lead
    {
        $this->at($when);
        $lead = new Lead($attributes + ['product_id' => $this->hmate->id, 'owner_user_id' => $this->users['staff']->id]);
        $lead->stage = 'new';
        $lead->save();
        $lead->activities()->create(['user_id' => $this->users['staff']->id, 'type' => 'stage', 'body' => 'Lead created']);

        return $lead;
    }

    // LeadController::stage
    private function leadStage(Lead $lead, string $stage, Carbon $when): void
    {
        $this->at($when);
        $from = $lead->stageLabel();
        $lead->stage = $stage;
        $lead->lost_reason = null;
        $lead->won_at = $stage === 'won' ? now() : null;
        $lead->save();
        $lead->activities()->create(['user_id' => $this->users['staff']->id, 'type' => 'stage', 'body' => "Stage: {$from} → {$lead->stageLabel()}"]);
    }

    // LeadController::activity
    private function leadActivity(Lead $lead, string $type, string $body, Carbon $when, ?string $nextFollowUp = null): void
    {
        $this->at($when);
        $lead->activities()->create(['user_id' => $this->users['staff']->id, 'type' => $type, 'body' => $body]);
        if ($nextFollowUp !== null) {
            $lead->update(['next_follow_up_on' => $nextFollowUp]);
        }
    }

    // LeadController::convert
    private function convertLead(Lead $lead, Carbon $when): void
    {
        $this->at($when);
        DB::transaction(function () use ($lead) {
            $client = Client::create(['name' => $lead->company_name, 'location' => $lead->location]);
            if ($lead->contact_name || $lead->email || $lead->phone) {
                $client->contacts()->create(['name' => $lead->contact_name ?: $lead->company_name, 'email' => $lead->email, 'phone' => $lead->phone]);
            }
            $lead->forceFill(['client_id' => $client->id, 'converted_at' => now()])->save();
            $lead->activities()->create(['user_id' => $this->users['staff']->id, 'type' => 'stage', 'body' => "Converted to client {$client->name}"]);
            $this->clients['oakwood'] = $client;
        });
    }

    // ---------------------------------------------------------------- quotations, contracts, payments

    private function commercial(): void
    {
        $c = $this->clients;
        $line = fn (string $plan, ?Branch $branch = null, float $discount = 0, ?string $description = null) => [
            'product_id' => $this->hmate->id,
            'subscription_plan_id' => $this->plans[$plan]->id,
            'branch_id' => $branch?->id,
            'description' => $description,
            'term' => 'annual',
            'periods' => 1,
            'quantity' => 1,
            // What the quotation form fills in for an annual line: the plan's monthly price × 12.
            'unit_price' => round((float) $this->plans[$plan]->price * 12, 2),
            'discount_percent' => $discount,
        ];

        // A contract entered directly, paid in one go.
        $midtown = $this->contract($c['midtown'], $this->day(-100, '12:00'), [
            'status' => 'active',
            'issue_date' => $this->date(-100),
            'start_date' => $this->date(-100),
            'end_date' => $this->today->copy()->subDays(100)->addYearNoOverflow()->toDateString(),
            'value' => 5389.20,
            'terms' => 'Annual H-Mate PLUS licence with 10% off for a 12-month commitment. Paid in advance.',
        ]);

        // Quotation sent, accepted, turned into a contract and split into monthly instalments.
        $hillcrest = $this->quotation($c['hillcrest'], $this->day(-60, '11:00'), [
            $line('PREMIUM', null, 0, 'Main practice'),
            $line('PLUS', $this->branches['east'], 0, 'East Clinic'),
        ], 'Annual licences for the main practice and the East Clinic. Paid in four monthly instalments.');
        $this->markSent($hillcrest, $this->day(-59, '09:30'));
        $hillcrestContract = $this->accept($hillcrest, $this->day(-45, '14:00'));
        $this->split($hillcrestContract, 4, $this->date(-45), 1, $this->day(-45, '14:20'));

        // Renewal offer for next year, with the new branch; sent and waiting for an answer.
        $cedarRenewal = $this->quotation($c['cedar'], $this->day(-6, '10:00'), [
            $line('PREMIUM', null, 10, 'Renewal, head office'),
            $line('PLUS', $this->branches['station'], 10, 'New branch: Station Road'),
        ], 'Renewal for next year with 10% loyalty discount, plus the new Station Road branch.');
        $this->markSent($cedarRenewal, $this->day(-5, '09:00'));

        // Draft prepared right after the lead was converted.
        $this->quotation($c['oakwood'], $this->day(-4, '11:30'), [$line('PRO')], 'First year of H-Mate PRO. Start date to be agreed.');

        // Payments, oldest first (PaymentController::store). Invoice numbers come from the
        // accounting system; HUB only records them.
        $this->payment($c['cedar'], $this->day(-299, '12:00'), 17988.00, 'bank transfer', 'INV-0871', 'TRX-30418');
        $this->payment($c['riverside'], $this->day(-249, '11:00'), 11988.00, 'bank transfer', 'INV-0889', 'TRX-31977');
        $this->payment($c['northgate'], $this->day(-199, '15:00'), 5988.00, 'bank transfer', 'INV-0912', 'TRX-33120');
        $this->payment($c['midtown'], $this->day(-99, '10:30'), 5389.20, 'bank transfer', 'INV-0987', 'TRX-40552', $midtown);
        $this->payment($c['lakeside'], $this->day(-69, '13:00'), 999.00, 'card', 'INV-0994');
        $this->payment($c['northgate'], $this->day(-59, '16:00'), 6000.00, 'bank transfer', 'INV-1003', 'TRX-44871');
        $this->payment($c['hillcrest'], $this->day(-44, '10:00'), 5994.00, 'bank transfer', 'INV-1017', 'TRX-45903', $hillcrestContract);
        $this->payment($c['northgate'], $this->day(-21, '11:30'), 499.00, 'card', 'INV-1029', null, null, $this->branches['westside']);
        $this->payment($c['hillcrest'], $this->day(-6, '12:15'), 2000.00, 'cheque', 'INV-1036', 'CHQ-000193', $hillcrestContract);
    }

    // QuotationController::store
    private function quotation(Client $client, Carbon $when, array $items, ?string $notes): Quotation
    {
        $this->at($when);
        $user = $this->users['staff'];

        $quotation = DB::transaction(function () use ($client, $items, $notes, $user) {
            $quotation = new Quotation([
                'client_id' => $client->id,
                'issue_date' => today()->toDateString(),
                'valid_until' => today()->addDays(30)->toDateString(),
                'currency' => Settings::currency(),
                'tax_percent' => 0,
                'notes' => $notes,
            ]);
            $quotation->status = 'draft';
            $quotation->created_by_user_id = $user->id;
            DocumentNumber::save($quotation, 'Q');
            $quotation->items()->createMany($items);

            return $quotation;
        });

        $this->commercialLog($quotation, 'Quotation created', ['number' => $quotation->number, 'client_id' => $quotation->client_id]);

        return $quotation;
    }

    // QuotationController::markSent
    private function markSent(Quotation $quotation, Carbon $when): void
    {
        $this->at($when);
        $quotation->update(['status' => 'sent']);
        $this->commercialLog($quotation, 'Quotation sent', ['number' => $quotation->number, 'client_id' => $quotation->client_id]);
    }

    // QuotationController::accept and createContract, with subscriptions for each line.
    private function accept(Quotation $quotation, Carbon $when): Contract
    {
        $this->at($when);
        $user = $this->users['staff'];
        $quotation->load('items.plan');
        $start = today();
        $endOf = fn (string $term, int $periods) => $term === 'annual' ? $start->copy()->addYearsNoOverflow($periods) : $start->copy()->addMonthsNoOverflow($periods);

        $contract = DB::transaction(function () use ($quotation, $start, $endOf, $user) {
            $contract = new Contract([
                'client_id' => $quotation->client_id,
                'quotation_id' => $quotation->id,
                'status' => 'active',
                'issue_date' => today(),
                'start_date' => $start,
                'end_date' => $quotation->items->map(fn ($item) => $endOf($item->term, $item->periods))->max(),
                'value' => $quotation->total(),
                'currency' => $quotation->currency,
                'notes' => $quotation->notes,
            ]);
            $contract->created_by_user_id = $user->id;
            DocumentNumber::save($contract, 'C');

            $contract->instalments()->create(['due_date' => $start, 'amount' => $contract->value, 'description' => 'Full contract value']);

            foreach ($quotation->items as $item) {
                $subscription = ClientProductSubscription::create([
                    'client_id' => $quotation->client_id,
                    'branch_id' => $item->branch_id,
                    'product_id' => $item->product_id,
                    'subscription_plan_id' => $item->subscription_plan_id,
                    'contract_id' => $contract->id,
                    'term' => $item->term,
                    'start_date' => $start,
                    'end_date' => $endOf($item->term, $item->periods),
                    'list_price' => round((float) $item->unit_price * $item->quantity, 2),
                    'discount_percent' => $item->discount_percent,
                    'price' => $item->pricePerTerm(),
                    'status' => 'active',
                    'notes' => "From quotation {$quotation->number}" . ($item->description ? ": {$item->description}" : ''),
                ]);

                ClientProductSubscriptionLog::create([
                    'client_product_subscription_id' => $subscription->id,
                    'client_id' => $subscription->client_id,
                    'product_id' => $subscription->product_id,
                    'changed_by_user_id' => $user->id,
                    'action' => 'created',
                    'effective_date' => $start,
                    'new_values' => $subscription->only(['subscription_plan_id', 'term', 'start_date', 'end_date', 'price', 'status']),
                    'note' => "From quotation {$quotation->number}, contract {$contract->number}",
                ]);
            }

            $quotation->forceFill(['status' => 'accepted', 'decided_at' => now()])->save();

            return $contract;
        });

        $this->commercialLog($quotation, 'Quotation accepted', ['number' => $quotation->number, 'client_id' => $quotation->client_id, 'contract' => $contract->number]);

        return $contract;
    }

    // ContractController::store
    private function contract(Client $client, Carbon $when, array $data): Contract
    {
        $this->at($when);

        $contract = DB::transaction(function () use ($client, $data) {
            $contract = new Contract($data + ['client_id' => $client->id, 'currency' => Settings::currency()]);
            $contract->created_by_user_id = $this->users['staff']->id;
            DocumentNumber::save($contract, 'C');
            $contract->instalments()->create(['due_date' => $contract->start_date, 'amount' => $contract->value, 'description' => 'Full contract value']);

            return $contract;
        });

        $this->commercialLog($contract, 'Contract created', ['number' => $contract->number, 'client_id' => $contract->client_id, 'status' => $contract->status]);

        return $contract;
    }

    // PaymentInstalmentController::split
    private function split(Contract $contract, int $count, string $firstDue, int $every, Carbon $when): void
    {
        $this->at($when);
        $totalCents = (int) round((float) $contract->value * 100);
        $eachCents = intdiv($totalCents, $count);
        $first = Carbon::parse($firstDue);

        DB::transaction(function () use ($contract, $count, $eachCents, $totalCents, $first, $every) {
            $contract->instalments()->delete();
            for ($i = 0; $i < $count; $i++) {
                $contract->instalments()->create([
                    'due_date' => $first->copy()->addMonthsNoOverflow($i * $every),
                    'amount' => ($i === $count - 1 ? $totalCents - $eachCents * ($count - 1) : $eachCents) / 100,
                    'description' => 'Instalment ' . ($i + 1) . " of {$count}",
                ]);
            }
        });

        $this->commercialLog($contract, "Schedule split into {$count} instalments", ['number' => $contract->number, 'scheduled_total' => $contract->fresh()->scheduledTotal()]);
    }

    // PaymentController::store (no invoice scan)
    private function payment(Client $client, Carbon $when, float $amount, string $method, string $invoice, ?string $reference = null, ?Contract $contract = null, ?Branch $branch = null): void
    {
        $this->at($when);
        $client->payments()->create([
            'amount' => $amount,
            'currency' => $contract ? Contract::whereKey($contract->id)->value('currency') : Settings::currency(),
            'paid_at' => today()->toDateString(),
            'method' => $method,
            'branch_id' => $branch?->id,
            'client_product_subscription_id' => $this->onlySubscriptionId($client, $branch?->id),
            'contract_id' => $contract?->id,
            'reference' => $reference,
            'invoice_reference' => $invoice,
        ]);
    }

    // PaymentController::onlySubscriptionId
    private function onlySubscriptionId(Client $client, ?int $branchId): ?int
    {
        $ids = $client->productSubscriptions()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->pluck('id');

        return $ids->count() === 1 ? $ids->first() : null;
    }

    private function commercialLog($subject, string $message, array $properties): void
    {
        activity('commercial')->causedBy($this->users['staff'])->performedOn($subject)->withProperties($properties)->log($message);
    }

    // ---------------------------------------------------------------- installation and tickets

    private function installationAndTickets(): void
    {
        $lee = $this->users['technical'];
        $priya = $this->users['support'];
        $northgate = $this->clients['northgate'];

        // InstallationController::store. The key is set the way issueApiKey() sets it, but fixed.
        $this->at($this->day(-90, '11:00'));
        $installation = Installation::create([
            'client_id' => $northgate->id,
            'product_id' => $this->hmate->id,
            'name' => 'Northgate main server',
            'instance_id' => 'NGD-HMATE-01',
            'webhook_url' => 'https://northgate-dental.example.com/api/hub/webhook',
            'status' => 'active',
            'notes' => 'Demo installation. The webhook address is a placeholder, so replies sent to H-Mate will not arrive.',
            'environment' => 'production',
            'hosting' => 'on_premise',
            'server_name' => 'NGD-SRV-01',
            'operating_system' => 'Linux',
            'cpu' => '8 cores',
            'ram_gb' => 32,
            'disk_gb' => 1000,
            'app_version' => '5.2',
            'tailscale_name' => 'ngd-srv-01',
            'tunnel_hostname' => 'northgate-dental.example.com',
            'technical_notes' => 'Server in the back office. Nightly backup to the local disk (see Backups).',
        ]);
        $installation->forceFill(['api_key_hash' => Installation::hashKey(self::API_KEY), 'api_key_last4' => substr(self::API_KEY, -4)])->save();
        activity('installations')->causedBy($lee)->performedOn($installation)
            ->withProperties(['instance_id' => $installation->instance_id, 'client_id' => $installation->client_id])
            ->log('Installation created; API key and webhook secret issued');
        $this->installation = $installation;

        // Created in the order they arrived, so the T- numbers follow the dates.

        // From H-Mate, answered and resolved.
        $this->apiCall($this->day(-6, '11:40'));
        [$printing] = TicketDesk::fromHmate($installation, [
            'external_id' => 'HM-4498',
            'subject' => 'Lab results printout cuts off the last page',
            'body' => 'When we print a full lab report the last page is missing. Shorter reports print fine.',
            'category' => 'Printing',
            'priority' => 'low',
            'reporter' => ['name' => 'Lab Front Desk', 'email' => 'lab.northgate@example.com'],
            'message_external_id' => 'HM-MSG-9911',
        ]);
        $this->at($this->day(-6, '14:50'));
        TicketDesk::update($printing, ['assigned_user_id' => $priya->id, 'department' => 'Support'], $priya);
        $this->at($this->day(-6, '15:05'));
        TicketDesk::staffReply($printing, $priya, 'Thanks for the report. This happens when the paper size in the print settings does not match the printer. Please set the paper size to A4 under Settings > Printing and print the report again.', false, null);
        $this->apiCall($this->day(-5, '09:30'));
        TicketDesk::customerMessage($printing, ['body' => 'Changed the paper size and the full report prints now. Thank you.', 'author_name' => 'Lab Front Desk', 'external_id' => 'HM-MSG-9930']);
        $this->at($this->day(-5, '10:00'));
        TicketDesk::update($printing, ['status' => 'resolved'], $priya);

        // From H-Mate, being worked on by the technical team and escalated.
        $this->apiCall($this->day(-2, '09:20'));
        [$sms] = TicketDesk::fromHmate($installation, [
            'external_id' => 'HM-4512',
            'subject' => 'Appointment reminder SMS not being sent',
            'body' => "Since yesterday patients are not getting appointment reminders. The SMS log in H-Mate shows 'gateway error'.",
            'category' => 'SMS',
            'priority' => 'high',
            'reporter' => ['name' => 'Reception Desk', 'email' => 'reception.northgate@example.com'],
            'message_external_id' => 'HM-MSG-9950',
        ]);
        $this->at($this->day(-2, '09:45'));
        TicketDesk::update($sms, ['assigned_user_id' => $lee->id, 'department' => 'Technical'], $lee);
        $this->at($this->day(-2, '10:30'));
        TicketDesk::staffReply($sms, $lee, 'We are checking the SMS settings on your server and will update you today.', false, null);
        $this->at($this->day(-2, '11:15'));
        TicketDesk::staffReply($sms, $lee, 'The SMS gateway answers 401: their SMS account token has expired. Asked the clinic manager to renew it with their SMS provider.', true, null);
        $this->apiCall($this->day(-1, '08:50'));
        TicketDesk::customerMessage($sms, ['body' => 'We renewed the SMS package this morning. Reminders are still not going out.', 'author_name' => 'Reception Desk', 'external_id' => 'HM-MSG-9961']);
        $this->at($this->day(-1, '09:10'));
        TicketDesk::update($sms, ['escalated' => true], $lee);

        // Taken by phone, waiting for the customer.
        $this->at($this->day(-2, '13:20'));
        $role = $this->manualTicket($priya, [
            'client_id' => $this->clients['cedar']->id,
            'subject' => 'Add a user role for part-time pharmacists',
            'body' => 'Phoned in: they want a role that can dispense medicines but not change prices.',
            'priority' => 'medium',
            'category' => 'User accounts',
            'reporter_name' => 'Rita Morales',
            'reporter_email' => 'rita.morales@example.com',
        ]);
        $this->at($this->day(-2, '13:25'));
        TicketDesk::update($role, ['assigned_user_id' => $priya->id, 'department' => 'Support'], $priya);
        $this->at($this->day(-2, '14:10'));
        TicketDesk::staffReply($role, $priya, 'Which screens should the new role see besides dispensing? Send us the list and we will set it up.', false, 'pending_customer');

        // Taken by phone, critical, not answered yet: past its first-response target.
        $this->at($this->minutesAgo(95));
        $outage = $this->manualTicket($priya, [
            'client_id' => $this->clients['lakeside']->id,
            'subject' => 'Cannot log in to H-Mate after a power cut',
            'body' => 'Called reception: after a power cut nobody can log in. The login page shows a database connection error.',
            'priority' => 'critical',
            'category' => 'Access',
            'reporter_name' => 'Victor Hale',
            'reporter_email' => 'victor.hale@example.com',
        ]);

        $this->tickets = compact('printing', 'role', 'sms', 'outage');
    }

    // TicketController::store: a ticket taken by phone or email.
    private function manualTicket(User $user, array $data): Ticket
    {
        $ticket = DB::transaction(function () use ($data) {
            $ticket = new Ticket(collect($data)->except('body')->all() + ['source' => 'manual', 'status' => 'new']);
            $ticket->last_activity_at = now();
            DocumentNumber::save($ticket, 'T');
            $ticket->messages()->create([
                'author_type' => 'customer',
                'author_name' => $data['reporter_name'] ?? null,
                'body' => $data['body'],
            ]);

            return $ticket;
        });

        activity('tickets')->causedBy($user)->performedOn($ticket)->withProperties(['number' => $ticket->number])->log('Ticket logged by staff');

        return $ticket;
    }

    // What AuthenticateInstallation records when the installation calls the API.
    private function apiCall(Carbon $when): void
    {
        $this->at($when);
        $installation = $this->installation;
        if (! $installation->last_seen_at || $installation->last_seen_at->lt(now()->subMinute())) {
            $installation->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
    }

    // ---------------------------------------------------------------- backups

    private function backups(): void
    {
        $lee = $this->users['technical'];

        // Healthy: reported by the installation every night (BackupApiController).
        $nightly = $this->backupTarget($this->day(-89, '12:00'), 'pending', [
            'client_id' => $this->clients['northgate']->id,
            'installation_id' => $this->installation->id,
            'name' => 'H-Mate nightly database backup',
            'type' => 'local',
            'schedule' => 'Every night at 02:00',
            'expected_every_hours' => 24,
            'location' => 'Server disk, backups folder',
            'capacity_gb' => 500,
        ]);
        foreach ([50, 26, 2] as $hoursAgo) {
            $finished = $this->now->copy()->subHours($hoursAgo);
            $this->apiCall($finished->copy()->addMinutes(3));
            $nightly->record('successful', $finished, null, 'api', null);
        }

        // Failed: the last copy did not upload; a follow-up is past its due date.
        $offsite = $this->backupTarget($this->day(-60, '10:00'), 'successful', [
            'client_id' => $this->clients['cedar']->id,
            'name' => 'Offsite copy to cloud storage',
            'type' => 'cloud',
            'schedule' => 'Daily 03:00',
            'expected_every_hours' => 24,
            'location' => 'Cloud bucket cedar-demo-backups',
            'capacity_gb' => 200,
        ]);
        $this->backupResult($offsite, $this->day(-4, '09:00'), 'successful', $this->day(-4, '03:20'), null);
        $this->backupResult($offsite, $this->day(-2, '08:30'), 'failed', null, 'Upload failed: the storage quota is full.');
        $this->at($this->day(-2, '08:45'));
        $action = 'Ask Cedar Pharmacy to raise the storage quota or remove old copies';
        $offsite->followups()->create(['action' => $action, 'assigned_user_id' => $lee->id, 'due_date' => $this->date(-1), 'created_by_user_id' => $lee->id]);
        $this->backupLog($offsite, 'Follow-up added: ' . $action);

        // Out of date: weekly, and the last success is more than a week old.
        $weekly = $this->backupTarget($this->day(-120, '14:00'), 'successful', [
            'client_id' => $this->clients['lakeside']->id,
            'name' => 'Weekly NAS backup',
            'type' => 'nas',
            'schedule' => 'Sundays 22:00',
            'expected_every_hours' => 168,
            'location' => 'NAS in the server room',
            'capacity_gb' => 2000,
        ]);
        $this->backupResult($weekly, $this->day(-15, '09:00'), 'successful', $this->day(-16, '22:40'), null);
        $this->backupResult($weekly, $this->day(-8, '09:00'), 'successful', $this->day(-9, '22:35'), null);
    }

    // BackupController::store
    private function backupTarget(Carbon $when, string $status, array $data): BackupTarget
    {
        $this->at($when);
        $target = BackupTarget::create($data);
        $target->record($status, null, 'Backup added', 'manual', $this->users['technical']);
        $this->backupLog($target, 'Backup added');

        return $target;
    }

    // BackupController::record
    private function backupResult(BackupTarget $target, Carbon $when, string $status, ?Carbon $lastSuccess, ?string $note): void
    {
        $this->at($when);
        $target->record($status, $lastSuccess, $note, 'manual', $this->users['technical']);
        $this->backupLog($target, 'Backup result recorded: ' . config("backups.statuses.{$status}"));
    }

    private function backupLog(BackupTarget $target, string $message): void
    {
        activity('backups')->causedBy($this->users['technical'])->performedOn($target)
            ->withProperties(['name' => $target->name, 'client_id' => $target->client_id])
            ->log($message);
    }

    // ---------------------------------------------------------------- live access

    private function liveAccess(): void
    {
        $dana = $this->users['admin'];
        $lee = $this->users['technical'];
        $priya = $this->users['support'];

        // Finished: approved, used, ended when its time ran out, summary written afterwards.
        $past = $this->requestAccess($priya, $this->day(-3, '13:30'), [
            'client_id' => $this->clients['lakeside']->id,
            'environment' => 'production',
            'reason' => 'The lab results export stopped after the last update; check the export job on the server.',
            'scope' => 'Read the export job settings and logs. Restart the export service if needed. No data changes.',
            'requested_minutes' => 60,
            'technician_user_id' => $priya->id,
        ]);
        $this->approveAccess($past, $dana, 60, $this->day(-3, '13:45'));
        $this->startAccess($past, $this->day(-3, '13:55'));
        $this->expireAccess($past);
        $this->at($this->day(-3, '15:10'));
        $summary = [
            'work_performed' => 'Checked the export job. It stopped because the export folder path changed in the update.',
            'actions_taken' => 'Set the export folder back to the shared folder and restarted the export service. Ran one export to confirm.',
            'outcome' => 'resolved',
            'follow_up' => null,
        ];
        $this->accessChange($past, ['revoked', 'expired'], $summary);
        $this->accessLog($past, 'Work summary recorded', $priya);

        // In session now, for the open SMS ticket.
        $live = $this->requestAccess($lee, $this->minutesAgo(25), [
            'client_id' => $this->clients['northgate']->id,
            'installation_id' => $this->installation->id,
            'ticket_id' => $this->tickets['sms']->id,
            'environment' => 'production',
            'reason' => "Ticket {$this->tickets['sms']->number}: reminder SMS are not sent. Check the gateway settings and the notification service.",
            'scope' => 'Read the SMS settings and logs on the H-Mate server. Restart the notification service if needed. No data changes.',
            'requested_minutes' => 240,
            'technician_user_id' => $lee->id,
        ]);
        $this->approveAccess($live, $dana, 180, $this->minutesAgo(15));
        $this->startAccess($live, $this->minutesAgo(10));
    }

    // AccessRequestController::store (the approvers' email is not sent)
    private function requestAccess(User $user, Carbon $when, array $data): AccessRequest
    {
        $this->at($when);
        $access = new AccessRequest($data);
        $access->requested_by_user_id = $user->id;
        $access->status = 'pending';
        DocumentNumber::save($access, 'A');
        $this->accessLog($access, 'Access requested', $user);

        return $access;
    }

    // AccessRequestController::decide (approve)
    private function approveAccess(AccessRequest $access, User $approver, int $minutes, Carbon $when): void
    {
        $this->at($when);
        $this->accessChange($access, ['pending'], [
            'approver_user_id' => $approver->id, 'decided_at' => now(), 'decision_note' => null,
            'status' => 'approved', 'approved_minutes' => $minutes, 'expires_at' => now()->addMinutes($minutes),
        ]);
        $this->accessLog($access, "Approved for {$access->approved_minutes} minutes", $approver);
    }

    // AccessRequestController::start
    private function startAccess(AccessRequest $access, Carbon $when): void
    {
        $this->at($when);
        $this->accessChange($access, ['approved'], ['status' => 'active', 'started_at' => now()]);
        $this->accessLog($access, 'Session started', $access->technician);
    }

    // The access:expire command, a minute after the window closed.
    private function expireAccess(AccessRequest $access): void
    {
        $this->at($access->expires_at->copy()->addMinute());
        AccessRequest::whereKey($access->id)->whereIn('status', AccessRequest::LIVE)
            ->update(['status' => 'expired', 'ended_at' => $access->expires_at]);
        activity('access')->performedOn($access)
            ->withProperties(['number' => $access->number, 'client_id' => $access->client_id, 'status' => 'expired'])
            ->log('Access expired');
        $access->refresh();
    }

    // AccessRequestController::tryTransition
    private function accessChange(AccessRequest $access, array $from, array $values): void
    {
        $changed = AccessRequest::whereKey($access->id)->whereIn('status', $from)->update($values);
        if ($changed) {
            $access->forceFill($values)->syncOriginal();
        }
    }

    private function accessLog(AccessRequest $access, string $message, ?User $user): void
    {
        activity('access')->causedBy($user)->performedOn($access)
            ->withProperties(['number' => $access->number, 'client_id' => $access->client_id, 'status' => $access->status, 'ip' => request()->ip()])
            ->log($message);
    }

    // ---------------------------------------------------------------- credential vault

    private function vault(): void
    {
        $this->at($this->day(-88, '10:00'));
        $this->credential([
            'client_id' => $this->clients['northgate']->id,
            'label' => 'Demo router admin',
            'kind' => 'admin_account',
            'username' => 'admin',
            'host' => '192.0.2.1',
            'notes' => 'Clinic internet router. Fake entry for the demo.',
        ], 'demo-router-password-not-real');

        $this->at($this->day(-88, '10:05'));
        $this->credential([
            'client_id' => $this->clients['northgate']->id,
            'installation_id' => $this->installation->id,
            'label' => 'H-Mate server login',
            'kind' => 'server',
            'username' => 'hmate-admin',
            'host' => 'northgate-dental.example.com',
            'notes' => 'Fake entry for the demo.',
        ], 'demo-server-password-not-real');

        $this->at($this->day(-58, '16:30'));
        $this->credential([
            'client_id' => $this->clients['cedar']->id,
            'label' => 'SMS gateway API token',
            'kind' => 'api_key',
            'host' => 'sms.example.com',
            'notes' => 'Fake entry for the demo.',
        ], 'demo-token-0000-0000-not-real');

        // Issued with the API key in the real flow (InstallationController::store). Set last, so the
        // staff replies seeded on its tickets did not try to reach the placeholder webhook address.
        $this->at($this->now);
        $this->installation->issueWebhookSecret();
    }

    // VaultController::store
    private function credential(array $data, string $secret): void
    {
        $lee = $this->users['technical'];
        $credential = new VaultCredential($data);
        $credential->secret = $secret;
        $credential->secret_changed_at = now();
        $credential->created_by_user_id = $lee->id;
        $credential->updated_by_user_id = $lee->id;
        $credential->save();

        activity('vault')->causedBy($lee)->performedOn($credential)
            ->withProperties([
                'label' => $credential->label,
                'client_id' => $credential->client_id,
                'ip' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 200),
            ])
            ->log('Credential created');
    }

    // ---------------------------------------------------------------- output and clock

    private function report(): void
    {
        if (! $this->command) {
            return;
        }

        $this->command->newLine();
        $this->command->info('Demo data ready. Every account uses the password "' . self::PASSWORD . '".');
        $this->command->table(['Email', 'Role'], collect($this->users)->map(fn (User $u) => [$u->email, $u->roleLabel()])->values()->all());
        $this->command->line("Demo installation API key ({$this->installation->name}, {$this->clients['northgate']->name}):");
        $this->command->line('  ' . self::API_KEY);
        $this->command->newLine();
        $this->command->line('Create a ticket through the H-Mate API (with `php artisan serve` running):');
        $this->command->line(self::curlCommand());
        $this->command->newLine();
    }

    // Moves the clock to when something happened: timestamps, logs and document years follow it.
    private function at(Carbon $moment): void
    {
        Carbon::setTestNow($moment);
    }

    // A time on a day before today. Only past days get a fixed time, so it is never in the future.
    private function day(int $offset, string $time): Carbon
    {
        return $this->today->copy()->addDays($offset)->setTimeFromTimeString($time);
    }

    private function minutesAgo(int $minutes): Carbon
    {
        return $this->now->copy()->subMinutes($minutes);
    }

    private function date(int $offset): string
    {
        return $this->today->copy()->addDays($offset)->toDateString();
    }
}
