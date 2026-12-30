{{-- HUB settings (settings.manage). Values from SettingsController::edit. --}}
<x-app-layout>
    @php
        $fields = [
            'reminder_recipients' => 'Send reminders to', 'reminder_days' => 'Days before the end date', 'remind_customers' => "Also email the customer's contacts",
            'ticket_notify' => 'New support tickets', 'backup_notify' => 'Daily list of backups needing attention',
            'overdue_notify' => 'Daily list of overdue payments', 'currency' => 'Currency',
        ];
        $remindInvalid = $errors->has('remind_customers');
    @endphp
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <h1 class="text-[22px] font-semibold tracking-tight">Settings</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">Who gets HUB's emails, when reminders go out, and the currency for new quotations and contracts.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="settings change" :fields="$fields" />

            <form method="POST" action="{{ route('settings.update') }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf
                @method('PUT')

                <x-form.section title="Subscription reminders" description="Emails before a subscription's end date.">
                    <x-form.field name="reminder_recipients" label="Send reminders to" optional full help="Separate several addresses with commas. Empty: no internal reminder is sent.">
                        <x-form.input type="text" :value="old('reminder_recipients', $values['reminder_recipients'])" placeholder="name@example.com, other@example.com" />
                    </x-form.field>

                    <x-form.field name="reminder_days" label="Days before the end date" help="One email per subscription for each day listed.">
                        <x-form.input type="text" :value="old('reminder_days', $values['reminder_days'])" placeholder="30, 7" required />
                    </x-form.field>

                    <div class="min-w-0 sm:col-span-2">
                        <input type="hidden" name="remind_customers" value="0">
                        <label for="remind_customers" class="inline-flex items-start gap-2 text-[13px] text-gray-900">
                            <input type="checkbox" id="remind_customers" name="remind_customers" value="1"
                                   @if($remindInvalid) aria-invalid="true" aria-describedby="remind_customers-error" @endif
                                   class="mt-0.5 h-4 w-4 shrink-0 rounded border-black/[.24] text-blue-600 focus:ring-blue-600"
                                   @checked(old('remind_customers', $values['remind_customers']))>
                            <span>Also email the customer's contacts. The addresses above then get a copy.</span>
                        </label>
                        @if($remindInvalid)
                            <p id="remind_customers-error" class="mt-1 flex items-start gap-1 text-xs font-medium text-[#a32222]">
                                <x-heroicon-m-exclamation-circle class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $errors->first('remind_customers') }}
                            </p>
                        @endif
                    </div>
                </x-form.section>

                <x-form.section title="Other notifications" description="Separate several addresses with commas. Empty: no email is sent.">
                    <x-form.field name="ticket_notify" label="New support tickets" optional help="When a ticket arrives from H-Mate.">
                        <x-form.input type="text" :value="old('ticket_notify', $values['ticket_notify'])" />
                    </x-form.field>

                    <x-form.field name="backup_notify" label="Daily list of backups needing attention" optional>
                        <x-form.input type="text" :value="old('backup_notify', $values['backup_notify'])" />
                    </x-form.field>

                    <x-form.field name="overdue_notify" label="Daily list of overdue payments" optional help="Contract instalments past their due date.">
                        <x-form.input type="text" :value="old('overdue_notify', $values['overdue_notify'])" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Money">
                    <x-form.field name="currency" label="Currency" help="Used for new quotations, contracts, leads and payments; existing ones keep theirs. Subscription and plan prices are shown in this currency.">
                        <x-form.input type="text" :value="old('currency', $values['currency'])" maxlength="3" class="uppercase" required />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="route('dashboard')" submit="Save settings" note="Changes are logged with your name." />
            </form>
        </div>
    </div>
</x-app-layout>
