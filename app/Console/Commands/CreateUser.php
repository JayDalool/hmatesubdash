<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateUser extends Command
{
    protected $signature = 'user:create {name : Full name} {email : Login email address}
                            {--role= : Role key from config/permissions.php (default: the configured default role)}';

    protected $description = 'Create a staff account (public sign-up is disabled)';

    public function handle(): int
    {
        $data = [
            'name' => $this->argument('name'),
            'email' => strtolower($this->argument('email')),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Confirm password'),
            'role' => $this->option('role') ?: config('permissions.default_role'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(array_keys(User::roles()))],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // The User model hashes the password. Role is not mass assignable, so set it directly.
        $user = new User($validator->safe()->only(['name', 'email', 'password']));
        $user->role = $data['role'];
        $user->save();

        $this->info("Account created for {$data['email']} with role {$user->roleLabel()}.");

        return self::SUCCESS;
    }
}
