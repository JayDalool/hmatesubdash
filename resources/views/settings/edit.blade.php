<x-page eyebrow="Administration" title="Settings" subtitle="Who gets HUB's emails, when reminders go out, and the currency for new quotations and contracts.">
    <form method="POST" action="{{ route('settings.update') }}" class="form-card space-y-6">
        @csrf
        @method('PUT')

        <section class="grid grid-cols-1 md:grid-cols-12 gap-4">
            <h2 class="md:col-span-12 text-lg font-semibold text-slate-900">Subscription reminders</h2>
            <div class="md:col-span-8">
                <label class="form-label" for="reminder_recipients">Send reminders to</label>
                <input id="reminder_recipients" type="text" name="reminder_recipients" value="{{ old('reminder_recipients', $values['reminder_recipients']) }}" class="input" placeholder="name@company.com, other@company.com">
                <p class="mt-1 text-xs text-slate-500">Separate several addresses with commas. Empty: no internal reminder is sent.</p>
            </div>
            <div class="md:col-span-4">
                <label class="form-label" for="reminder_days">Days before the end date</label>
                <input id="reminder_days" type="text" name="reminder_days" value="{{ old('reminder_days', $values['reminder_days']) }}" class="input" placeholder="30, 7" required>
                <p class="mt-1 text-xs text-slate-500">One email per subscription for each day listed.</p>
            </div>
            <label class="md:col-span-12 inline-flex items-start gap-2 text-sm text-slate-700">
                <input type="hidden" name="remind_customers" value="0">
                <input type="checkbox" name="remind_customers" value="1" class="mt-0.5 rounded border-slate-300" @checked(old('remind_customers', $values['remind_customers']))>
                <span>Also email the customer's contacts. The addresses above then get a copy.</span>
            </label>
        </section>

        <section class="grid grid-cols-1 md:grid-cols-12 gap-4 pt-4 border-t border-slate-200">
            <h2 class="md:col-span-12 text-lg font-semibold text-slate-900">Other notifications</h2>
            <div class="md:col-span-6">
                <label class="form-label" for="ticket_notify">New support tickets</label>
                <input id="ticket_notify" type="text" name="ticket_notify" value="{{ old('ticket_notify', $values['ticket_notify']) }}" class="input">
            </div>
            <div class="md:col-span-6">
                <label class="form-label" for="backup_notify">Daily list of backups needing attention</label>
                <input id="backup_notify" type="text" name="backup_notify" value="{{ old('backup_notify', $values['backup_notify']) }}" class="input">
            </div>
        </section>

        <section class="grid grid-cols-1 md:grid-cols-12 gap-4 pt-4 border-t border-slate-200">
            <h2 class="md:col-span-12 text-lg font-semibold text-slate-900">Money</h2>
            <div class="md:col-span-3">
                <label class="form-label" for="currency">Currency</label>
                <input id="currency" type="text" name="currency" maxlength="3" value="{{ old('currency', $values['currency']) }}" class="input uppercase" required>
                <p class="mt-1 text-xs text-slate-500">Used for new quotations, contracts, leads and payments; existing ones keep theirs. Subscription and plan prices are shown in this currency.</p>
            </div>
        </section>

        <div class="flex justify-end"><button class="btn-primary">Save settings</button></div>
    </form>
</x-page>
