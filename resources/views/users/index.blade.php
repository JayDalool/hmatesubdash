<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        <p class="text-sm text-blue-100 mb-2">Access Control</p>
                        <h1 class="text-3xl font-bold tracking-tight">Users</h1>
                        <p class="mt-2 text-sm text-blue-100 max-w-2xl">
                            Each user has a role. Individual permissions can be added or removed on top of the role.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('users.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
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
