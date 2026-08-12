<?php

use App\User;
use App\Role;
use Illuminate\Database\Seeder;

class UsersTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        User::updateOrCreate(['email' => 'admin@admin.com'], [
            'first_name' => 'Anne',
            'middle_name' => 'Medieval',
            'last_name' => 'Abdulazis',
            'email' => 'admin@admin.com',
            'password' => bcrypt('password'),
            'civil_status' => 'Single',
            'age' => 20,
            'birthdate' => today(),
            'present_address' => 'Earth',
            'gender' => 'Female',
            'role_id' => Role::where('name', 'Administrator')->value('id'),
            'username' => 'admin',
            'name' => 'Anne Medieval Abdulazis',
            'status' => 'Active',
            'first_login' => false,
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'deleted_at' => null,
            'phone_number' => 9167784412,
            'license_number' => '123456',
        ]);

        User::updateOrCreate(['email' => 'doctor@doctor.com'], [
            'first_name' => 'Doky Carl',
            'middle_name' => 'Medieval',
            'last_name' => 'Schawrznerger',
            'email' => 'doctor@doctor.com',
            'password' => bcrypt('password'),
            'civil_status' => 'Single',
            'age' => 20,
            'birthdate' => today(),
            'present_address' => 'Earth',
            'gender' => 'Female',
            'role_id' => Role::where('name', 'Doctor')->value('id'),
            'username' => 'doctor',
            'name' => 'Doky Carl Medieval Schawrznerger',
            'status' => 'Active',
            'first_login' => false,
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'deleted_at' => null,
            'phone_number' => 9167784412,
            'license_number' => '123456',
        ]);

        User::updateOrCreate(['email' => 'nurse@nurse.com'], [
            'first_name' => 'Nars',
            'middle_name' => 'Medieval',
            'last_name' => 'Musky',
            'email' => 'nurse@nurse.com',
            'password' => bcrypt('password'),
            'civil_status' => 'Single',
            'age' => 20,
            'birthdate' => today(),
            'present_address' => 'Earth',
            'gender' => 'Female',
            'role_id' => Role::where('name', 'Nurse')->value('id'),
            'username' => 'nurse',
            'name' => 'Nars Medieval Musky',
            'status' => 'Active',
            'first_login' => false,
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'deleted_at' => null,
            'phone_number' => 9167784412,
            'license_number' => '123456',
        ]);
    }
}
