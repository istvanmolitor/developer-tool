<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            PromptSeeder::class,
            StackSeeder::class,
            ProjectSeeder::class,
            AgentSeeder::class,
            AgentAvatarSeeder::class,
            MailboxSeeder::class,
        ]);
    }
}
