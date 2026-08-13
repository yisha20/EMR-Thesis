<?php

namespace Tests\Feature;

use App\ClinicQueue;
use App\Consultation;
use App\Patient;
use App\PatientAccount;
use App\Role;
use App\Services\ArchiveWorkflowService;
use App\Student;
use App\StudentComplaint;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_archive_synchronizes_user_patient_and_pending_complaint()
    {
        [$user,$patient,$account,$student]=$this->linkedPatient();
        $complaint=$this->complaint($student,$patient,$account,'Pending');
        app(ArchiveWorkflowService::class)->archiveUser($user->id, null);
        $this->assertSoftDeleted('users',['id'=>$user->id]);
        $this->assertSoftDeleted('patients',['id'=>$patient->id]);
        $this->assertDatabaseHas('student_complaints',['id'=>$complaint->id,'status'=>'Cancelled']);
    }

    public function test_archive_cancels_waiting_queue_without_deleting_it()
    {
        [$user,$patient,$account,$student]=$this->linkedPatient();
        $complaint=$this->complaint($student,$patient,$account,'Reviewed');
        $queue=ClinicQueue::create(['queue_date'=>today(),'queue_type'=>'counter','ticket_number'=>'A-'.uniqid(),
            'patient_account_id'=>$account->id,'student_complaint_id'=>$complaint->id,'priority'=>'low','status'=>'waiting']);
        app(ArchiveWorkflowService::class)->archiveUser($user->id, null);
        $this->assertDatabaseHas('clinic_queues',['id'=>$queue->id,'status'=>'cancelled']);
    }

    public function test_archive_cancels_pending_consultation_and_clears_assignment()
    {
        [$user,$patient,$account,$student]=$this->linkedPatient();
        $complaint=$this->complaint($student,$patient,$account,'Forwarded');
        $doctor=$this->user('Doctor');
        $consultation=Consultation::create(['student_complaint_id'=>$complaint->id,'patient_id'=>$patient->id,
            'service_needed'=>'Consultation','priority'=>'Low','forwarded_by'=>$doctor->id,'forwarded_at'=>now(),
            'status'=>'Pending Consultation','doctor_id'=>$doctor->id]);
        app(ArchiveWorkflowService::class)->archiveUser($user->id, null);
        $this->assertDatabaseHas('consultations',['id'=>$consultation->id,'status'=>'Cancelled','doctor_id'=>null]);
    }

    public function test_archive_is_atomic_and_blocked_during_consultation()
    {
        [$user,$patient,$account,$student]=$this->linkedPatient();
        $complaint=$this->complaint($student,$patient,$account,'In Consultation');
        $doctor=$this->user('Doctor');
        Consultation::create(['student_complaint_id'=>$complaint->id,'patient_id'=>$patient->id,'service_needed'=>'Consultation',
            'priority'=>'High','forwarded_by'=>$doctor->id,'forwarded_at'=>now(),'status'=>'In Consultation','doctor_id'=>$doctor->id,'started_at'=>now()]);
        try { app(ArchiveWorkflowService::class)->archiveUser($user->id, null); $this->fail('Archive should be blocked.'); }
        catch (\DomainException $e) { $this->assertStringContainsString('active clinic encounter',$e->getMessage()); }
        $this->assertNull(User::find($user->id)->deleted_at);
        $this->assertNull(Patient::find($patient->id)->deleted_at);
    }

    public function test_restore_does_not_reactivate_cancelled_workflow()
    {
        [$user,$patient,$account,$student]=$this->linkedPatient();
        $complaint=$this->complaint($student,$patient,$account,'Pending');
        $service=app(ArchiveWorkflowService::class);
        $service->archiveUser($user->id,null);
        $service->restoreUser($user->id,null);
        $this->assertNull(User::find($user->id)->deleted_at);
        $this->assertNull(Patient::find($patient->id)->deleted_at);
        $this->assertDatabaseHas('student_complaints',['id'=>$complaint->id,'status'=>'Cancelled']);
    }

    private function linkedPatient()
    {
        $user=$this->user('Patient');
        $patient=Patient::create(['first_name'=>'Archive','last_name'=>'Test','gender'=>'Male','status'=>'Active','added_by'=>$user->id,'updated_by'=>$user->id]);
        $account=PatientAccount::create(['user_id'=>$user->id,'patient_id'=>$patient->id,'patient_type'=>'student','student_id_number'=>'AR-'.uniqid(),'verification_status'=>'verified','health_assessment_status'=>'patient_submitted']);
        $student=Student::create(['user_id'=>$user->id,'student_id_number'=>$account->student_id_number,'college_department'=>'CSM','contact_number'=>'000']);
        return [$user,$patient,$account,$student];
    }

    private function complaint($student,$patient,$account,$status)
    {
        return StudentComplaint::create(['student_id'=>$student->id,'patient_id'=>$patient->id,'patient_account_id'=>$account->id,
            'student_id_number'=>$student->student_id_number,'student_name'=>'Archive Test','chief_complaint'=>'Test',
            'symptoms_description'=>'Test','urgency_level'=>'Low','triage_priority'=>'low','status'=>$status,'submitted_at'=>now()]);
    }

    private function user($role)
    {
        $role=Role::firstOrCreate(['name'=>$role]);
        return User::create(['role_id'=>$role->id,'name'=>$role->name.' Test','first_name'=>$role->name,'last_name'=>'Test',
            'email'=>uniqid().'@example.test','password'=>bcrypt('password'),'status'=>'Active']);
    }
}
