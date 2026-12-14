<?php

namespace Tests\Feature;

use App\EmergencyEncounter;
use App\MedicalRecord;
use App\Patient;
use App\PatientAccount;
use App\Role;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmergencyPatientIdentificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_verified_student_link_preserves_the_encounter_and_audit_history()
    {
        $nurse = $this->user('Nurse');
        $student = $this->user('Student');
        $target = $this->patient($nurse, ['id_number' => uniqid('ID-'), 'birthdate' => '2003-02-10']);
        $account = PatientAccount::create([
            'user_id' => $student->id,
            'patient_id' => $target->id,
            'patient_type' => 'student',
            'student_id_number' => ' '.$target->id_number,
            'verification_status' => 'verified',
            'health_assessment_status' => 'patient_submitted',
        ]);
        $encounter = $this->intake($nurse);
        $source = $encounter->patient;
        $source->update(['birthdate' => '2003-02-12']);
        $record = $encounter->medicalRecord()->firstOrFail();
        $record->update(['description' => 'Synthetic record note', 'recommendation' => 'Synthetic follow-up']);
        $existing = $target->medicalRecords()->create(['record_type' => 'Walk-in Visit', 'chief_complaint' => 'Existing visit']);
        $before = Patient::count();

        $this->get(route('emergency-intakes.show', $encounter))->assertSee('Identify / Link Patient');
        $this->get(route('patients.show', $source))->assertSee('Identify / Link Patient');
        $this->post(route('patient-merges.search', $source), ['student_id' => substr($target->id_number, 0, -1)])
            ->assertOk()->assertSee('No verified patient record matches')->assertDontSee('Confirm and Link Patient');

        $search = $this->post(route('patient-merges.search', $source), ['student_id' => $target->id_number])
            ->assertOk()->assertSee('Review differences before linking')->assertSee('Confirm and Link Patient');
        $confirmation = $search->viewData('confirmation');

        $this->from(route('patient-merges.create', $source))
            ->post(route('patient-merges.store', $source), ['confirmation' => $confirmation])
            ->assertSessionHasErrors('identity_confirmed');
        $this->post(route('patient-merges.store', $source), [
            'confirmation' => 'tampered',
            'identity_confirmed' => '1',
        ])->assertStatus(422);
        $this->assertSame($source->id, $record->fresh()->patient_id);

        $account->update(['verification_status' => 'pending_verification']);
        $this->post(route('patient-merges.search', $source), ['student_id' => $target->id_number])
            ->assertOk()->assertSee('A student account matches this ID')
            ->assertDontSee('Confirm and Link Patient')->assertDontSee('Student registration address');
        $payload = ['confirmation' => $confirmation, 'identity_confirmed' => '1'];
        $this->post(route('patient-merges.store', $source), $payload)->assertStatus(422);
        $this->assertSame($source->id, $encounter->fresh()->patient_id);
        $account->update(['verification_status' => 'verified']);

        $this->post(route('patient-merges.store', $source), $payload)->assertRedirect(route('emergency-intakes.show', $encounter));
        $this->get(route('emergency-intakes.show', $encounter))->assertOk()
            ->assertSee('All previously recorded emergency information has been preserved.')
            ->assertDontSee('Identify / Link Patient');
        $this->get(route('medical-records.show', $target))->assertOk()->assertSee('Synthetic emergency concern');

        $this->assertSame($before, Patient::count());
        $this->assertDatabaseHas('patients', ['id' => $source->id, 'profile_status' => 'merged', 'status' => 'Inactive', 'temporary_identifier' => $source->temporary_identifier]);
        $this->assertDatabaseHas('patients', ['id' => $target->id, 'birthdate' => '2003-02-10', 'profile_status' => 'verified']);
        $this->assertDatabaseHas('emergency_encounters', ['id' => $encounter->id, 'patient_id' => $target->id, 'observed_symptoms' => 'Synthetic observation', 'initial_notes' => 'Temporary description: Synthetic intake note']);
        $this->assertDatabaseHas('medical_records', ['id' => $record->id, 'patient_id' => $target->id, 'emergency_encounter_id' => $encounter->id, 'description' => 'Synthetic record note', 'recommendation' => 'Synthetic follow-up']);
        $this->assertDatabaseHas('medical_records', ['id' => $existing->id, 'patient_id' => $target->id]);
        $this->assertDatabaseHas('patient_merge_logs', ['source_patient_id' => $source->id, 'target_patient_id' => $target->id, 'merged_by' => $nurse->id]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $nurse->id, 'action' => 'Emergency patient identified']);

        $this->post(route('patient-merges.store', $source), $payload)->assertStatus(422);
        $this->get(route('patient-merges.create', $source))->assertRedirect(route('patients.show', $target));
        $this->assertSame(1, DB::table('patient_merge_logs')->where('source_patient_id', $source->id)->count());
        $this->assertSame(1, MedicalRecord::where('emergency_encounter_id', $encounter->id)->count());
    }

    public function test_pending_student_requires_separate_administrator_verification()
    {
        $nurse = $this->user('Nurse');
        $admin = $this->user('Administrator');
        $student = $this->user('Student');
        $identifier = uniqid('PENDING-');
        \App\Student::create([
            'user_id' => $student->id,
            'student_id_number' => $identifier,
            'first_name' => 'Synthetic',
            'last_name' => 'Student',
            'email' => $student->email,
            'college_department' => 'Synthetic department',
            'contact_number' => '09000000000',
        ]);
        $account = PatientAccount::create([
            'user_id' => $student->id,
            'patient_type' => 'student',
            'student_id_number' => $identifier,
            'verification_status' => 'pending_verification',
        ]);
        $source = $this->intake($nurse)->patient;
        $search = route('patient-merges.search', $source);
        $verify = route('patient-merges.verify-student', [$source, $account]);
        $data = ['official_id' => $identifier, 'university_id_checked' => '1'];

        $this->post($search, ['student_id' => $identifier])->assertOk()
            ->assertSee('awaiting verification')->assertDontSee('Confirm and Link Patient');
        $this->post($verify, $data)->assertForbidden();
        $this->actingAs($admin)->post($verify, ['official_id' => 'wrong', 'university_id_checked' => '1'])
            ->assertStatus(422);
        $this->post($verify, $data)->assertRedirect(route('patient-merges.create', $source));
        $this->assertSame('verified', $account->fresh()->verification_status);
        $this->actingAs($nurse)->post($search, ['student_id' => $identifier])->assertOk()
            ->assertSee('submit their health assessment')->assertDontSee('Confirm and Link Patient');
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'Student account identity verified']);
    }

    public function test_only_authorized_roles_can_lookup_or_link_an_unknown_patient()
    {
        $nurse = $this->user('Nurse');
        $encounter = $this->intake($nurse);
        $source = $encounter->patient;
        $target = $this->patient($nurse, ['id_number' => uniqid('ID-')]);
        $this->post(route('patient-merges.search', $source), ['student_id' => $target->id_number])
            ->assertOk()->assertSee('Confirm and Link Patient');
        $this->get(route('patient-merges.create', $target))->assertStatus(422);

        foreach (['Doctor', 'Staff', 'Student'] as $role) {
            $this->actingAs($this->user($role));
            $this->get(route('patient-merges.create', $source))->assertForbidden();
            $this->post(route('patient-merges.search', $source), ['student_id' => $target->id_number])->assertForbidden();
            $this->post(route('patient-merges.store', $source), [])->assertForbidden();
        }
        $this->assertSame($source->id, $encounter->fresh()->patient_id);
    }

    public function test_failure_after_reassignment_rolls_back_the_link_and_audit()
    {
        $nurse = $this->user('Nurse');
        $encounter = $this->intake($nurse);
        $source = $encounter->patient;
        $target = $this->patient($nurse, ['id_number' => uniqid('ID-')]);
        $confirmation = $this->post(route('patient-merges.search', $source), ['student_id' => $target->id_number])
            ->assertOk()->viewData('confirmation');

        \Illuminate\Support\Facades\Event::listen(
            'eloquent.creating: '.\App\Models\ActivityLog::class,
            function ($log) {
                if ($log->action === 'Emergency patient identified') {
                    abort(422, 'Synthetic audit write failure.');
                }
            }
        );
        $this->post(route('patient-merges.store', $source), [
            'confirmation' => $confirmation,
            'identity_confirmed' => '1',
        ])->assertStatus(422);

        $this->assertSame($source->id, $encounter->fresh()->patient_id);
        $this->assertSame($source->id, $encounter->medicalRecord()->firstOrFail()->patient_id);
        $this->assertSame('provisional', $source->fresh()->profile_status);
        $this->assertDatabaseMissing('patient_merge_logs', ['source_patient_id' => $source->id]);
        $this->assertDatabaseMissing('activity_logs', ['user_id' => $nurse->id, 'action' => 'Emergency patient identified']);
    }

    private function intake(User $nurse): EmergencyEncounter
    {
        $response = $this->actingAs($nurse)->post(route('emergency-intakes.store'), [
            'intake_mode' => 'unknown',
            'arrival_at' => now()->format('Y-m-d H:i:s'),
            'primary_concern' => 'Synthetic emergency concern',
            'observed_symptoms' => 'Synthetic observation',
            'temporary_description' => 'Synthetic intake note',
            'triage_priority' => 'high',
            'encounter_type' => 'emergency',
        ])->assertRedirect();
        $encounter = EmergencyEncounter::where('created_by', $nurse->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('emergency-intakes.show', $encounter));
        $this->assertStringStartsWith('EMG-', $encounter->patient->temporary_identifier);

        return $encounter;
    }

    private function patient(User $nurse, array $attributes): Patient
    {
        return Patient::create($attributes + [
            'first_name' => 'Synthetic',
            'last_name' => 'Student',
            'type' => 'Student',
            'status' => 'Active',
            'profile_status' => 'verified',
            'added_by' => $nurse->id,
        ]);
    }

    private function user(string $role): User
    {
        return User::create([
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
            'email' => uniqid('synthetic-').'@example.test',
            'first_name' => 'Synthetic',
            'last_name' => $role,
            'password' => bcrypt('synthetic-test-password'),
            'status' => 'Active',
        ]);
    }
}
