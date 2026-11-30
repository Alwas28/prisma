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
            RoleSeeder::class,
            UserSeeder::class,
            FacultySeeder::class,
            GrantProgramSeeder::class,
            TktInstrumentSeeder::class,
            ProposalSeeder::class,
            ReviewSeeder::class,
            ImplementationSeeder::class,
            AnnouncementSeeder::class,
            ResearchProfileSeeder::class,
            HelpArticleSeeder::class,
        ]);
    }
}
