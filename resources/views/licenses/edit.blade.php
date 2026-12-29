<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- The license form and the change-subscription form show their own errors. --}}
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('licenses.index') }}" class="hover:underline">Licenses</a> /
                <a href="{{ route('clients.show', [$license->client_id, 'tab' => 'licenses']) }}" class="hover:underline">{{ $license->client?->name }}</a> /
                <span aria-current="page">{{ $license->product?->name }}</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $license->product?->name }} for {{ $license->client?->name }}{{ $license->branch ? ' · ' . $license->branch->name : '' }}</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">Correct the license details here. To renew, change plan, suspend or end it, use Change subscription below: those changes are recorded with a reason.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            @include('licenses.partials.form', [
                'action' => route('licenses.update', $license),
                'cancel' => route('licenses.index'),
                'submit' => 'Save changes',
            ])
        </div>

        <x-form.errors subject="subscription change" :keys="['action', 'effective_date', 'reason', 'new_plan_id', 'new_price']" />
        @include('licenses.partials.lifecycle', ['license' => $license])

        <section class="max-w-[760px] rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-5 sm:py-[18px]" aria-labelledby="delete-license">
            <h2 id="delete-license" class="text-sm font-semibold">Delete license</h2>
            <p class="mt-0.5 text-[13px] text-gray-600">For a license added by mistake. To end one the client had, use Cancel or Terminate under Change subscription so the history stays.</p>
            <form method="POST" action="{{ route('licenses.destroy', $license) }}" class="mt-3" onsubmit="return confirm('Delete this license?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-danger btn-sm">Delete license</button>
            </form>
        </section>
    </div>
</x-app-layout>
