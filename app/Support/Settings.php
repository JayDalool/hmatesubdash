<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * Values staff can change on the Settings page. Each falls back to config (and so .env) until
 * it has been saved once. Loaded once per request (bound as a singleton).
 */
class Settings
{
    private ?array $values = null;

    public static function currency(): string
    {
        return strtoupper(self::get('currency') ?? config('commercial.default_currency'));
    }

    // Internal addresses that receive subscription reminders.
    public static function reminderRecipients(): array
    {
        return self::emails('reminders.recipients', config('reminders.recipients'));
    }

    public static function reminderDays(): array
    {
        $raw = self::get('reminders.days');

        return $raw === null ? config('reminders.days_before_end') : self::integers($raw);
    }

    // Whether reminders also go to the customer's own contacts. Off unless switched on.
    public static function remindCustomers(): bool
    {
        $raw = self::get('reminders.email_customers');

        return $raw === null ? (bool) config('reminders.email_customers') : $raw === '1';
    }

    public static function ticketNotify(): array
    {
        return self::emails('tickets.notify', config('tickets.notify'));
    }

    public static function backupNotify(): array
    {
        return self::emails('backups.notify', config('backups.notify'));
    }

    public static function overdueNotify(): array
    {
        return self::emails('payments.overdue_notify', config('commercial.overdue_notify'));
    }

    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        app(self::class)->values = null;
    }

    public static function get(string $key): ?string
    {
        $settings = app(self::class);
        $settings->values ??= Schema::hasTable('settings') ? Setting::pluck('value', 'key')->all() : [];

        return array_key_exists($key, $settings->values) ? (string) $settings->values[$key] : null;
    }

    // "a@x.com, b@y.com" or an array => valid unique addresses.
    public static function parseEmails(string|array|null $value): array
    {
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return collect($list)->map(fn ($e) => trim((string) $e))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()->values()->all();
    }

    private static function emails(string $key, string|array|null $default): array
    {
        $raw = self::get($key);

        return self::parseEmails($raw === null ? $default : $raw);
    }

    private static function integers(string $value): array
    {
        return collect(explode(',', $value))->map(fn ($d) => trim($d))->filter(fn ($d) => ctype_digit($d))
            ->map(fn ($d) => (int) $d)->unique()->sortDesc()->values()->all();
    }
}
