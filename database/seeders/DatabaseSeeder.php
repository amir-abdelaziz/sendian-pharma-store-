<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * `php artisan db:seed` loads the fictional demo data set and refuses to
     * run in production. Production starts empty: run migrations, then
     * `php artisan sendian:create-admin`.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
