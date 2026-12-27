<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Installation;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\Ticket;
use Illuminate\Http\Request;

// One search box across HUB. Each group is searched only if the user may see that area.
class SearchController extends Controller
{
    private const LIMIT = 8;

    public function __invoke(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $user = $request->user();
        $groups = [];

        if (mb_strlen($q) >= 2) {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $add = function (string $title, string $permission, \Closure $find) use (&$groups, $user) {
                if ($user->can($permission) && ($items = $find())->isNotEmpty()) {
                    $groups[] = ['title' => $title, 'items' => $items];
                }
            };

            $add('Clients', 'clients.view', fn () => Client::where('name', 'like', $like)->orWhere('location', 'like', $like)->limit(self::LIMIT)->get()
                ->map(fn ($c) => ['label' => $c->name, 'detail' => $c->location, 'url' => route('clients.show', $c)]));
            $add('Branches', 'clients.view', fn () => Branch::with('client')->where('name', 'like', $like)->limit(self::LIMIT)->get()
                ->map(fn ($b) => ['label' => $b->name, 'detail' => $b->client?->name, 'url' => route('clients.show', $b->client_id)]));
            $add('Contacts', 'clients.view', fn () => Contact::with('client')->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like))
                ->whereNotNull('client_id')->limit(self::LIMIT)->get()
                ->map(fn ($c) => ['label' => $c->name, 'detail' => collect([$c->client?->name, $c->email, $c->phone])->filter()->implode(' · '), 'url' => route('clients.show', $c->client_id)]));
            $add('Quotations', 'commercial.view', fn () => Quotation::with('client')->where('number', 'like', $like)->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like))->latest('id')->limit(self::LIMIT)->get()
                ->map(fn ($x) => ['label' => $x->number, 'detail' => $x->client?->name . ' · ' . $x->statusLabel(), 'url' => route('quotations.show', $x)]));
            $add('Contracts', 'commercial.view', fn () => Contract::with('client')->where('number', 'like', $like)->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like))->latest('id')->limit(self::LIMIT)->get()
                ->map(fn ($x) => ['label' => $x->number, 'detail' => $x->client?->name . ' · ' . $x->statusLabel(), 'url' => route('contracts.show', $x)]));
            $add('Payments', 'payments.view', fn () => Payment::with('client')->where(fn ($w) => $w->where('reference', 'like', $like)->orWhere('invoice_reference', 'like', $like))->latest('id')->limit(self::LIMIT)->get()
                ->map(fn ($p) => ['label' => trim(($p->invoice_reference ? "Inv. {$p->invoice_reference} " : '') . ($p->reference ?? '')), 'detail' => $p->client?->name . ' · ' . $p->paid_at?->format('Y-m-d') . ' · ' . number_format((float) $p->amount, 2), 'url' => route('clients.show', $p->client_id)]));
            $add('Tickets', 'tickets.view', fn () => Ticket::with('client')->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('subject', 'like', $like)->orWhere('external_id', 'like', $like))->latest('id')->limit(self::LIMIT)->get()
                ->map(fn ($t) => ['label' => "{$t->number} · {$t->subject}", 'detail' => $t->client?->name . ' · ' . $t->status, 'url' => route('tickets.show', $t)]));
            $add('Installations', 'installations.manage', fn () => Installation::with('client')->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('instance_id', 'like', $like)->orWhere('server_name', 'like', $like))->limit(self::LIMIT)->get()
                ->map(fn ($i) => ['label' => $i->name, 'detail' => $i->client?->name . ' · ' . $i->instance_id, 'url' => route('installations.show', $i)]));
            $add('Backups', 'backups.view', fn () => BackupTarget::with('client')->where('name', 'like', $like)->limit(self::LIMIT)->get()
                ->map(fn ($b) => ['label' => $b->name, 'detail' => $b->client?->name . ' · ' . $b->healthLabel(), 'url' => route('backups.show', $b)]));
            $add('Leads', 'leads.view', fn () => Lead::where(fn ($w) => $w->where('company_name', 'like', $like)->orWhere('contact_name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like))->limit(self::LIMIT)->get()
                ->map(fn ($l) => ['label' => $l->company_name, 'detail' => $l->stageLabel(), 'url' => route('leads.show', $l)]));
            $add('Live access', 'access.view', fn () => AccessRequest::with('client')->where('number', 'like', $like)->latest('id')->limit(self::LIMIT)->get()
                ->map(fn ($a) => ['label' => $a->number, 'detail' => $a->client?->name . ' · ' . $a->statusLabel(), 'url' => route('access.show', $a)]));
        }

        return view('search', compact('q', 'groups'));
    }
}
