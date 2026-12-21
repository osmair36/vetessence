<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        // Seeders operacionais (seguros para qualquer ambiente, idempotentes)
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            BranchSeeder::class,
            DepartmentPositionSeeder::class,
            BreedDefaultSeeder::class,
            ZoonosisSeeder::class,
            VaccineProtocolSeeder::class,
            ConsentTemplateSeeder::class,
            GeoSeeder::class,
            AmigoBichoSettingsSeeder::class,
        ]);

        // Seeders demonstrativos SOMENTE fora de produção e com DEMO_MODE=true explícito
        if (!app()->environment('production') && config('demo.enabled')) {
            $this->call([
                DemoUserSeeder::class,
                SampleDataSeeder::class,
            ]);
        }
    }
}
