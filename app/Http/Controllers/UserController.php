<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        $users = User::orderBy('name')->get();

        return view('users.index', compact('users'));
    }

    public function create()
    {
        return view('users.create', ['roles' => User::roles()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(array_keys(User::roles()))],
        ]);

        $user = new User([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
        ]);
        $user->role = $data['role'];
        $user->save();

        activity('users')
            ->causedBy($request->user())
            ->performedOn($user)
            ->withProperties(['new' => $this->accessSnapshot($user)])
            ->log('created user');

        return redirect()->route('users.index')->with('success', "Account created for {$user->email}.");
    }

    public function edit(User $user)
    {
        return view('users.edit', [
            'user' => $user,
            'roles' => User::roles(),
            'permissions' => config('permissions.permissions'),
            'effective' => $user->effectivePermissions(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        // Nobody changes their own access. That stops an admin locking themselves out, and
        // because the editor keeps users.manage, one account can always manage users.
        $isSelf = $user->is($request->user());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => [Rule::requiredIf(! $isSelf), Rule::in(array_keys(User::roles()))],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(User::allPermissions())],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ]);

        $before = $this->accessSnapshot($user);

        $user->name = $data['name'];
        $user->email = strtolower($data['email']);

        // On your own page the role and permission fields are read-only; anything sent is ignored.
        if (! $isSelf) {
            if ($data['role'] !== $user->role) {
                // A new role starts from its own defaults; ticked boxes belonged to the old role.
                $user->role = $data['role'];
                $user->granted_permissions = null;
                $user->revoked_permissions = null;
            } else {
                // Store only the differences from the role, so a later change to the role's
                // defaults in config/permissions.php still reaches this user.
                $ticked = $data['permissions'] ?? [];
                $defaults = User::rolePermissions($user->role);
                $user->granted_permissions = array_values(array_diff($ticked, $defaults)) ?: null;
                $user->revoked_permissions = array_values(array_diff($defaults, $ticked)) ?: null;
            }
        }

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        $after = $this->accessSnapshot($user);

        if ($before !== $after) {
            activity('users')
                ->causedBy($request->user())
                ->performedOn($user)
                ->withProperties(['old' => $before, 'new' => $after])
                ->log('changed user access');
        }

        if (! empty($data['password'])) {
            // Never put the password itself in the log.
            activity('users')->causedBy($request->user())->performedOn($user)->log('reset user password');
        }

        return redirect()->route('users.index')->with('success', "Saved {$user->email}.");
    }

    private function accessSnapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'granted_permissions' => $this->sorted($user->granted_permissions),
            'revoked_permissions' => $this->sorted($user->revoked_permissions),
        ];
    }

    private function sorted(?array $permissions): array
    {
        $permissions = $permissions ?? [];
        sort($permissions);

        return $permissions;
    }
}
