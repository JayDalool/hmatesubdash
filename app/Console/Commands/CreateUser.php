<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateUser extends Command
{
    protected $signature = 'user:create {name : Full name} {email : Login email address}';

    protected $description = 'Create a staff account (public sign-up is disabled)';

    public function handle(): int
    {
        $data = [
            'name' => $this->argument('name'),
            'email' => strtolower($this->argument('email')),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Confirm password'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // The User model hashes the password.
        User::create($validator->safe()->only(['name', 'email', 'password']));

        $this->info("Account created for {$data['email']}.");

        return self::SUCCESS;
    }
}
