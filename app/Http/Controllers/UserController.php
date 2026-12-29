<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        // Disabled is a role in config/permissions.php but is the Disabled view here.
        $roles = collect(User::roles())->except('disabled')->map(fn ($role) => $role['label']);
        $role = is_string($request->query('role')) && $roles->has($request->query('role')) ? $request->query('role') : null;

        // Only what the list shows: no password hash or remember token.
        $filtered = fn () => User::query()
            ->select(['id', 'name', 'email', 'role', 'granted_permissions', 'revoked_permissions'])
            ->when($role, fn ($q, $v) => $q->where('role', $v))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")));

        $all = $filtered()->count();
        $disabled = $filtered()->where('role', 'disabled')->count();
        $views = [
            'all' => ['All', $all, null],
            'active' => ['Active', $all - $disabled, null],
            'disabled' => ['Disabled', $disabled, null],
        ];
        $view = ListPage::view($request, $views);

        $columns = ['name' => 'asc', 'email' => 'asc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'name');

        // $sort is a whitelisted column and $dir asc or desc (ListPage::sort).
        $users = $filtered()
            ->when($view === 'active', fn ($q) => $q->where(fn ($q) => $q->where('role', '!=', 'disabled')->orWhereNull('role')))
            ->when($view === 'disabled', fn ($q) => $q->where('role', 'disabled'))
            ->orderBy($sort, $dir)->orderBy('id')
            ->paginate(ListPage::PER_PAGE)->withQueryString();

        return view('users.index', [
            'users' => $users,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'roles' => $roles,
            'role' => $role,
        ]);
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
        ], [], [
            // "The selected permission is invalid." rather than "The selected permissions.3 is invalid."
            'permissions.*' => 'permission',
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
