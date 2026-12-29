<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Lead;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function index(Request $request)
    {
        // The old ?stage= (a stage, or "due") is ?view= now; its address still works.
        $stage = $request->query('stage');
        if (is_string($stage) && $stage !== '' && ! $request->has('view')) {
            return redirect(ListPage::url(['stage' => null, 'view' => $stage]));
        }

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $staff = $this->staff();
        $owner = $request->query('owner');
        $owner = is_string($owner) && ctype_digit($owner) ? (int) $owner : null;
        // The sources the leads have (the form offers config('leads.sources'), older leads may differ).
        $sources = Lead::whereNotNull('source')->where('source', '!=', '')->distinct()->orderBy('source')->pluck('source');
        $source = $request->query('source');
        $source = is_string($source) && $sources->contains($source) ? $source : null;

        $filtered = fn () => Lead::query()
            ->when($owner, fn ($q, $id) => $q->where('owner_user_id', $id))
            ->when($source, fn ($q, $s) => $q->where('source', $s))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('company_name', 'like', "%{$search}%")
                ->orWhere('contact_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")));

        // Open leads (the default), those with a follow-up due today or earlier, and each stage.
        $scopes = [
            'open' => fn ($q) => $q->open(),
            'due' => fn ($q) => $q->open()->whereDate('next_follow_up_on', '<=', today()),
        ];
        foreach (array_keys(config('leads.stages')) as $key) {
            $scopes[$key] = fn ($q) => $q->where('stage', $key);
        }
        $byStage = $filtered()->select('stage', DB::raw('count(*) as leads'))->groupBy('stage')->pluck('leads', 'stage');
        $views = [
            'open' => ['Open', (int) $byStage->except(Lead::CLOSED)->sum(), null],
            'due' => ['Follow-up due', $scopes['due']($filtered())->count(), 'warning'],
        ];
        foreach (config('leads.stages') as $key => $label) {
            $views[$key] = [$label, (int) $byStage->get($key, 0), null];
        }
        $view = ListPage::view($request, $views);

        // The expected value of the leads in the view, per currency, so values entered under
        // different currency settings are not added up.
        $value = $scopes[$view]($filtered())->select('currency', DB::raw('coalesce(sum(expected_value), 0) as value'))
            ->groupBy('currency')->pluck('value', 'currency')->map(fn ($v) => (float) $v)->sortKeys()->all();

        $columns = ['company' => 'asc', 'value' => 'desc', 'followup' => 'asc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'followup');
        $leads = ListPage::paginateQuery($scopes[$view]($filtered())->with(['product:id,name', 'owner:id,name'])
            // $dir is asc or desc (ListPage::sort), never the request's own text.
            ->when($sort === 'company', fn ($q) => $q->orderByRaw('lower(company_name) ' . $dir))
            ->when($sort === 'value', fn ($q) => $q->orderByRaw('expected_value is null')->orderBy('expected_value', $dir))
            // The default, as before: the soonest follow-up first, leads without one last.
            ->when($sort === 'followup', fn ($q) => $q->orderByRaw('next_follow_up_on is null')->orderBy('next_follow_up_on', $dir))
            ->latest('id'));

        return view('leads.index', [
            'leads' => $leads,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'value' => $value,
            'staff' => $staff,
            'owner' => $owner,
            'sources' => $sources,
            'source' => $source,
        ]);
    }

    public function create()
    {
        return view('leads.form', $this->formData(new Lead(['owner_user_id' => auth()->id()])));
    }

    public function store(Request $request)
    {
        $lead = new Lead($this->validated($request));
        $lead->stage = 'new';
        $lead->save();
        $lead->activities()->create(['user_id' => $request->user()->id, 'type' => 'stage', 'body' => 'Lead created']);

        return redirect()->route('leads.show', $lead)->with('success', 'Lead added.');
    }

    public function show(Lead $lead)
    {
        $lead->load(['product', 'plan', 'owner', 'client', 'activities.user']);

        return view('leads.show', ['lead' => $lead, 'staff' => $this->staff()]);
    }

    public function edit(Lead $lead)
    {
        return view('leads.form', $this->formData($lead));
    }

    public function update(Request $request, Lead $lead)
    {
        $lead->update($this->validated($request));

        return redirect()->route('leads.show', $lead)->with('success', 'Lead updated.');
    }

    public function stage(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(config('leads.stages')))],
            'lost_reason' => 'nullable|required_if:stage,lost|string|max:255',
        ], ['lost_reason.required_if' => 'Say why the lead was lost.']);

        // Checked on the locked row, not the copy loaded with the request: a convert that commits
        // in between makes the lead a client, and a client is not moved out of Won.
        $converted = DB::transaction(function () use ($lead, $data, $request) {
            $current = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            if ($current->client_id && $data['stage'] !== 'won') {
                return true;
            }

            if ($data['stage'] !== $current->stage) {
                $from = $current->stageLabel();
                $current->stage = $data['stage'];
                $current->lost_reason = $data['stage'] === 'lost' ? $data['lost_reason'] : null;
                // Its own date, because updated_at moves with every later edit of a won lead.
                $current->won_at = $data['stage'] === 'won' ? now() : null;
                $current->save();
                $current->activities()->create([
                    'user_id' => $request->user()->id, 'type' => 'stage',
                    'body' => "Stage: {$from} → {$current->stageLabel()}" . ($current->lost_reason ? " ({$current->lost_reason})" : ''),
                ]);
            }

            return false;
        });
        abort_if($converted, 422, 'This lead is already a client.');

        return redirect()->route('leads.show', $lead)->with('success', 'Stage updated.');
    }

    public function activity(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('leads.activity_types')))],
            'body' => 'required|string|max:5000',
            'next_follow_up_on' => 'nullable|date',
        ]);

        $lead->activities()->create(['user_id' => $request->user()->id, 'type' => $data['type'], 'body' => $data['body']]);
        if ($request->has('next_follow_up_on')) {
            $lead->update(['next_follow_up_on' => $data['next_follow_up_on']]);
        }

        return redirect()->route('leads.show', $lead)->with('success', 'Follow-up recorded.');
    }

    // Won lead => client (and contact), then on to a quotation with the client and product filled in.
    public function convert(Request $request, Lead $lead)
    {
        abort_unless($request->user()->can('clients.edit'), 403);
        if ($lead->client_id) {
            return redirect()->route('clients.show', $lead->client_id);
        }
        if ($lead->stage !== 'won') {
            return back()->with('error', 'Mark the lead as Won before converting it.');
        }

        $client = DB::transaction(function () use ($lead, $request) {
            // Two clicks (or two people) can both pass the check above. The row lock makes the
            // second wait for the first, and then it sees the client the first one made.
            $current = Lead::whereKey($lead->id)->lockForUpdate()->first();
            if ($current->client_id) {
                $lead->client_id = $current->client_id;

                return null;
            }
            // Marked lost (or moved back) after this request loaded it.
            if ($current->stage !== 'won') {
                return false;
            }

            $client = Client::create(['name' => $current->company_name, 'location' => $current->location]);
            if ($current->contact_name || $current->email || $current->phone) {
                $client->contacts()->create(['name' => $current->contact_name ?: $current->company_name, 'email' => $current->email, 'phone' => $current->phone]);
            }
            $current->forceFill(['client_id' => $client->id, 'converted_at' => now()])->save();
            $current->activities()->create(['user_id' => $request->user()->id, 'type' => 'stage', 'body' => "Converted to client {$client->name}"]);

            return $client;
        });
        if ($client === false) {
            return back()->with('error', 'Mark the lead as Won before converting it.');
        }
        if (! $client) {
            return redirect()->route('clients.show', $lead->client_id);
        }

        if ($request->user()->can('commercial.edit')) {
            return redirect()->route('quotations.create', array_filter([
                'client_id' => $client->id, 'product_id' => $lead->product_id, 'subscription_plan_id' => $lead->subscription_plan_id,
                'quantity' => $lead->branches_count, 'lead_id' => $lead->id,
            ]))->with('success', "Client {$client->name} created from the lead. Now prepare the quotation.");
        }

        return redirect()->route('clients.show', $client)->with('success', "Client {$client->name} created from the lead.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'company_name' => 'required|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:100',
            // integer: exists alone accepts a list of ids (product_id[]=1), which cannot be saved.
            'product_id' => 'nullable|integer|exists:products,id',
            'subscription_plan_id' => ['nullable', 'integer', Rule::exists('subscription_plans', 'id')->where('product_id', $request->input('product_id'))],
            'branches_count' => 'nullable|integer|min:0|max:10000',
            'expected_value' => 'nullable|numeric|min:0|max:9999999999.99', // decimal(12,2)
            'owner_user_id' => ['nullable', Rule::in($this->staff()->pluck('id')->all())],
            'next_follow_up_on' => 'nullable|date',
            'notes' => 'nullable|string|max:5000',
        ], ['subscription_plan_id.exists' => 'The plan must belong to the chosen product.'], [
            'company_name' => 'company / clinic',
            'contact_name' => 'contact person',
            'product_id' => 'product',
            'subscription_plan_id' => 'plan',
            'branches_count' => 'branches',
            'owner_user_id' => 'owner',
            'next_follow_up_on' => 'next follow-up',
        ]);
    }

    private function formData(Lead $lead): array
    {
        return [
            'lead' => $lead,
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'plans' => SubscriptionPlan::whereNotNull('product_id')->orderBy('name')->get(['id', 'name', 'product_id']),
            'staff' => $this->staff(),
        ];
    }

    private function staff()
    {
        return User::orderBy('name')->get()->filter(fn (User $u) => $u->hasPermission('leads.edit'))->values();
    }
}
