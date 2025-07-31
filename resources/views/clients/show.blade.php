<x-app-layout>


  <!-- Sidebar + Main Content Container -->
<div class="flex bg-gray-50 min-h-screen">
  <!-- Sidebar -->
  <aside class="w-56 bg-white shadow py-6 px-4 space-y-4">
    <h2 class="text-lg font-bold">Admin Panel</h2>
    <nav class="space-y-2">
      <a href="{{ route('dashboard') }}" class="block text-gray-600 hover:text-indigo-600 text-sm">Dashboard</a>
      <a href="{{ route('clients.index') }}" class="block text-gray-600 hover:text-indigo-600 text-sm">Clients</a>
      <a href="#" class="block text-gray-600 hover:text-indigo-600 text-sm">Settings</a>
    </nav>
  </aside>

  <!-- Main Content -->
  <main class="flex-1 bg-gray-50 min-h-screen p-6">
    <!-- Embedded Header (was in x-slot) -->
    <div class="bg-gradient-to-r from-[#4F46E5] via-[#6366F1] to-[#818CF8] py-4 px-6 rounded-lg shadow-md text-white mb-6">
      <h2 class="text-2xl font-bold">{{ $client->name }} Dashboard</h2>
      <p class="mt-1 text-indigo-200 text-sm">{{ $client->location ?? 'No location set' }}</p>
    </div>

      <!-- Subscription Status -->
        @php
            function getStatusAndBadge($entity) {
                $now = now();
                $end = $entity->subscription_end_date ? \Carbon\Carbon::parse($entity->subscription_end_date) : null;

                if (!empty($entity->is_suspended)) {
                return ['Suspended', 'bg-blue-100 text-blue-700'];
                } elseif (!$end || $now->gt($end)) {
                return ['Expired', 'bg-red-100 text-red-700'];
                } elseif ($now->diffInMonths($end) <= 3) {
                return ['Expiring Soon', 'bg-yellow-100 text-yellow-700'];
                } else {
                return ['Active', 'bg-green-100 text-green-700'];
                }
            }
        @endphp
        @php [$status, $badge] = getStatusAndBadge($client); @endphp

      <div class="bg-white rounded-lg shadow p-6 flex items-center justify-between">
        <h3 class="text-lg font-semibold">Subscription:</h3>
        <span class="px-3 py-1 rounded-full text-sm font-medium {{ $badge }}">{{ $status }}</span>
      </div>

      <!-- Tabs + Content -->
      <div class="bg-white rounded-lg shadow overflow-hidden md:flex">
        <!-- Sidebar -->
        <nav class="w-full md:w-52 bg-gray-100 p-4 space-y-2">
         @php $tabs = ['info' => 'Overview','branches' => 'Branches', 'contacts' => 'Contacts', 'payments' => 'Payments', 'comments' => 'Comments','subscription' => 'Subscription','subscription-history'=>'Sub History','db' => 'DB Info']; @endphp
          @foreach($tabs as $key => $label)
            <button data-tab="{{ $key }}"
              class="tab-btn w-full text-left px-4 py-2 rounded-md hover:bg-[#E0E7FF] focus:bg-[#C7D2FE] transition">
              {{ $label }}
            </button>
          @endforeach
        </nav>

        <!-- Content Area -->
        <div class="flex-1 p-6 space-y-8 min-h-[500px]">
    <div class="relative h-[500px] overflow-y-auto">
        <div class="absolute inset-0 overflow-y-auto px-1">

                    {{-- Info Tab --}}
                    <div id="info" class="tab-content hidden space-y-6 min-h-[300px]">
                    <h4 class="text-xl font-semibold">📋 Client Information Summary</h4>

                    {{-- DB Info Summary + Edit --}}
                    <x-db-summary :entity="$client" type="client" />

                    {{-- Optional: Additional read-only details --}}
                    <div class="bg-white p-4 rounded shadow mt-6 text-sm text-gray-700">
                        <h5 class="text-md font-semibold mb-2">💳 Subscription Overview</h5>
                        <ul class="list-disc pl-5 space-y-1">
                        <li><strong>Plan:</strong> {{ $plans->find($client->subscription_plan_id)?->name ?? 'N/A' }}</li>
                        <li><strong>Monthly Price:</strong> ${{ $client->price_per_month }}</li>
                        <li><strong>Discount:</strong> {{ $client->discount_percent }}%</li>
                        <li><strong>Amount Paid:</strong> ${{ number_format($client->payments->sum('amount'), 2) }}</li>
                        <li><strong>Status:</strong>
                            @php
                            $end = $client->subscription_end_date ? \Carbon\Carbon::parse($client->subscription_end_date) : null;
                            $now = now();
                            if ($client->is_suspended) $s = 'Suspended';
                            elseif (!$end || $now->gt($end)) $s = 'Expired';
                            elseif ($now->diffInMonths($end) <= 3) $s = 'Expiring Soon';
                            else $s = 'Active';
                            @endphp
                            {{ $s }}
                        </li>
                        </ul>
                    </div>
                    </div>

                     {{-- Branches Tab --}}
                    <!-- Branches Tab -->
                    <div id="branches" class="tab-content hidden space-y-6 min-h-[300px]">
                      <div class="flex justify-between items-center">
                        <h4 class="text-xl font-semibold">Branches</h4>
                        <button onclick="toggle('branch-form')" class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 transition">
                          + Add Branch
                        </button>
                      </div>

                      <!-- Add Branch Form -->
                      <form id="branch-form" method="POST" action="{{ route('branches.store', $client) }}" class="hidden bg-gray-100 rounded p-4 grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
                        @csrf
                        <input name="name" type="text" placeholder="Branch Name" class="input" required>
                        <input name="location" type="text" placeholder="Location" class="input" required>
                        <div class="md:col-span-2 flex justify-end gap-4 mt-2">
                          <button type="submit" class="btn-primary">💾 Save Branch</button>
                        </div>
                      </form>

                      <!-- Branch Cards -->
                      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @forelse($client->branches as $branch)
                          <div class="bg-white rounded-lg shadow hover:shadow-lg transform hover:scale-[1.02] transition">
                            <a href="{{ route('branches.show', [$client, $branch]) }}" class="block p-4 space-y-2">
                              <div class="flex items-center space-x-3">
                                <div class="h-10 w-10 rounded-full bg-indigo-100 flex items-center justify-center text-sm font-bold text-indigo-700">
                                  {{ strtoupper(substr($branch->name, 0, 1)) }}
                                </div>
                                <div>
                                  <h3 class="text-md font-semibold text-gray-900">{{ $branch->name }}</h3>
                                  <p class="text-xs text-gray-500">{{ $branch->location ?? 'No location' }}</p>
                                </div>
                              </div>

                              <div class="text-xs text-gray-600 space-y-[2px]">
                                <p><strong>Start:</strong> {{ $branch->subscription_start_date }}</p>
                                <p><strong>End:</strong> {{ $branch->subscription_end_date ?? 'N/A' }}</p>
                                <p><strong>Price/mo:</strong> ${{ $branch->price_per_month }}</p>
                              </div>

                              @php
                                $now = now();
                                $end = $branch->subscription_end_date ? \Carbon\Carbon::parse($branch->subscription_end_date) : null;
                                $status = !$end || $now->gt($end)
                                  ? ['Expired','bg-red-100 text-red-700']
                                  : ($now->diffInMonths($end) <= 3
                                      ? ['Expiring','bg-yellow-100 text-yellow-700']
                                      : ['Active','bg-green-100 text-green-700']);
                              @endphp
                              <span class="inline-block px-2 py-0.5 text-[10px] font-semibold rounded {{ $status[1] }}">
                                {{ $status[0] }}
                              </span>
                            </a>

                            <div class="flex justify-end gap-2 p-2 bg-gray-50">
                              <a href="{{ route('branches.edit', [$client, $branch]) }}"
                                 class="inline-flex items-center px-3 py-1.5 bg-indigo-500 text-white text-xs font-medium rounded hover:bg-indigo-600 transition">
                                ✏️ Edit
                              </a>
                              <form action="{{ route('branches.destroy', [$client, $branch]) }}" method="POST" onsubmit="return confirm('Are you sure?')">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        class="inline-flex items-center px-3 py-1.5 bg-red-500 text-white text-xs font-medium rounded hover:bg-red-600 transition">
                                  🗑️ Delete
                                </button>
                              </form>
                            </div>
                          </div>
                        @empty
                          <p class="text-gray-500 italic">No branches found.</p>
                        @endforelse
                      </div>
                    </div>


          {{-- Payments Tab --}}
          <div id="payments" class="tab-content hidden space-y-6 min-h-[300px]">
            <div class="flex justify-between items-center">
              <h4 class="text-xl font-semibold">Client Payments</h4>
              <a href="#" onclick="toggle('payment-form')" class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 transition">+ Add Payment</a>
            </div>
            <form id="payment-form" method="POST" action="{{ route('clients.payments.store', $client) }}" class="hidden bg-gray-100 rounded p-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
              @csrf
              <input name="amount" type="number" step="0.01" placeholder="Amount" class="input" required>
              <input name="paid_at" type="date" value="{{ now()->toDateString() }}" class="input" required>
              <select name="method" class="input">
                <option value="cash">Cash</option>
                <option value="bank">Bank</option>
                <option value="online">Online</option>
              </select>

              <button type="submit" class="btn-primary">Save Payment</button>
            </form>
            <div class="bg-white rounded-lg shadow p-4">
              @forelse($client->payments as $payment)
                <div class="text-sm text-gray-600 border-b py-2 flex justify-between">
                  <span>
                    {{ $payment->paid_at }} — <strong>${{ number_format($payment->amount, 2) }}</strong> ({{ ucfirst($payment->method) }})
                    @if($payment->branch)
                      <span class="text-xs italic text-indigo-600 ml-2">→ {{ $payment->branch->name }}</span>
                    @endif
                  </span>
                  <span class="text-xs text-gray-500 italic">{{ ucfirst($payment->frequency) }}</span>
                </div>
              @empty
                <p class="text-sm text-gray-400">No payments found for this client.</p>
              @endforelse
            </div>
          </div>
          {{-- Contacts --}}
          <div id="contacts" class="tab-content space-y-6 min-h-[300px]">
            <div class="flex justify-between items-center">
              <h4 class="text-xl font-semibold">Contacts Directory</h4>
              <button onclick="toggle('contact-form')" class="add-btn bg-[#4F46E5] text-white px-4 py-2 rounded hover:bg-[#4338CA]">+ Add Contact</button>
            </div>

            <form id="contact-form" class="hidden bg-gray-100 rounded p-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end"
              method="POST" action="{{ route('clients.contacts.store', $client) }}">
              @csrf
              <input name="name" type="text" placeholder="Name" class="input" required />
              <input name="email" type="email" placeholder="Email" class="input" />
              <input name="phone" type="tel" placeholder="Phone" class="input" />
              <input name="location" type="text" placeholder="Location" class="input" />
              <div>
                <button type="submit" class="add-btn w-full bg-[#4F46E5] text-white px-4 py-2 rounded hover:bg-[#4338CA]">Save</button>
              </div>
            </form>

            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
              @foreach($client->contacts as $c)
              <div class="bg-white rounded shadow p-4 space-y-2">
                <h4 class="font-semibold">{{ $c->name }}</h4>
                <p class="text-sm text-gray-600">{{ $c->email }}</p>
                <p class="text-sm text-gray-600">{{ $c->phone }}</p>
                <p class="text-xs text-gray-500 italic">{{ $c->location }}</p>

                <div class="flex flex-wrap gap-2 text-xs">
                  <a href="tel:{{ $c->phone }}" class="btn-secondary">📞 Call</a>
                  <a href="mailto:{{ $c->email }}" class="btn-secondary">✉️ Email</a>
                  <button onclick="navigator.share && navigator.share({ title: '{{ $c->name }}', text: 'Contact info:', url: window.location.href })" class="btn-secondary">🔗 Share</button>
                  <button onclick="toggle('contact-{{ $c->id }}')" class="btn-secondary">✏️ Edit</button>
                  <form method="POST" action="{{ route('contacts.destroy', $c) }}" class="inline">
                    @csrf @method('DELETE')
                    <button onclick="return confirm('Delete this contact?')" class="btn-danger">🗑️ Delete</button>
                  </form>
                </div>

                <form id="contact-{{ $c->id }}" class="hidden mt-4 bg-gray-50 p-3 rounded border" method="POST" action="{{ route('contacts.update', $c) }}">
                  @csrf @method('PUT')
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input name="name" value="{{ $c->name }}" class="input" required />
                    <input name="email" value="{{ $c->email }}" class="input" />
                    <input name="phone" value="{{ $c->phone }}" class="input" />
                    <input name="location" value="{{ $c->location }}" class="input" />
                  </div>
                  <div class="flex justify-end mt-2 gap-2">
                    <button type="submit" class="btn-primary text-sm">Save</button>
                    <button type="button" onclick="toggle('contact-{{ $c->id }}')" class="btn-secondary text-sm">Cancel</button>
                  </div>
                </form>
              </div>
              @endforeach
            </div>
          </div>

          {{-- Notes --}}
          {{-- Comments Tab --}}
            <div id="comments" class="tab-content hidden space-y-6 min-h-[300px]">
            <h4 class="text-xl font-semibold">💬 Comments</h4>

            {{-- New Comment Form --}}
            <form method="POST" action="{{ route('clients.notes.store', $client) }}?tab=comments" class="space-y-3">
                @csrf
                <textarea name="note" rows="2" placeholder="Write a comment..." class="input w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500"></textarea>
                <div class="flex justify-end">
                <button type="submit" class="btn-primary">➕ Add Comment</button>
                </div>
            </form>

            {{-- Comment List --}}
            <div class="space-y-4">
                @foreach($client->notes()->latest()->with('user')->get() as $n)
                <div class="bg-white border rounded-md shadow-sm p-4 space-y-2">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                    <img src="{{ $n->user?->avatar_url ?? 'https://ui-avatars.com/api/?name=' . urlencode($n->user?->name ?? 'Guest') }}"
                        class="h-8 w-8 rounded-full" alt="User avatar">
                    <div>
                        <p class="font-semibold text-sm">{{ $n->user?->name ?? 'Guest' }}</p>
                        <p class="text-xs text-gray-400">{{ $n->created_at->diffForHumans() }}</p>
                    </div>
                    </div>
                    <button onclick="toggle('edit-note-{{ $n->id }}')" class="btn-secondary text-xs">Edit</button>
                </div>
                <p class="text-sm text-gray-700">{{ $n->note }}</p>

                {{-- Edit Form --}}
                <form id="edit-note-{{ $n->id }}" class="hidden mt-2 space-y-2" method="POST" action="{{ route('notes.update', $n) }}?tab=comments">
                    @csrf @method('PUT')
                    <textarea name="note" rows="2" class="input w-full">{{ $n->note }}</textarea>
                    <div class="flex justify-end gap-2">
                    <button type="submit" class="btn-primary text-sm">Save</button>
                    <button type="button" onclick="toggle('edit-note-{{ $n->id }}')" class="btn-secondary text-sm">Cancel</button>
                    </div>
                </form>
                </div>
                @endforeach
            </div>
            </div>

            {{-- Subscription Tab --}}
            <div id="subscription" class="tab-content space-y-6 min-h-[300px]">
                <h4 class="text-xl font-semibold">Client Subscription</h4>

                <x-subscription-form
                    :entity="$client"
                    :plans="$plans"
                    :action="route('subscriptions.update', ['type' => 'client', 'id' => $client->id])"
                />


                @php
                  $now = now();
                  $end = $client->subscription_end_date ? \Carbon\Carbon::parse($client->subscription_end_date) : null;

                  if ($client->is_suspended) {
                      $status = 'Suspended';
                      $badge = 'bg-blue-100 text-blue-700';
                  } elseif (!$end || $now->gt($end)) {
                      $status = 'Expired';
                      $badge = 'bg-red-100 text-red-700';
                  } elseif ($now->diffInMonths($end) <= 3) {
                      $status = 'Expiring Soon';
                      $badge = 'bg-yellow-100 text-yellow-700';
                  } else {
                      $status = 'Active';
                      $badge = 'bg-green-100 text-green-700';
                  }
                @endphp



            </div>

            {{-- DB Info Tab --}}
            <div id="db" class="tab-content hidden space-y-6 min-h-[300px]">
              <h4 class="text-xl font-semibold">Database Credentials</h4>

              @include('components.db-credentials-form', ['entity' => $client])


            </div>
                {{-- Subscription History Tab --}}
            <div id="subscription-history" class="tab-content hidden min-h-[300px] space-y-6">
              <h4 class="text-xl font-semibold">📈 Subscription Price History</h4>
              @include('clients.subscription-history', ['client' => $client])
            </div>


            </div>
          </div>
      </div> <!-- end .absolute inset-0 -->
    </div> <!-- end .relative -->
  </main>
