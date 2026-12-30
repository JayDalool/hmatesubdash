<?php

namespace App\Http\Controllers;

use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;

class SettingsController extends Controller
{
    public function edit()
    {
        return view('settings.edit', [
            'values' => [
                'currency' => Settings::currency(),
                'reminder_recipients' => implode(', ', Settings::reminderRecipients()),
                'reminder_days' => implode(', ', Settings::reminderDays()),
                'remind_customers' => Settings::remindCustomers(),
                'ticket_notify' => implode(', ', Settings::ticketNotify()),
                'backup_notify' => implode(', ', Settings::backupNotify()),
                'overdue_notify' => implode(', ', Settings::overdueNotify()),
            ],
        ]);
    }

    public function update(Request $request)
    {
        // A list (currency[]=x) is left as it is for the rules to refuse; it is no text to tidy.
        if (! is_array($request->input('currency'))) {
            $request->merge(['currency' => strtoupper(trim((string) $request->input('currency')))]);
        }

        $data = $request->validate([
            'currency' => 'required|string|size:3|alpha',
            'reminder_recipients' => 'nullable|string|max:1000',
            'reminder_days' => ['required', 'string', 'max:100', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'remind_customers' => 'nullable|boolean',
            'ticket_notify' => 'nullable|string|max:1000',
            'backup_notify' => 'nullable|string|max:1000',
            'overdue_notify' => 'nullable|string|max:1000',
        ], [
            'reminder_days.regex' => 'Enter whole numbers of days separated by commas, e.g. 30, 7.',
        ], [
            // "The new ticket addresses field …" rather than "The ticket notify field …".
            'reminder_recipients' => 'reminder addresses',
            'reminder_days' => 'reminder days',
            'remind_customers' => 'customer reminders',
            'ticket_notify' => 'new ticket addresses',
            'backup_notify' => 'backup list addresses',
            'overdue_notify' => 'overdue payment list addresses',
        ]);

        // Every address in a list must be valid, so a typo is not silently dropped.
        validator($data)->after(function (Validator $validator) use ($data) {
            foreach (['reminder_recipients', 'ticket_notify', 'backup_notify', 'overdue_notify'] as $field) {
                $entries = array_filter(array_map('trim', explode(',', (string) ($data[$field] ?? ''))));
                foreach ($entries as $entry) {
                    if (! filter_var($entry, FILTER_VALIDATE_EMAIL)) {
                        $validator->errors()->add($field, "\"{$entry}\" is not a valid email address.");
                    }
                }
            }
        })->validate();

        $new = [
            'currency' => $data['currency'],
            'reminders.recipients' => implode(', ', Settings::parseEmails($data['reminder_recipients'] ?? '')),
            'reminders.days' => collect(explode(',', $data['reminder_days']))->map(fn ($d) => (int) trim($d))->unique()->sortDesc()->implode(', '),
            'reminders.email_customers' => $request->boolean('remind_customers') ? '1' : '0',
            'tickets.notify' => implode(', ', Settings::parseEmails($data['ticket_notify'] ?? '')),
            'backups.notify' => implode(', ', Settings::parseEmails($data['backup_notify'] ?? '')),
            'payments.overdue_notify' => implode(', ', Settings::parseEmails($data['overdue_notify'] ?? '')),
        ];
        $old = collect(array_keys($new))->mapWithKeys(fn ($key) => [$key => Settings::get($key)])->all();

        Settings::put($new);

        $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
        if ($changed) {
            activity('settings')->causedBy($request->user())
                ->withProperties(['old' => array_intersect_key($old, array_flip($changed)), 'new' => array_intersect_key($new, array_flip($changed))])
                ->log('Settings changed');
        }

        return redirect()->route('settings.edit')->with('success', 'Settings saved.');
    }
}
