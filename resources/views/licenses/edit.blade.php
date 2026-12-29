<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">

        <div class="flex-1 min-w-0 p-6 lg:p-8">
            <div class="w-full space-y-6">
                @if(session('success'))
                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
                @endif
                @if($errors->any())
                    <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <section>
                    <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">License Management</p>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Edit License</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Update a client product subscription safely.
                    </p>
                </section>

                <section class="form-card w-full">
                    <form method="POST" action="{{ route('licenses.update', $license) }}" class="space-y-8">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                            <div class="xl:col-span-4">
                                <label class="form-label">Client</label>
                                <select name="client_id" class="input" required>
                                    @foreach($clients as $client)
                                        <option value="{{ $client->id }}" {{ old('client_id', $license->client_id) == $client->id ? 'selected' : '' }}>
                                            {{ $client->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="xl:col-span-4">
                                <label class="form-label">Product</label>
                                <select name="product_id" class="input" required>
                                    @foreach($products as $product)
                                        <option value="{{ $product->id }}" {{ old('product_id', $license->product_id) == $product->id ? 'selected' : '' }}>
                                            {{ $product->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            @include('licenses.partials.branch-and-plan', ['selectedBranch' => $license->branch_id, 'selectedPlan' => $license->subscription_plan_id])

                            <div class="xl:col-span-4">
                                <label class="form-label">License Key</label>
                                <input type="text" name="license_key" value="{{ old('license_key', $license->license_key) }}" class="input">
                            </div>

                            {{-- Corrected here like the price and dates (nothing else changes a term). A license
                                 added before the term was asked for may still have none. --}}
                            @include('licenses.partials.term', ['selected' => $license->term, 'required' => $license->term !== null, 'hint' => 'Changing the term does not convert the price: update it too.'])

                            <div class="xl:col-span-3">
                                <label class="form-label">Start Date</label>
                                <input type="date" name="start_date" value="{{ old('start_date', optional($license->start_date)->format('Y-m-d')) }}" class="input">
                            </div>

                            <div class="xl:col-span-3">
                                <label class="form-label">End Date</label>
                                <input type="date" name="end_date" value="{{ old('end_date', optional($license->end_date)->format('Y-m-d')) }}" class="input">
                            </div>

                            <div class="xl:col-span-3">
                                <label class="form-label">Price per term</label>
                                <input type="number" step="0.01" name="price" value="{{ old('price', $license->price) }}" class="input">
                            </div>

                            <div class="xl:col-span-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="input">
                                    <option value="active" {{ old('status', $license->status) === 'active' ? 'selected' : '' }}>Active</option>
                                    <option value="expiring" {{ old('status', $license->status) === 'expiring' ? 'selected' : '' }}>Expiring</option>
                                    <option value="expired" {{ old('status', $license->status) === 'expired' ? 'selected' : '' }}>Expired</option>
                                    <option value="suspended" {{ old('status', $license->status) === 'suspended' ? 'selected' : '' }}>Suspended</option>
                                    <option value="cancelled" {{ old('status', $license->status) === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                                    <option value="terminated" {{ old('status', $license->status) === 'terminated' ? 'selected' : '' }}>Terminated</option>
                                </select>
                            </div>

                            <div class="xl:col-span-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" rows="6" class="textarea-modern">{{ old('notes', $license->notes) }}</textarea>
                            </div>
                        </div>

                        <div class="flex flex-wrap justify-end gap-3 pt-2">
                            <a href="{{ route('licenses.index') }}" class="btn-secondary">Cancel</a>
                            <button type="submit" class="btn-primary">Update License</button>
                        </div>
                    </form>
                </section>

                @include('licenses.partials.lifecycle', ['license' => $license])
            </div>
        </div>
    </div>
</x-app-layout>
