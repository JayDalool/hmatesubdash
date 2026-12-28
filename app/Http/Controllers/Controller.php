<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    protected const CREDENTIAL_FIELDS = ['db_host', 'db_port', 'db_name', 'db_username', 'db_password'];

    /**
     * The client and branch forms also carry database fields. Drop them for users who may
     * not change database details, so those forms cannot be used to get around the check.
     */
    protected function withoutCredentialsUnlessAllowed(array $data): array
    {
        if (Gate::allows('credentials.edit')) {
            return $data;
        }

        return array_diff_key($data, array_flip(self::CREDENTIAL_FIELDS));
    }
}
