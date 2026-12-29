
<x-app-layout>
  <x-slot name="header">
    <div class="flex flex-wrap items-center justify-between gap-3 bg-gradient-to-r from-blue-500 via-purple-500 to-pink-500 px-6 py-4 rounded shadow text-white">
      <h2 class="text-xl font-semibold">{{ $branch->name }} — {{ $client->name }}</h2>
      @can('clients.edit')
        <a href="{{ route('branches.edit', [$client, $branch]) }}" class="btn-secondary">Edit branch</a>
      @endcan
    </div>
  </x-slot>

  {{-- The side panel stacks above the content on narrow screens instead of squeezing it. --}}
  <div class="flex flex-col md:flex-row bg-gradient-to-br from-blue-50 via-white to-blue-100 min-h-screen">
    <aside class="w-full md:w-56 bg-white shadow py-6 px-4 space-y-4">
      <h2 class="text-lg font-bold">Branch Panel</h2>
      <nav class="space-y-2">
        <a href="{{ route('clients.show', $client) }}" class="block text-gray-600 hover:text-blue-600 text-sm">Client Home</a>
        <a href="{{ route('branches.index', $client) }}" class="block text-gray-600 hover:text-blue-600 text-sm">All Branches</a>
      </nav>
    </aside>

    <div class="flex-1 min-w-0 bg-white rounded-lg shadow p-6 space-y-6">
      <x-flash />
      @php
        $tabs = ['info'=>'Info','contacts'=>'Contacts','payments'=>'Payments','subscription'=>'Subscription','subscription-history'=>'Sub History','db'=>'DB Info'];
        if (! auth()->user()->can('payments.view')) unset($tabs['payments']);
        if (! auth()->user()->can('credentials.edit')) unset($tabs['db']);
      @endphp
      <nav class="grid grid-cols-2 md:grid-cols-5 gap-2 bg-gray-100 p-2 rounded">
        @foreach($tabs as $key => $label)
          <button data-tab="{{ $key }}" class="tab-btn px-4 py-2 text-sm font-medium rounded hover:bg-blue-100">{{ $label }}</button>
        @endforeach
      </nav>

      <div class="space-y-6">
        {{-- Info Tab --}}
        <div id="info" class="tab-content hidden space-y-6 min-h-[300px]">
          <h4 class="text-xl font-semibold">📋 Branch Information Summary</h4>
          <x-branch-db-summary :entity="$branch" type="branch" />

          {{-- Subscription Overview --}}
          <div class="bg-white p-4 rounded shadow mt-6 text-sm text-gray-700">
            <h5 class="text-md font-semibold mb-2">💳 Subscription Overview</h5>
            <ul class="list-disc pl-5 space-y-1">
              @php $subscription = $branch->primarySubscription(); @endphp
              <li><strong>Plan:</strong> {{ $subscription?->plan?->name ?? 'N/A' }}</li>
              <li><strong>Price:</strong> {{ \App\Support\Money::price($subscription?->price) }}{{ $subscription?->term === 'annual' ? '/yr' : '/mo' }}</li>
              <li><strong>Discount:</strong> {{ $subscription?->discount_percent ?? 0 }}%</li>
              @can('payments.view')
              <li><strong>Amount Paid:</strong> {{ \App\Support\Money::paymentTotals($branch->payments) }}</li>
              @endcan
              <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Connection URL</label>
                  @if($branch->link)
                    <a href="{{ $branch->link }}" target="_blank" class="text-blue-600 underline">
                      {{ $branch->link }}
                    </a>
                  @else
                    <p class="text-gray-500 italic">No URL set</p>
                  @endif
                </div>



              <li><strong>Status:</strong>
                {{ \App\Models\ClientProductSubscription::statusLabel($branch->subscriptionStatus()) }}
              </li>
            </ul>
          </div>
        </div>

        {{-- Contacts Tab --}}
        <div id="contacts" class="tab-content hidden">
          @include('branches.partials.branch-contacts', ['branch' => $branch, 'client' => $client])
        </div>

        {{-- Payments Tab --}}
        @can('payments.view')
        <div id="payments" class="tab-content hidden">
          @include('branches.partials.branch-payments', ['branch' => $branch, 'client' => $client])
        </div>
        @endcan

        {{-- Subscription Tab --}}
        <div id="subscription" class="tab-content hidden">
          @can('subscriptions.edit')
          <x-subscription-form
              :entity="$branch"
              :plans="$plans"
              :action="route('branches.subscription.update', $branch)"
          />
          @else
          <p class="text-sm text-gray-500">Your role can view this subscription but not change it.</p>
          @endcan
        </div>

        {{-- Subscription History Tab --}}
        <div id="subscription-history" class="tab-content hidden min-h-[300px] space-y-6">
          <h4 class="text-xl font-semibold">📈 Subscription Price History</h4>
          @include('branches.subscription-history', ['branch' => $branch])
        </div>


        {{-- DB Credentials Tab (an edit form, so it needs credentials.edit) --}}
        @can('credentials.edit')
        @php
          // A tampered request can post a list (db_host[]=x); old() gives it back, which is no text to show.
          $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
        @endphp
        <div id="db" class="tab-content hidden space-y-6">
          <h2 class="text-xl font-semibold text-gray-700">Branch Database Credentials</h2>

          <form method="POST"
                action="{{ route('branches.db.update', ['client' => $client->id, 'branch' => $branch->id]) }}"
                class="space-y-6 bg-white p-8 rounded-lg shadow-lg max-w-xl mx-auto">
            @csrf
            @method('PUT')

            <div><label class="block text-sm font-medium text-gray-700">DB Host</label>
              <input type="text" name="db_host" value="{{ $oldStr('db_host', $branch->db_host) }}" class="input w-full" required>
            </div>
            <div><label class="block text-sm font-medium text-gray-700">DB Port</label>
              <input type="text" name="db_port" value="{{ $oldStr('db_port', $branch->db_port) }}" class="input w-full" required>
            </div>
            <div><label class="block text-sm font-medium text-gray-700">DB Name</label>
              <input type="text" name="db_name" value="{{ $oldStr('db_name', $branch->db_name) }}" class="input w-full" required>
            </div>
            <div><label class="block text-sm font-medium text-gray-700">DB Username</label>
              <input type="text" name="db_username" value="{{ $oldStr('db_username', $branch->db_username) }}" class="input w-full" required>
            </div>
            <div><label class="block text-sm font-medium text-gray-700">DB Password</label>
              <input type="password" name="db_password" class="input w-full" autocomplete="new-password">
              <p class="mt-1 text-xs text-gray-500">Leave blank to keep the current password.</p>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">Connection URL</label>
              <input name="link" type="url" value="{{ $oldStr('link', $branch->link) }}" class="input" placeholder="https://example.com">
            </div>


            <div class="flex justify-end">
              <button type="submit" class="btn-primary">💾 Save DB Info</button>
            </div>
          </form>
        </div>
        @endcan
      </div>
    </div>
  </div>

  <script>
    function toggle(id) {
      const el = document.getElementById(id);
      if (el) el.classList.toggle('hidden');
    }

    document.addEventListener('DOMContentLoaded', function () {
      const btns = document.querySelectorAll('.tab-btn');
      const panes = document.querySelectorAll('.tab-content');
      const activeTab = '{{ session('tab') }}';

      btns.forEach(b => {
        b.addEventListener('click', () => {
          const tab = b.dataset.tab;
          btns.forEach(x => x.classList.toggle('bg-blue-200', x === b));
          panes.forEach(p => p.classList.toggle('hidden', p.id !== tab));
        });

        if (b.dataset.tab === activeTab) {
          b.click(); // Trigger the right tab after redirect
        }
      });

      if (!activeTab) {
        btns[0]?.click();
      }
    });
  </script>

  @if(session('contact_saved'))
  <script>
    document.addEventListener('DOMContentLoaded', () => toggle('contact-form'));
  </script>
  @endif

  @if(session('payment_saved'))
  <script>
    document.addEventListener('DOMContentLoaded', () => toggle('payment-form'));
  </script>
  @endif

  <style>
    .tab-btn { transition: background .2s; }
    .input { @apply w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-blue-500; }
    .btn-primary { @apply bg-blue-600 text-white px-3 py-1.5 rounded hover:bg-blue-700; }
    .btn-secondary { @apply bg-gray-200 text-gray-700 px-2 py-1 rounded hover:bg-gray-300; }
    .btn-danger { @apply bg-red-500 text-white px-2 py-1 rounded hover:bg-red-600; }
  </style>
</x-app-layout>
