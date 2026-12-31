<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Installation;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\TicketDesk;
use App\Services\TicketWebhooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

// The ticket API used by H-Mate installations. See docs/hmate-ticket-api.md.
class TicketApiController extends Controller
{
    public function store(Request $request)
    {
        $installation = $this->installation($request);
        $data = $request->validate([
            'external_id' => 'required|string|max:100',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:20000',
            'category' => 'nullable|string|max:100',
            'priority' => ['nullable', Rule::in(array_keys(config('tickets.priorities')))],
            'reporter' => 'nullable|array',
            'reporter.name' => 'nullable|string|max:255',
            'reporter.email' => 'nullable|email|max:255',
            'message_external_id' => 'nullable|string|max:100',
        ] + $this->attachmentRules());

        [$ticket, $created] = TicketDesk::fromHmate($installation, $data);

        return response()->json($this->ticketJson($ticket->fresh()), $created ? 201 : 200);
    }

    public function show(Request $request, string $ticket)
    {
        $ticket = $this->ticket($request, $ticket);

        return response()->json($this->ticketJson($ticket) + [
            'messages' => $ticket->messages()->where('is_internal', false)->with('user', 'attachments')->get()
                ->map(fn (TicketMessage $m) => [
                    'id' => $m->id,
                    'external_id' => $m->external_id,
                    'from' => $m->author_type,
                    'author_name' => $m->authorLabel(),
                    'body' => $m->body,
                    'created_at' => $m->created_at?->copy()->utc()->toIso8601String(),
                    'attachments' => $m->attachments->map(fn ($a) => TicketWebhooks::attachmentPayload($a))->values(),
                ])->values(),
        ]);
    }

    public function storeMessage(Request $request, string $ticket)
    {
        $ticket = $this->ticket($request, $ticket);
        $data = $request->validate([
            'body' => 'required|string|max:20000',
            'author_name' => 'nullable|string|max:255',
            'external_id' => 'nullable|string|max:100',
        ] + $this->attachmentRules());

        [$message, $created] = TicketDesk::customerMessage($ticket, $data);

        return response()->json([
            'id' => $message->id,
            'external_id' => $message->external_id,
            'ticket' => $this->ticketJson($ticket->fresh()),
        ], $created ? 201 : 200);
    }

    // Signed link sent in webhooks so H-Mate can fetch files staff attached to a reply.
    public function attachment(Attachment $attachment)
    {
        $owner = $attachment->attachable;
        abort_unless($owner instanceof TicketMessage && ! $owner->is_internal, 404);

        $disk = Storage::disk(config('commercial.attachments_disk'));
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }

    private function attachmentRules(): array
    {
        $types = config('commercial.attachment_types');
        $maxBytes = config('tickets.api.max_attachment_kb') * 1024;

        return [
            'attachments' => 'nullable|array|max:' . config('tickets.api.max_attachments'),
            // bail: the checks below assume a string and would throw on an array.
            'attachments.*.name' => ['bail', 'required', 'string', 'max:255', function ($attribute, $value, $fail) use ($types) {
                if (! in_array(strtolower(pathinfo($value, PATHINFO_EXTENSION)), $types, true)) {
                    $fail('Attachment type not allowed. Allowed: ' . implode(', ', $types) . '.');
                }
            }],
            'attachments.*.mime_type' => 'nullable|string|max:100',
            'attachments.*.content_base64' => ['bail', 'required', 'string', function ($attribute, $value, $fail) use ($maxBytes) {
                $bytes = base64_decode($value, true);
                if ($bytes === false || $bytes === '') {
                    $fail('Attachment content is not valid base64.');
                } elseif (strlen($bytes) > $maxBytes) {
                    $fail('Attachment is larger than ' . intdiv($maxBytes, 1024) . ' KB.');
                }
            }],
        ];
    }

    private function installation(Request $request): Installation
    {
        return $request->attributes->get('installation');
    }

    // By HUB number (T-2027-0001) or by H-Mate's own ticket id, only within this installation.
    private function ticket(Request $request, string $reference): Ticket
    {
        return Ticket::where('installation_id', $this->installation($request)->id)
            ->where(fn ($q) => $q->where('number', $reference)->orWhere('external_id', $reference))
            ->firstOr(fn () => abort(response()->json(['message' => 'Ticket not found.'], 404)));
    }

    // Times in the API are UTC (+00:00) whatever APP_TIMEZONE is: see docs/hmate-ticket-api.md.
    private function ticketJson(Ticket $ticket): array
    {
        return [
            'number' => $ticket->number,
            'external_id' => $ticket->external_id,
            'status' => $ticket->status,
            'status_label' => $ticket->statusLabel(),
            'priority' => $ticket->priority,
            'created_at' => $ticket->created_at?->copy()->utc()->toIso8601String(),
            'updated_at' => $ticket->last_activity_at?->copy()->utc()->toIso8601String(),
        ];
    }
}
