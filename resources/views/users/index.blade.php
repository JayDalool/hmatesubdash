{{-- Users. Rows from UserController::index; the page, adding and opening a user need users.manage. --}}
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $notes = [
            'name' => ['asc' => 'Sorted by name', 'desc' => 'Sorted by name, Z to A'],
            'email' => ['asc' => 'Sorted by email', 'desc' => 'Sorted by email, Z to A'],
        ];
        $total = $views['all'][1];
        $filters = $search !== '' || $role;
        $filtered = $filters || $view !== 'all';
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="Users" :count="$total . ' ' . Str::plural('user', $total) . ' · ' . $views['disabled'][1] . ' disabled'">
            <x-slot:actions>
                <a href="{{ route('users.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add user</a>
            </x-slot:actions>
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Users by status" />

            <x-list.filters :search="$search" placeholder="Name or email…" label="Search users"
                            :clear="$filters ? ListPage::url(['q' => null, 'role' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="role" label="Role" any="Any role" :options="$roles" :value="$role" />
            </x-list.filters>

            <x-list.table :rows="$users" caption="Users">
                <x-slot:head>
                    <x-list.sort column="name" label="Name" :sorting="$sorting" />
                    <x-list.sort column="email" label="Email" :sorting="$sorting" />
                    <th scope="col">Role</th>
                    <th scope="col">Individual changes</th>
                    <th scope="col">Status</th>
                </x-slot:head>

                @forelse($users as $user)
                    @php
                        $granted = count($user->granted_permissions ?? []);
                        $revoked = count($user->revoked_permissions ?? []);
                        $changes = collect([$granted ? $granted . ' added' : null, $revoked ? $revoked . ' removed' : null])->filter()->implode(' · ');
                    @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('users.edit', $user) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $user->name }}</a>
                        </td>
                        <td class="max-sm:basis-full max-sm:break-all">{{ $user->email }}</td>
                        <td>{{ $user->roleLabel() }}</td>
                        <td @class(['max-sm:!hidden' => $changes === ''])>
                            @if($changes !== '')
                                <span class="text-gray-400 sm:hidden">Permissions</span>
                                {{ $changes }}
                            @else
                                <span class="text-gray-400">None</span>
                            @endif
                        </td>
                        <td data-cell="status"><x-list.badge :tone="$user->isDisabled() ? 'critical' : 'good'" :text="$user->isDisabled() ? 'Disabled' : 'Active'" /></td>
                    </tr>
                @empty
                    <x-list.empty colspan="5" :clear="$filtered ? ListPage::url(['q' => null, 'role' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No users yet.
                        @elseif($search !== '')
                            No users match “{{ $search }}”{{ $view !== 'all' || $role ? ' with these filters' : '' }}.
                        @else
                            No users match these filters.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>

            <p class="text-xs text-gray-600">Each user has a role. Individual permissions can be added or removed on top of the role.</p>
        </div>
    </div>
</x-app-layout>
