<?php

namespace Tests\Feature;

use App\Role;
use App\Service;
use App\Patient;
use App\PatientAccount;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LiveTestingFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function user($roleName)
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'role_id' => $role->id,
            'first_name' => $roleName,
            'middle_name' => 'Test',
            'last_name' => 'User',
            'username' => strtolower($roleName).uniqid(),
            'email' => strtolower($roleName).uniqid().'@example.test',
            'password' => bcrypt('password'),
            'status' => 'Active',
            'birthdate' => '1990-04-23',
        ]);
    }

    public function test_administrator_can_add_edit_archive_and_restore_a_service()
    {
        $admin = $this->user('Administrator');
        $this->actingAs($admin)->get(route('services.create'))
            ->assertOk()
            ->assertSee('Create Service');
        $this->actingAs($admin)->post(route('services.store'), [
            'name' => 'Live Testing Service',
            'category' => 'Treatment',
            'description' => 'Regression coverage for clinic service management.',
            'status' => 'Active',
        ])->assertSessionHas('success');

        $service = Service::where('name', 'Live Testing Service')->firstOrFail();
        $this->actingAs($admin)->put(route('services.update', $service), [
            'name' => 'Updated Live Testing Service',
            'category' => 'First Aid',
            'description' => 'Updated regression service.',
            'status' => 'Inactive',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->delete(route('services.destroy', $service))->assertSessionHas('success');
        $this->assertSoftDeleted('services', ['id' => $service->id]);
        $this->actingAs($admin)->get(route('services.restore', $service->id))->assertStatus(405);
        $this->assertSoftDeleted('services', ['id' => $service->id]);
        $this->actingAs($admin)->post(route('services.restore', $service->id))->assertSessionHas('success');
        $this->assertDatabaseHas('services', ['id' => $service->id, 'deleted_at' => null]);
    }

    public function test_nurse_can_manage_services_but_doctor_cannot()
    {
        $nurse = $this->user('Nurse');
        $doctor = $this->user('Doctor');

        $this->actingAs($nurse)->get(route('services.create'))->assertOk();
        $this->actingAs($nurse)->post(route('services.store'), [
            'name' => 'Nurse Managed Service',
            'category' => 'First Aid',
            'description' => 'A service maintained by nursing personnel.',
            'status' => 'Active',
        ])->assertSessionHas('success');

        $service = Service::where('name', 'Nurse Managed Service')->firstOrFail();
        $this->actingAs($nurse)->get(route('services.edit', $service))->assertOk();
        $this->actingAs($doctor)->get(route('services.create'))->assertForbidden();
        $this->actingAs($doctor)->get(route('services.edit', $service))->assertForbidden();
        $this->actingAs($nurse)->delete(route('services.destroy', $service))->assertSessionHas('success');
    }

    public function test_staff_account_type_birthdate_and_current_directory_are_rendered()
    {
        $admin = $this->user('Administrator');
        $staff = $this->user('Nurse');

        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()->assertSee('Staff');
        $this->actingAs($admin)->get(route('users.edit', $staff))
            ->assertOk()->assertSee('value="1990-04-23"', false);
        $this->actingAs($staff)->get(route('doctors'))
            ->assertOk()
            ->assertSee('Sittie Aina S. Derogongan')
            ->assertSee('Emelio T. Lozano')
            ->assertDontSee('OMADLE, ADONIS M.');
    }

    public function test_admin_user_edit_synchronizes_the_linked_clinical_patient_profile()
    {
        $admin = $this->user('Administrator');
        $portalUser = $this->user('Patient');
        $patient = Patient::create([
            'id_number' => 'SYNC-1001', 'first_name' => 'Old', 'middle_name' => 'M',
            'last_name' => 'Name', 'status' => 'Active', 'added_by' => $admin->id,
        ]);
        PatientAccount::create([
            'user_id' => $portalUser->id, 'patient_id' => null,
            'patient_type' => 'faculty', 'faculty_id_number' => 'SYNC-1001',
            'verification_status' => 'verified',
        ]);

        $this->actingAs($admin)->put(route('users.update', $portalUser), [
            'role_id' => $portalUser->role_id,
            'first_name' => 'Updated', 'middle_name' => 'Patient', 'last_name' => 'Profile',
            'username' => $portalUser->username, 'email' => 'updated.patient@example.test',
            'gender' => 'Female', 'civil_status' => 'Single', 'age' => 24,
            'birthdate' => '2002-05-17', 'home_address' => 'Home Address',
            'present_address' => 'Present Address', 'phone_number' => '09171234567',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('patients', [
            'id' => $patient->id, 'first_name' => 'Updated', 'middle_name' => 'Patient',
            'last_name' => 'Profile', 'email' => 'updated.patient@example.test',
            'birthdate' => '2002-05-17', 'phone_number' => '09171234567',
            'updated_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('patient_accounts', [
            'user_id' => $portalUser->id, 'patient_id' => $patient->id,
        ]);
    }
}