</div> <!-- end .flex bg-gray-50 min-h-screen -->

  <!-- Tailwind Styles -->
  <style>
    .tab-btn.active { @apply bg-[#4F46E5] text-white; }
    .tab-btn:hover:not(.active) { @apply bg-[#E0E7FF]; }
    .add-btn { @apply font-semibold transition transform hover:scale-105; }
    .btn-primary { @apply bg-[#4F46E5] text-white px-3 py-1.5 rounded hover:bg-[#4338CA]; }
    .btn-secondary { @apply bg-gray-200 text-gray-700 px-2 py-1.5 rounded hover:bg-gray-300; }
    .btn-danger { @apply bg-red-500 text-white px-2 py-1.5 rounded hover:bg-red-600; }
    .input { @apply w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-indigo-500; }
  </style>

    <!-- Scripts -->
    <script>
        function getQueryParam(key) {
            return new URLSearchParams(window.location.search).get(key);
        }

        const buttons = document.querySelectorAll('.tab-btn');
        const contents = document.querySelectorAll('.tab-content');

        function activateTab(tabKey) {
            buttons.forEach(b => {
            const isActive = b.dataset.tab === tabKey;
            b.classList.toggle('active', isActive);
            });

            contents.forEach(c => {
            c.classList.toggle('hidden', c.id !== tabKey);
            });
        }

        // Initial activation based on query param or default
        const defaultTab = getQueryParam('tab') || buttons[0]?.dataset.tab;
        if (defaultTab) activateTab(defaultTab);

        // On tab click
        buttons.forEach(btn => {
            btn.addEventListener('click', () => {
            const tab = btn.dataset.tab;
            activateTab(tab);
            const url = new URL(window.location);
            url.searchParams.set('tab', tab);
            history.replaceState(null, '', url);
            });
        });

        // For toggling contact/payment/note edit forms
        function toggle(id) {
            const el = document.getElementById(id);
            if (el) el.classList.toggle('hidden');
        }

        window.toggle = toggle; // make toggle globally available

        // function subscriptionForm() {
        //   return {
        //     plans: @json($plans->map(fn($p) => ['id' => $p->id, 'label' => $p->name . " - \$$p->price/mo"])),
        //     features: [],
        //     selectedPlanId: null,
        //     selectedSuspended: [],
        //     suspended: {{ $client->is_suspended ? 'true' : 'false' }},

        //     init(planId, suspendedFeatures) {
        //       this.selectedPlanId = planId;
        //       this.selectedSuspended = suspendedFeatures;
        //       this.loadFeatures(planId);
        //     },

        //     async loadFeatures(planId) {
        //       this.selectedPlanId = parseInt(planId);
        //       const res = await fetch(`/api/plan-features/${planId}`);
        //       const data = await res.json();
        //       this.features = data.features;
        //     }
        //   }
        // }
    </script>

</x-app-layout>
