<?php

namespace App\Services;

use App\ClinicNotification;
use App\ClinicQueue;
use App\ComplaintStatusLog;
use App\Consultation;
use App\EmergencyEncounter;
use App\Models\ActivityLog;
use App\Patient;
use App\PatientAccount;
use App\QueueStatusLog;
use App\StudentComplaint;
use App\User;
use Illuminate\Support\Facades\DB;

class ArchiveWorkflowService
{
    const ACTIVE_COMPLAINTS = ['Pending', 'Reviewed', 'Forwarded'];
    const CANCELLABLE_QUEUES = ['waiting', 'called', 'missed'];
    const ACTIVE_QUEUES = ['waiting', 'called', 'serving', 'missed'];
    const CANCELLABLE_CONSULTATIONS = ['Pending Consultation', 'Called'];

    public function archiveUser($userId, $actorId)
    {
        return DB::transaction(function () use ($userId, $actorId) {
            $user = User::withTrashed()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $account = PatientAccount::where('user_id', $user->id)->lockForUpdate()->first();
            $patient = $account && $account->patient_id
                ? Patient::whereKey($account->patient_id)->lockForUpdate()->first()
                : null;

            if ($patient && $this->hasActiveCare($patient->id)) {
                throw new \DomainException('This patient currently has an active clinic encounter. Complete or cancel the current service before archiving the account.');
            }

            if ($patient) {
                $this->cancelPendingWorkflow($patient, $account, $actorId);
                $patient->forceFill(['status' => 'Inactive', 'archived_by' => $actorId])->save();
                // Patient archives never cascade into clinical history.
                $patient->delete();
            }

            if ($account) {
                $account->update(['verification_status' => 'inactive']);
            }
            $user->forceFill(['status' => 'Inactive', 'archived_by' => $actorId, 'remember_token' => null])->save();
            if (! $user->trashed()) $user->delete();
            ActivityLog::create(['user_id' => $actorId, 'action' => 'User archived',
                'description' => 'User #'.$user->id.' archived'.($patient ? ' with patient #'.$patient->id : '').'.']);
            return $user;
        });
    }

    public function archivePatient($patientId, $actorId)
    {
        $account = PatientAccount::where('patient_id', $patientId)->first();
        if ($account && $account->user_id) {
            return $this->archiveUser($account->user_id, $actorId);
        }
        return DB::transaction(function () use ($patientId, $actorId) {
            $patient = Patient::whereKey($patientId)->lockForUpdate()->firstOrFail();
            if ($this->hasActiveCare($patient->id)) {
                throw new \DomainException('This patient currently has an active clinic encounter. Complete or cancel the current service before archiving the account.');
            }
            $this->cancelPendingWorkflow($patient, null, $actorId);
            $patient->forceFill(['status'=>'Inactive','archived_by'=>$actorId])->save();
            $patient->delete();
            ActivityLog::create(['user_id'=>$actorId,'action'=>'Patient archived','description'=>'Patient #'.$patient->id.' archived.']);
            return $patient;
        });
    }

    public function restoreUser($userId, $actorId)
    {
        return DB::transaction(function () use ($userId, $actorId) {
            $user = User::withTrashed()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $account = PatientAccount::where('user_id',$user->id)->lockForUpdate()->first();
            $patient = $account && $account->patient_id ? Patient::withTrashed()->whereKey($account->patient_id)->lockForUpdate()->first() : null;
            $user->restore();
            $user->forceFill(['status'=>'Active','archived_by'=>null])->save();
            if ($patient) {
                $patient->restore();
                $patient->forceFill(['status'=>'Active','archived_by'=>null])->save();
                $account->update(['verification_status'=>'verified']);
            }
            ActivityLog::create(['user_id'=>$actorId,'action'=>'User restored','description'=>'User #'.$user->id.' restored'.($patient?' with patient #'.$patient->id:'').'.']);
            return $user;
        });
    }

    public function restorePatient($patientId, $actorId)
    {
        $account = PatientAccount::where('patient_id',$patientId)->first();
        if ($account && $account->user_id) return $this->restoreUser($account->user_id, $actorId);
        return DB::transaction(function () use ($patientId, $actorId) {
            $patient=Patient::withTrashed()->whereKey($patientId)->lockForUpdate()->firstOrFail();
            $patient->restore(); $patient->forceFill(['status'=>'Active','archived_by'=>null])->save();
            ActivityLog::create(['user_id'=>$actorId,'action'=>'Patient restored','description'=>'Patient #'.$patient->id.' restored.']);
            return $patient;
        });
    }

    public function countsForPatient($patientId)
    {
        return ['pending_complaints'=>StudentComplaint::where('patient_id',$patientId)->whereIn('status',self::ACTIVE_COMPLAINTS)->count(),
            'waiting_queues'=>ClinicQueue::whereHas('complaint',fn($q)=>$q->where('patient_id',$patientId))->whereIn('status',self::ACTIVE_QUEUES)->count(),
            'pending_consultations'=>Consultation::where('patient_id',$patientId)->whereIn('status',self::CANCELLABLE_CONSULTATIONS)->count(),
            'blocked'=>$this->hasActiveCare($patientId)];
    }

    private function hasActiveCare($patientId)
    {
        return ClinicQueue::whereHas('complaint',fn($q)=>$q->where('patient_id',$patientId))->where('status','serving')->exists()
            || Consultation::where('patient_id',$patientId)->where('status','In Consultation')->exists()
            || EmergencyEncounter::where('patient_id',$patientId)->whereIn('status',['active','waiting'])->exists();
    }

    private function cancelPendingWorkflow(Patient $patient, $account, $actorId)
    {
        $complaints=StudentComplaint::where('patient_id',$patient->id)->whereIn('status',self::ACTIVE_COMPLAINTS)->lockForUpdate()->get();
        foreach ($complaints as $complaint) {
            $from=$complaint->status; $complaint->update(['status'=>'Cancelled']);
            ComplaintStatusLog::create(['student_complaint_id'=>$complaint->id,'changed_by'=>$actorId,'from_status'=>$from,'to_status'=>'Cancelled','notes'=>'Account archived']);
        }
        $queues=ClinicQueue::whereIn('student_complaint_id',$complaints->pluck('id'))->whereIn('status',self::CANCELLABLE_QUEUES)->lockForUpdate()->get();
        foreach ($queues as $queue) {
            $from=$queue->status; $queue->update(['status'=>'cancelled']);
            QueueStatusLog::create(['clinic_queue_id'=>$queue->id,'changed_by'=>$actorId,'from_status'=>$from,'to_status'=>'cancelled','reason'=>'Account archived']);
        }
        Consultation::where('patient_id',$patient->id)->whereIn('status',self::CANCELLABLE_CONSULTATIONS)->lockForUpdate()->update(['status'=>'Cancelled','doctor_id'=>null]);
        ClinicNotification::where('related_patient_id',$patient->id)
            ->orWhereIn('related_complaint_id',$complaints->pluck('id'))->update(['is_read'=>true,'read_at'=>now(),'display_until'=>now()]);
    }
}
