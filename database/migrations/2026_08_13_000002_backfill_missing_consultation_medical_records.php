<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class BackfillMissingConsultationMedicalRecords extends Migration
{
    public function up()
    {
        DB::transaction(function () {
            DB::table('consultations as c')
                ->join('student_complaints as sc','sc.id','=','c.student_complaint_id')
                ->leftJoin('medical_records as mr',function($join){$join->on('mr.student_complaint_id','=','sc.id')->whereNull('mr.deleted_at');})
                ->where('c.status','Completed')->whereNull('mr.id')
                ->select('c.*','sc.chief_complaint','sc.symptoms_description','sc.triage_priority','sc.completed_at as complaint_completed_at')
                ->orderBy('c.id')->chunk(100,function($rows){
                    foreach($rows as $row){
                        $completed=\Illuminate\Support\Carbon::parse($row->completed_at ?: $row->complaint_completed_at ?: $row->updated_at);
                        $doctor=DB::table('users')->where('id',$row->doctor_id)->first();
                        $doctorName=$doctor?trim(implode(' ',array_filter([$doctor->first_name??null,$doctor->middle_name??null,$doctor->last_name??null]))):null;
                   $existingRecord = DB::table('medical_records')
		    ->where('student_complaint_id', $row->student_complaint_id)
		    ->first();

	if ($existingRecord) {

	    $recordId = $existingRecord->id;

	    // Preserve the existing clinical record.
	    // Only repair/link the fields needed by the completed consultation.
	    DB::table('medical_records')
	        ->where('id', $recordId)
	        ->update([
	            'patient_id' => $existingRecord->patient_id ?: $row->patient_id,
	            'consultation_id' => $row->id,
	            'consultation_status' => 'Completed',
	            'outcome' => $existingRecord->outcome ?: 'Completed',
	            'date_of_consultation' => $existingRecord->date_of_consultation
	                ?: $completed->toDateString(),
	            'time_of_consultation' => $existingRecord->time_of_consultation
	                ?: $completed->format('H:i:s'),
		    'deleted_at' => null,
	            'updated_at' => now(),
	        ]);

	} else {

	    $recordId = DB::table('medical_records')->insertGetId([
	        'patient_id' => $row->patient_id,
	        'student_complaint_id' => $row->student_complaint_id,
	        'consultation_id' => $row->id,
	        'record_type' => 'Consultation',
	        'source' => 'Doctor Consultation',
	        'performed_service' => $row->service_needed ?: 'Medical Consultation',
	        'date_of_consultation' => $completed->toDateString(),
	        'time_of_consultation' => $completed->format('H:i:s'),
	        'chief_complaint' => $row->chief_complaint,
	        'symptoms_description' => $row->symptoms_description,
	        'urgency_level' => ucfirst($row->triage_priority ?: 'unassigned'),
	        'consultation_status' => 'Completed',
	        'outcome' => 'Completed',
	        'diagnosis' => $row->diagnosis ?: $row->assessment,
	        'recommendation' => $row->treatment ?: $row->plan,
	        'medication_taken' => $row->prescription,
	        'findings' => $row->doctor_notes,
	        'file' => $row->attachment,
	        'attending_staff_id' => $row->doctor_id,
	        'attending_physician' => $doctorName,
	        'created_by' => $row->doctor_id,
	        'created_at' => $row->created_at,
	        'updated_at' => now(),
	    ]);
	}

	DB::table('student_complaints')
	    ->where('id', $row->student_complaint_id)
	    ->update([
	        'medical_record_id' => $recordId,
	    ]);
	                    }
                });
        });
    }

    // Clinical history created by this repair is intentionally preserved.
    public function down() {}
}
