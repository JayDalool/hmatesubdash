<div class="bg-white p-4 rounded shadow text-sm text-gray-700">
  @if($branch->subscriptionHistories->count())
    <table class="min-w-full table-auto">
      <thead>
        <tr class="text-left bg-gray-100">
            <th class="p-2">Date</th>
            <th class="p-2">Old Price</th>
            <th class="p-2">New Price</th>
            <th class="p-2">Plan</th>
            <th class="p-2">Discount</th>

        </tr>

      </thead>
      <tbody>
        @foreach($branch->subscriptionHistories->sortByDesc('changed_at') as $history)
          <tr class="border-b">
            <td class="p-2">{{ $history->changed_at }}</td>
            <td class="p-2">${{ number_format($history->old_price, 2) }}</td>
            <td class="p-2">${{ number_format($history->new_price, 2) }}</td>
            <td class="p-2">{{ $history->plan_name }}</td>
            <td class="p-2">{{ $history->discount_percent ?? 0 }}%</td>

          </tr>
        @endforeach
      </tbody>
    </table>
  @else
    <p class="text-gray-500 italic">No subscription history available.</p>
  @endif
</div>
