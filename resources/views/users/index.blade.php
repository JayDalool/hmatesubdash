<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            <section>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Access Control</p>
                        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Users</h1>
                        <p class="mt-1 text-sm text-slate-500 max-w-2xl">
                            Each user has a role. Individual permissions can be added or removed on top of the role.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('users.create') }}" class="btn-primary">
                            + Add User
                        </a>
                    </div>
                </div>
            </section>

            @if(session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                    {{ session('success') }}
                </div>
            @endif

            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Name</th>
                            <th class="px-4 py-3 font-semibold">Email</th>
                            <th class="px-4 py-3 font-semibold">Role</th>
                            <th class="px-4 py-3 font-semibold">Individual changes</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $user)
                            @php
                                $changes = count($user->granted_permissions ?? []) + count($user->revoked_permissions ?? []);
                            @endphp
                            <tr class="border-t border-slate-100">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ $user->name }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $user->email }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $user->isDisabled() ? 'bg-rose-100 text-rose-700' : 'bg-indigo-100 text-indigo-700' }}">
                                        {{ $user->roleLabel() }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $changes ? $changes . ' changed' : 'None' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('users.edit', $user) }}" class="btn-primary btn-sm">Edit</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>
    </div>
</x-app-layout>
