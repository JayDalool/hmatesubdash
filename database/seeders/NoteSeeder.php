<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Note;
use App\Models\Client;
use App\Models\User;

class NoteSeeder extends Seeder
{
    public function run(): void
    {
        $userIds = User::pluck('id')->all();
        $clientIds = Client::pluck('id')->all();

        foreach ($clientIds as $clientId) {
            Note::factory()
                ->count(5)
                ->create([
                    'client_id' => $clientId,
                    'user_id' => $userIds[array_rand($userIds)],
                ]);
        }
    }
}
