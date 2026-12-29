{{-- Add user. Individual permissions are set on the user's edit page after saving. --}}
<x-app-layout>
    @php
        $fields = ['name' => 'Name', 'email' => 'Email', 'password' => 'Password', 'role' => 'Role'];
    @endphp
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('users.index') }}" class="hover:underline">Users</a> / <span aria-current="page">Add user</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Add user</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">An account that signs in with this email and password.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="user" :fields="$fields" />

            <form method="POST" action="{{ route('users.store') }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf

                <x-form.section title="Account">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name')" required />
                    </x-form.field>

                    <x-form.field name="email" label="Email">
                        <x-form.input type="email" :value="old('email')" required />
                    </x-form.field>

                    {{-- Never filled in: a password is not sent back to the page. --}}
                    <x-form.field name="password" label="Password" help="At least 8 characters.">
                        <x-form.input type="password" required autocomplete="new-password" />
                    </x-form.field>

                    <x-form.field name="password_confirmation" label="Confirm password">
                        <x-form.input type="password" required autocomplete="new-password" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Role" description="What the user can do. Individual permissions can be changed on the user's page after saving.">
                    <x-form.field name="role" label="Role">
                        <x-form.select>
                            @foreach($roles as $key => $role)
                                <option value="{{ $key }}" @selected(old('role', config('permissions.default_role')) === $key)>{{ $role['label'] }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="route('users.index')" submit="Create user" note="The new account is logged with your name." />
            </form>
        </div>
    </div>
</x-app-layout>
