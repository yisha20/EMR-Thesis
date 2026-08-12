<?php

use App\Role;
use Illuminate\Database\Seeder;

class RolesTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Role::firstOrCreate([
            'name' => 'Administrator',
        ]);

        Role::firstOrCreate([
            'name' => 'Doctor',
        ]);

        Role::firstOrCreate([
            'name' => 'Nurse',
        ]);

        Role::firstOrCreate([
            'name' => 'OPD/Dependent',
        ]);

        Role::firstOrCreate([
            'name' => 'Student',
        ]);
    }
}
