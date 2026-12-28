<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6 max-w-3xl">
            <div>
                <a href="{{ route('users.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; Users</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Edit {{ $user->name }}</h1>
            </div>

            <form method="POST" action="{{ route('users.update', $user) }}" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-6">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required class="input w-full">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required class="input w-full">
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                    </div>
                </div>

                @php $isSelf = $user->is(auth()->user()); @endphp

                @if($isSelf)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        This is your own account. Another admin has to change your role or permissions.
                    </div>
                @endif

                <div>
                    <label for="role" class="block text-sm font-medium text-slate-700">Role</label>
                    <select id="role" name="role" class="input w-full" @disabled($isSelf)>
                        @foreach($roles as $key => $role)
                            <option value="{{ $key }}" @selected(old('role', $user->role) === $key)>{{ $role['label'] }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Changing the role resets this user's individual permissions to the new role's defaults.</p>
                    <x-input-error :messages="$errors->get('role')" class="mt-1" />
                </div>

                <fieldset>
                    <legend class="text-sm font-medium text-slate-700">Permissions</legend>
                    <p class="mt-1 text-xs text-slate-500">
                        Ticked boxes are what this user can do now. Changes here apply to this user only.
                    </p>
                    @php
                        $roleDefaults = \App\Models\User::rolePermissions($user->role);
                        $ticked = old('permissions', $effective);
                    @endphp
                    <div class="mt-3 space-y-2">
                        @foreach($permissions as $key => $label)
                            <label class="flex items-start gap-3 text-sm">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" class="mt-1" @checked(in_array($key, $ticked, true)) @disabled($isSelf)>
                                <span>
                                    <span class="text-slate-800">{{ $label }}</span>
                                    <span class="block text-xs text-slate-400">
                                        {{ $key }} &middot; {{ in_array($key, $roleDefaults, true) ? 'in role' : 'not in role' }}
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('permissions')" class="mt-1" />
                </fieldset>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">New password (optional)</label>
                        <input id="password" type="password" name="password" autocomplete="new-password" class="input w-full">
                        <x-input-error :messages="$errors->get('password')" class="mt-1" />
                    </div>
                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm new password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" class="input w-full">
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <a href="{{ route('users.index') }}" class="btn-secondary">Cancel</a>
                    <button type="submit" class="btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
