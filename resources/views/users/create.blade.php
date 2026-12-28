<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6 max-w-3xl">
            <div>
                <a href="{{ route('users.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; Users</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Add User</h1>
            </div>

            <form method="POST" action="{{ route('users.store') }}" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
                @csrf

                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">Name</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required class="input w-full">
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required class="input w-full">
                    <x-input-error :messages="$errors->get('email')" class="mt-1" />
                </div>

                <div>
                    <label for="role" class="block text-sm font-medium text-slate-700">Role</label>
                    <select id="role" name="role" class="input w-full">
                        @foreach($roles as $key => $role)
                            <option value="{{ $key }}" @selected(old('role', config('permissions.default_role')) === $key)>{{ $role['label'] }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('role')" class="mt-1" />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
                        <input id="password" type="password" name="password" required autocomplete="new-password" class="input w-full">
                        <x-input-error :messages="$errors->get('password')" class="mt-1" />
                    </div>
                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="input w-full">
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <a href="{{ route('users.index') }}" class="btn-secondary">Cancel</a>
                    <button type="submit" class="btn-primary">Create user</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
