# H-Mate ↔ HUB ticket API

How a customer's H-Mate (or the AI agent inside it) sends tickets to HUB, and how HUB sends
staff replies back. Customers keep using the ticket section in H-Mate; HUB is where JCT staff
work the tickets.

```
H-Mate (customer)  ── POST /api/v1/tickets, /messages ──▶  HUB
H-Mate (customer)  ◀── POST webhook_url (signed) ─────────  HUB   (staff replies, status changes)
```

## Setup per installation

1. In HUB go to **Installations → Add installation**. Fill in the client, branch, the
   installation's own id (`instance_id`) and the webhook URL on the customer's tunnel address,
   e.g. `https://clinic-a.example.com/api/hub/webhook`.
2. HUB shows an **API key** and a **webhook secret** once. Put both in H-Mate's settings.
3. Press **Send test** on the installation page. H-Mate should answer `2xx` to the `ping` event.

A key can be replaced at any time from the installation page; the old key stops working at once.
Setting the installation to *Retired* disables its key.

## Calling HUB

- Base URL: `https://<hub host>/api/v1`
- Header: `Authorization: Bearer <API key>`
- JSON in, JSON out. Errors use HTTP status codes; validation errors are `422` with an
  `errors` object per field.
- Limit: 120 requests per minute per installation (`429` when exceeded; wait and retry).
- Times: every time HUB sends, in answers and webhooks, is UTC in ISO-8601 with `+00:00`. A time
  you send with an offset (`+02:00`, `Z`) is converted; one without an offset is read as UTC.

### Create a ticket

`POST /tickets`

```json
{
  "external_id": "HM-1001",
  "subject": "Receipt printer not printing",
  "body": "Since this morning the printer does nothing.",
  "priority": "high",
  "category": "Hardware",
  "reporter": { "name": "Reception", "email": "reception@clinic.example" },
  "message_external_id": "HM-MSG-5001",
  "attachments": [
    { "name": "error.png", "mime_type": "image/png", "content_base64": "iVBORw0KGgo..." }
  ]
}
```

| Field | Required | Notes |
|---|---|---|
| `external_id` | yes | H-Mate's own ticket id. Sending the same id again returns the existing ticket (`200`) instead of making a new one, so retries are safe. |
| `subject`, `body` | yes | Plain text. |
| `priority` | no | `low`, `medium` (default), `high`, `critical`. |
| `category` | no | Free text. |
| `reporter.name`, `reporter.email` | no | |
| `message_external_id` | no | H-Mate's id for the first message. |
| `attachments` | no | Up to 5 files, 5 MB each, base64. Allowed: pdf, jpg, jpeg, png, doc, docx, xls, xlsx, csv, txt. |

Response `201 Created` (or `200` when the ticket already existed):

```json
{
  "number": "T-2027-0001",
  "external_id": "HM-1001",
  "status": "new",
  "status_label": "New",
  "priority": "high",
  "created_at": "2027-01-10T09:00:00+00:00",
  "updated_at": "2027-01-10T09:00:00+00:00"
}
```

The ticket is linked automatically to the installation's client and branch and to their
subscription for the installation's product.

### Add a customer message

`POST /tickets/{ticket}/messages`. `{ticket}` is either HUB's number (`T-2027-0001`) or H-Mate's
`external_id`.

```json
{ "body": "Still not working after restart.", "author_name": "Reception", "external_id": "HM-MSG-5002", "attachments": [] }
```

- `external_id` is optional but recommended: the same id twice returns the stored message (`200`).
- A message on a ticket that is *Pending Customer*, *Resolved* or *Closed* opens it again.
- Response `201`: `{ "id": 12, "external_id": "HM-MSG-5002", "ticket": { ...as above } }`.

### Read a ticket

`GET /tickets/{ticket}` returns the ticket and every message visible to the customer (internal
staff notes are never included). Use this to resync if webhooks were missed. Each message's
`attachments` have the same `name`, `size`, `mime_type` and signed `url` as in the webhooks
below; a new link, valid for 7 days, is issued on every read.

## Webhooks from HUB

HUB sends `POST <webhook_url>` with a JSON body when staff reply or change a ticket's status.

Headers:

| Header | Value |
|---|---|
| `X-Hub-Event` | `ticket.message`, `ticket.status` or `ping` |
| `X-Hub-Delivery` | Delivery id. The same id is used on every retry; ignore ids you have already processed. |
| `X-Hub-Timestamp` | Unix time in seconds |
| `X-Hub-Signature` | `sha256=` + hex HMAC-SHA256 of `"{timestamp}.{raw body}"` with the webhook secret |

`ticket.message`:

```json
{
  "event": "ticket.message",
  "delivery_id": 41,
  "installation": "hm-north-01",
  "ticket": { "number": "T-2027-0001", "external_id": "HM-1001", "status": "in_progress", "status_label": "In Progress", "priority": "high", "updated_at": "2027-01-10T09:20:00+00:00" },
  "message": {
    "id": 57,
    "body": "Please restart the printer service and try again.",
    "author_name": "Sara (JCT Support)",
    "created_at": "2027-01-10T09:20:00+00:00",
    "attachments": [
      { "name": "steps.pdf", "size": 20480, "mime_type": "application/pdf", "url": "https://<hub host>/api/v1/attachments/9?expires=...&signature=..." }
    ]
  }
}
```

Attachment links are signed and work for 7 days without the API key.

`ticket.status` has the same `ticket` object and no `message`.

The `ticket` object is always the ticket's state when the request is sent, also on a retry, not
its state when the event happened. Deliveries can arrive out of order (a retry can land after a
newer event), so keep the `ticket.updated_at` you last applied and ignore a `ticket` object whose
`updated_at` is older. Still store the `message` of such an event.

### Verifying the signature (PHP)

```php
$body = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_HUB_TIMESTAMP'] ?? '';
$expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $webhookSecret);

if (! hash_equals($expected, $_SERVER['HTTP_X_HUB_SIGNATURE'] ?? '') || abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit;
}
```

### Retries

Answer `2xx` once the message is stored. Any other answer, or no answer within 5 seconds, is a
failure. HUB retries after 1, 5, 15, 30, 60, 120, 240 and 480 minutes, then marks the delivery
failed. Failed deliveries are listed on the installation page in HUB with a **Retry now** button.

## Backup status (optional)

`POST /backups` lets an installation report its own backup result, so staff do not have to
update it by hand.

```json
{ "name": "Nightly database", "type": "nas", "status": "successful", "last_success_at": "2027-01-10T02:05:00+02:00", "note": "4.2 GB" }
```

`status` is `successful`, `failed`, `pending` or `not_configured`; `type` is `local`, `cloud`,
`nas` or `other`. The first report for a name creates the backup record (`201`); later reports
update it (`200`). The response includes `health`: `ok`, `failed`, `outdated`, `not_configured`
or `unknown`.

## What H-Mate needs to add

1. Settings for the HUB base URL, API key and webhook secret.
2. When a customer creates a ticket or replies: call the two endpoints above with H-Mate's own
   ticket and message ids. Retry on network errors or `5xx`; the ids make retries safe.
3. A webhook endpoint at the URL given to HUB that checks the signature, ignores repeated
   `X-Hub-Delivery` ids, adds staff replies to the ticket conversation and updates its status
   unless `ticket.updated_at` is older than the state it already has.
4. Optional: a periodic `GET /tickets/{ticket}` for open tickets as a fallback.

The HUB server must be reachable from customer sites over HTTPS for the API, and HUB must be able
to reach each customer's tunnel address for webhooks.
