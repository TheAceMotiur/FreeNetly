<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the demo panel: one administrator and four accounts, each with its
     * own websites, databases, mailboxes and FTP users.
     */
    public function run(): void
    {
        $this->call(PanelSeeder::class);
    }
}
