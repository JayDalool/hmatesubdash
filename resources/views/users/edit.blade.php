{{-- Edit user: account, password, role and individual permissions. UserController::update ignores the
     role and permissions on your own account, so they are read-only there. --}}
<x-app-layout>
    @php
        $isSelf = $user->is(auth()->user());
        $fields = ['name' => 'Name', 'email' => 'Email', 'password' => 'New password', 'role' => 'Role', 'permissions' => 'Individual permissions'];
        $roleDefaults = \App\Models\User::rolePermissions($user->role);
        // After a refused save, the boxes as they were sent: with none ticked nothing is sent. Your own
        // boxes are read-only and never sent, so they always show what you can do now.
        $ticked = ! $isSelf && session()->hasOldInput() ? (array) old('permissions', []) : $effective;
        $permissionsError = $errors->first('permissions') ?: $errors->first('permissions.*');
    @endphp
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('users.index') }}" class="hover:underline">Users</a> / <span aria-current="page">{{ $user->name }}</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Edit {{ $user->name }}</h1>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="user" :fields="$fields" />

            <form method="POST" action="{{ route('users.update', $user) }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf
                @method('PUT')

                <x-form.section title="Account">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name', $user->name)" required />
                    </x-form.field>

                    <x-form.field name="email" label="Email">
                        <x-form.input type="email" :value="old('email', $user->email)" required />
                    </x-form.field>
                </x-form.section>

                {{-- Never filled in: a password is not sent back to the page. --}}
                <x-form.section title="Password" optional description="Leave both empty to keep the current password.">
                    <x-form.field name="password" label="New password" help="At least 8 characters.">
                        <x-form.input type="password" autocomplete="new-password" />
                    </x-form.field>

                    <x-form.field name="password_confirmation" label="Confirm new password">
                        <x-form.input type="password" autocomplete="new-password" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Role">
                    @if($isSelf)
                        <div class="flex items-start gap-2.5 rounded-lg bg-amber-50 px-3 py-2.5 text-[13px] text-amber-800 sm:col-span-2">
                            <x-heroicon-o-information-circle class="mt-px h-4 w-4 shrink-0" aria-hidden="true" />
                            <p>This is your own account. Another admin has to change your role or permissions.</p>
                        </div>
                    @endif

                    <x-form.field name="role" label="Role" help="Changing the role resets this user's individual permissions to the new role's defaults.">
                        <x-form.select :disabled="$isSelf">
                            @foreach($roles as $key => $role)
                                <option value="{{ $key }}" @selected(old('role', $user->role) === $key)>{{ $role['label'] }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Individual permissions" description="Ticked boxes are what this user can do now. Changes here apply to this user only.">
                    <fieldset class="min-w-0 sm:col-span-2" @if($permissionsError) aria-describedby="permissions-error" @endif>
                        <legend class="sr-only">Individual permissions</legend>
                        <div class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2">
                            @foreach($permissions as $key => $label)
                                {{-- The first box takes the group's id, so the error summary can move to it. --}}
                                @php $id = $loop->first ? 'permissions' : 'permissions-' . str_replace('.', '-', $key); @endphp
                                <div class="flex items-start gap-2.5">
                                    <input type="checkbox" id="{{ $id }}" name="permissions[]" value="{{ $key }}" aria-describedby="{{ $id }}-key"
                                           @checked(in_array($key, $ticked, true)) @disabled($isSelf)
                                           class="mt-0.5 h-4 w-4 shrink-0 rounded border-black/[.24] text-blue-600 focus:ring-blue-600 disabled:opacity-60">
                                    <div class="min-w-0">
                                        <label for="{{ $id }}" class="text-[13px] text-gray-900">{{ $label }}</label>
                                        <p id="{{ $id }}-key" class="text-xs text-gray-600">
                                            {{ $key }} · {{ in_array($key, $roleDefaults, true) ? 'in role' : 'not in role' }}
                                        </p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @if($permissionsError)
                            <p id="permissions-error" class="mt-2 flex items-start gap-1 text-xs font-medium text-[#a32222]">
                                <x-heroicon-m-exclamation-circle class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $permissionsError }}
                            </p>
                        @endif
                    </fieldset>
                </x-form.section>

                <x-form.footer :cancel="route('users.index')" submit="Save changes" note="Access changes and password resets are logged with your name." />
            </form>
        </div>
    </div>
</x-app-layout>
