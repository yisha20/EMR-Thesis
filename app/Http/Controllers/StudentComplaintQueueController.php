<?php

namespace App\Http\Controllers;

use App\ComplaintStatusLog;
use App\ClinicNotification;
use App\ClinicQueue;
use App\Consultation;
use App\CounterService;
use App\Helpers\ActivityLogger;
use App\HealthExaminationRecord;
use App\MedicalRecord;
use App\Patient;
use App\Prescription;
use App\Services\PrescriptionPdfService;
use App\Services\ClinicQueueService;
use App\Services\ClinicNotificationService;
use App\Student;
use App\StudentComplaint;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Support\DateScope;

class StudentComplaintQueueController extends Controller
{
    public function index(Request $request)
    {
        $complaints = StudentComplaint::with(['student.user', 'reviewer'])
            ->whereIn('status', ['Pending', 'Reviewed', 'Forwarded', 'In Consultation', 'Counter Resolved', 'Completed'])
            ->where(function ($query) {
                $query->whereNull('patient_id')->orWhereHas('patient', function ($patient) {
                    $patient->whereNull('deleted_at')->where('status', 'Active');
                });
            })
            ->whereHas('patientAccount.user', function ($user) {
                $user->whereNull('deleted_at')->where('status', 'Active');
            })
            ->when($request->user()->role->name === 'Doctor', function ($query) use ($request) {
                $query->whereHas('consultation', function ($consultation) use ($request) {
                    $consultation->where('doctor_id', $request->user()->id);
                });
            })
            ->when($request->filled('student_id'), function ($query) use ($request) {
                $query->where('student_id_number', 'LIKE', '%' . $request->student_id . '%');
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->status);
            })
            ->tap(function ($query) use ($request) {
                DateScope::apply($query,$request,'submitted_at',['Pending','Reviewed','Forwarded','In Consultation']);
            })
            ->latest('submitted_at')
            ->paginate(in_array((int)$request->input('per_page'),[15,25,50],true)?(int)$request->per_page:15)
            ->appends($request->query());

        if ($request->expectsJson()) {
            return response()->json(['active_ids'=>$complaints->pluck('id')->values()]);
        }

        $searchedStudent = null;
        if ($request->filled('student_id')) {
            $searchedStudent = Student::with(['user', 'complaints' => function ($query) {
                $query->latest('submitted_at');
            }])->where('student_id_number', $request->student_id)->first();
        }

        return view('student.staff.queue', compact('complaints', 'searchedStudent'));
    }

    public function show(Request $request, StudentComplaint $complaint)
    {
        if ($request->user()->role->name === 'Doctor') {
            abort_unless((int) optional($complaint->consultation)->doctor_id === (int) $request->user()->id, 403);
        }
        $complaint->load([
            'student.user', 'reviewer', 'statusLogs.changedBy', 'patient.medicalRecords',
            'medicalRecord', 'counterService.handler', 'consultation.forwarder', 'consultation.doctor', 'consultation.prescription.patient', 'consultation.prescription.doctor',
            'patientAccount.latestAssessment.medicalHistories', 'patientAccount.latestAssessment.familyHistories',
            'patientAccount.latestAssessment.medications', 'dependent.sponsor.user',
            'complaintOptions', 'patientAccount.dependents', 'patientAccount.user', 'queues.logs.actor',
        ]);
        $matchingPatients = Patient::where('id_number', $complaint->student_id_number)->get();

        $availableDoctors = User::with('doctorProfile')->where('status', 'Active')
            ->whereHas('role', function ($query) { $query->where('name', 'Doctor'); })
            ->whereHas('doctorProfile', function ($query) { $query->where('availability', 'available'); })
            ->withCount([
                'doctorConsultations as active_consultations_count' => function ($query) {
                    $query->where('status', 'In Consultation');
                },
                'doctorConsultations as waiting_consultations_count' => function ($query) {
                    $query->whereIn('status', ['Pending Consultation', 'Called']);
                },
            ])->orderBy('last_name')->get();

        return view('student.staff.show', compact('complaint', 'matchingPatients', 'availableDoctors'));
    }

    public function updateStatus(Request $request, StudentComplaint $complaint)
    {
        $data = $request->validate([
            'status' => 'required|in:Reviewed',
            'notes' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($complaint, $data, $request) {
            $complaint = StudentComplaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            abort_unless($complaint->status === 'Pending', 422, 'Only pending complaints can be reviewed.');
            $fromStatus = $complaint->status;
            $complaint->status = $data['status'];
            $complaint->reviewed_by = $complaint->reviewed_by ?: $request->user()->id;

            $this->reviewComplaint($complaint, $request);

            $complaint->save();

            ComplaintStatusLog::create([
                'student_complaint_id' => $complaint->id,
                'changed_by' => $request->user()->id,
                'from_status' => $fromStatus,
                'to_status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ]);

            ActivityLogger::log('reviewed student complaint (' . $complaint->student_name . ')');
        });

        return redirect()->back()->with('success', 'Complaint status updated.');
    }

    public function createPatientRecord(Request $request, StudentComplaint $complaint)
    {
        $patient = DB::transaction(function () use ($request, $complaint) {
            $complaint = StudentComplaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            return $this->syncPatient($complaint, $request, false);
        });

        return redirect()->route('student-complaints.show', $complaint)
            ->with('success', 'Patient record created or updated and linked to the complaint.');
    }

    public function resolveCounter(Request $request, StudentComplaint $complaint)
    {
        $data = $request->validate([
            'triage_priority' => 'required|in:low,moderate,high,urgent',
            'remedy_given' => 'required|string|max:5000',
            'quantity' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:5000',
            'outcome' => 'required|in:Resolved,Advised to return if symptoms persist,Referred for consultation',
        ], ['triage_priority.required' => 'Please assign the patient\'s triage priority before selecting the next action.']);

        abort_unless($complaint->status === 'Reviewed', 422, 'The complaint must be reviewed before counter resolution.');

        DB::transaction(function () use ($request, $complaint, $data) {
            $complaint = StudentComplaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            abort_unless($complaint->status === 'Reviewed', 422, 'The complaint has already been processed.');
            $patient = $this->syncPatient($complaint, $request, true);
            $handledAt = now();
            $complaint->forceFill(['triage_priority'=>$data['triage_priority'],'urgency_level'=>ucfirst($data['triage_priority'])])->save();

            $counterService = CounterService::create([
                'student_complaint_id' => $complaint->id,
                'patient_id' => $patient->id,
                'remedy_given' => $data['remedy_given'],
                'quantity' => $data['quantity'] ?? null,
                'notes' => $data['notes'] ?? null,
                'handled_by' => $request->user()->id,
                'outcome' => $data['outcome'],
                'handled_at' => $handledAt,
            ]);

            $record = MedicalRecord::updateOrCreate(
                ['student_complaint_id' => $complaint->id],
                [
                    'patient_id' => $patient->id,
                    'counter_service_id' => $counterService->id,
                    'consultation_id' => null,
                    'record_type' => 'Counter Remedy',
                    'source' => 'Student Intake / Counter Service',
                    'description' => $data['remedy_given'],
                    'outcome' => $data['outcome'],
                    'consultation_status' => 'Counter Resolved',
                    'date_of_consultation' => $handledAt->toDateString(),
                    'time_of_consultation' => $handledAt->format('H:i:s'),
                    'chief_complaint' => $complaint->chief_complaint,
                    'symptoms_description' => $complaint->symptoms_description,
                    'history_of_present_illness' => $complaint->symptoms_description,
                    'urgency_level' => ucfirst($complaint->triage_priority),
                    'recommendation' => $data['remedy_given'],
                    'findings' => $data['notes'] ?? null,
                    'submitted_at' => $complaint->submitted_at,
                    'reviewed_by' => $complaint->reviewed_by,
                    'reviewed_at' => $complaint->reviewed_at,
                    'attending_staff_id' => $request->user()->id,
                    'created_by' => $request->user()->id,
                    'nurse_assigned' => $request->user()->fullName(),
                ]
            );

            $fromStatus = $complaint->status;
            $complaint->update([
                'patient_id' => $patient->id,
                'medical_record_id' => $record->id,
                'status' => 'Counter Resolved',
                'completed_at' => $handledAt,
            ]);
            $this->logStatus($complaint, $request, $fromStatus, 'Counter Resolved', $data['notes'] ?? 'Resolved at clinic counter.');
            $activeQueue = ClinicQueue::where('student_complaint_id', $complaint->id)->where('queue_type', 'counter')
                ->whereIn('status', ['waiting','called','serving'])->lockForUpdate()->first();
            if ($activeQueue) {
                app(ClinicQueueService::class)->transition($activeQueue, 'completed', $request->user()->id, 'Counter service completed.');
            }
            ActivityLogger::log('completed counter remedy (' . $complaint->student_name . ')', $data['remedy_given']);
        });

        return redirect()->route('student-complaints.show', $complaint)->with('success', 'Counter remedy saved to the patient medical record.');
    }

    public function forwardConsultation(Request $request, StudentComplaint $complaint)
    {
        $data = $request->validate([
            'service_needed' => 'required|in:Checkup,Medical Consultation,Dental Consultation,Physical Examination,Laboratory Request,Other service',
            'priority' => 'required|in:Low,Moderate,High,Urgent',
            'nurse_notes' => 'nullable|string|max:5000',
            'doctor_id' => 'required|integer|exists:users,id',
        ], ['priority.required' => 'Please assign the patient\'s triage priority before selecting the next action.']);

        abort_unless($complaint->status === 'Reviewed', 422, 'The complaint must be reviewed before forwarding.');

        DB::transaction(function () use ($request, $complaint, $data) {
            $complaint = StudentComplaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            abort_unless($complaint->status === 'Reviewed', 422, 'The complaint has already been processed.');
            $patient = $this->syncPatient($complaint, $request, true);
            $forwardedAt = now();
            $doctor = User::whereKey($data['doctor_id'])->where('status', 'Active')
                ->whereHas('role', function ($query) { $query->where('name', 'Doctor'); })
                ->whereHas('doctorProfile', function ($query) { $query->where('availability', 'available'); })
                ->lockForUpdate()->first();
            if (! $doctor) {
                throw ValidationException::withMessages([
                    'doctor_id' => 'The selected doctor is no longer available. Please select another doctor.',
                ]);
            }

            $consultation = Consultation::create([
                'student_complaint_id' => $complaint->id,
                'patient_id' => $patient->id,
                'service_needed' => $data['service_needed'],
                'priority' => $data['priority'],
                'nurse_notes' => $data['nurse_notes'] ?? null,
                'forwarded_by' => $request->user()->id,
                'forwarded_at' => $forwardedAt,
                'status' => 'Pending Consultation',
                'doctor_id' => $doctor->id,
            ]);

            $record = MedicalRecord::updateOrCreate(
                ['student_complaint_id' => $complaint->id],
                [
                    'patient_id' => $patient->id,
                    'counter_service_id' => null,
                    'consultation_id' => $consultation->id,
                    'record_type' => 'Consultation',
                    'source' => 'Doctor Consultation',
                    'description' => $data['nurse_notes'] ?? $complaint->symptoms_description,
                    'outcome' => 'Pending Consultation',
                    'consultation_status' => 'Pending Consultation',
                    'performed_service' => $data['service_needed'],
                    'date_of_consultation' => $forwardedAt->toDateString(),
                    'time_of_consultation' => $forwardedAt->format('H:i:s'),
                    'chief_complaint' => $complaint->chief_complaint,
                    'symptoms_description' => $complaint->symptoms_description,
                    'history_of_present_illness' => $complaint->symptoms_description,
                    'urgency_level' => $data['priority'],
                    'submitted_at' => $complaint->submitted_at,
                    'reviewed_by' => $complaint->reviewed_by,
                    'reviewed_at' => $complaint->reviewed_at,
                    'attending_staff_id' => $request->user()->id,
                    'created_by' => $request->user()->id,
                    'nurse_assigned' => $request->user()->fullName(),
                ]
            );

            $fromStatus = $complaint->status;
            $complaint->update([
                'patient_id' => $patient->id,
                'medical_record_id' => $record->id,
                'status' => 'Forwarded',
                'triage_priority' => strtolower($data['priority']),
            ]);
            app(ClinicQueueService::class)->enqueue($complaint, 'consultation', $data['priority'], $request->user()->id, $consultation->id, $doctor->id);
            $this->logStatus($complaint, $request, $fromStatus, 'Forwarded', $data['nurse_notes'] ?? 'Forwarded to doctor consultation queue.');
            ActivityLogger::log('forwarded complaint to consultation (' . $complaint->student_name . ')', $data['service_needed']);
        });

        return redirect()->route('student-complaints.show', $complaint)->with('success', 'Complaint forwarded to the doctor consultation queue.');
    }

    public function startConsultation(Request $request, StudentComplaint $complaint)
    {
        DB::transaction(function () use ($request, $complaint) {
            $consultation = Consultation::where('student_complaint_id', $complaint->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $consultation->doctor_id === (int) $request->user()->id, 403, 'This consultation is assigned to another doctor.');
            abort_unless(in_array($consultation->status, ['Pending Consultation', 'Called'], true), 422, 'This consultation cannot be started.');
            $startedAt = now();
            $fromStatus = $complaint->status;
            $consultation->update(['status' => 'In Consultation', 'started_at' => $startedAt, 'doctor_id' => $request->user()->id]);
            optional($request->user()->doctorProfile)->update(['availability' => 'busy']);
            $complaint->update(['status' => 'In Consultation', 'consultation_started_at' => $startedAt]);
            $complaint->medicalRecord()->update([
                'consultation_status' => 'In Consultation',
                'outcome' => 'In Consultation',
                'attending_staff_id' => $request->user()->id,
                'attending_physician' => $request->user()->fullName(),
            ]);
            $activeQueue = ClinicQueue::where('student_complaint_id',$complaint->id)->where('queue_type','consultation')
                ->whereIn('status',['waiting','called'])->lockForUpdate()->first();
            if ($activeQueue) {
                app(ClinicQueueService::class)->transition($activeQueue,'serving',$request->user()->id,'Doctor started consultation.');
            }
            $this->logStatus($complaint, $request, $fromStatus, 'In Consultation', 'Doctor started consultation.');
            ActivityLogger::log('started consultation (' . $complaint->student_name . ')');
        });

        return redirect()->back()->with('success', 'Consultation started.');
    }

    public function reassignConsultation(Request $request, Consultation $consultation)
    {
        $data = $request->validate([
            'doctor_id' => 'required|integer|exists:users,id',
            'reason' => 'required|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $consultation, $data) {
            $consultation = Consultation::whereKey($consultation->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($consultation->status, ['Pending Consultation', 'Called'], true), 422);
            $doctor = User::whereKey($data['doctor_id'])->where('status', 'Active')
                ->whereHas('role', function ($query) { $query->where('name', 'Doctor'); })
                ->whereHas('doctorProfile', function ($query) { $query->where('availability', 'available'); })
                ->lockForUpdate()->first();
            if (! $doctor) {
                throw ValidationException::withMessages(['doctor_id' => 'Select a currently available doctor.']);
            }
            $oldDoctorId = $consultation->doctor_id;
            $consultation->update(['doctor_id' => $doctor->id]);
            ClinicQueue::where('consultation_id', $consultation->id)
                ->whereIn('status', ['waiting', 'called'])->update(['assigned_doctor_id' => $doctor->id]);
            $context = [
                'consultation_id' => $consultation->id,
                'complaint_id' => $consultation->student_complaint_id,
                'patient_id' => $consultation->patient_id,
                'action_url' => route('student-complaints.show', $consultation->complaint),
            ];
            $notifier = app(ClinicNotificationService::class);
            $notifier->sendToUser($oldDoctorId, 'consultation_reassigned', 'Consultation Reassigned',
                'A waiting consultation was reassigned. Reason: '.$data['reason'], $context, 'old-'.$doctor->id);
            $notifier->sendToUser($doctor->id, 'consultation_reassigned', 'Consultation Assigned',
                'A waiting consultation was assigned to you.', $context, 'new-'.$oldDoctorId);
            ActivityLogger::log('changed doctor assignment', 'Reason: '.$data['reason']);
        });

        return redirect()->back()->with('success', 'Consultation reassigned.');
    }

    public function completeConsultation(Request $request, StudentComplaint $complaint, PrescriptionPdfService $pdfService)
    {
        $data = $request->validate([
            'subjective' => 'required|string|max:10000',
            'objective' => 'required|string|max:10000',
            'assessment' => 'required|string|max:10000',
            'plan' => 'required|string|max:10000',
            'prescription' => 'nullable|string|max:5000',
            'prescription_type' => 'nullable|in:Medication,Laboratory Request,Other',
            'medications' => 'nullable|array|max:20',
            'medications.*.medication' => 'nullable|string|max:255',
            'medications.*.dosage' => 'nullable|string|max:255',
            'medications.*.frequency' => 'nullable|string|max:255',
            'medications.*.duration' => 'nullable|string|max:255',
            'medications.*.instruction' => 'nullable|string|max:1000',
            'doctor_notes' => 'nullable|string|max:5000',
            'follow_up_date' => 'nullable|date|after_or_equal:today',
            'attachment' => 'nullable|file|max:5120|mimes:jpg,jpeg,png,pdf,doc,docx',
        ]);

        $medications = collect($data['medications'] ?? [])->map(function ($medication) {
            return collect(['medication', 'dosage', 'frequency', 'duration', 'instruction'])
                ->mapWithKeys(function ($field) use ($medication) { return [$field => trim((string) ($medication[$field] ?? ''))]; })
                ->all();
        })->filter(function ($medication) {
            return collect($medication)->filter()->isNotEmpty();
        })->values()->all();

        if (($data['prescription_type'] ?? null) === 'Medication' && empty($medications)) {
            throw ValidationException::withMessages(['medications' => 'Add at least one medication before completing the consultation.']);
        }

        foreach ($medications as $index => $medication) {
            if ($medication['medication'] === '') {
                throw ValidationException::withMessages(["medications.$index.medication" => 'Medication name is required.']);
            }
        }

        $attachment = null;
        if ($request->hasFile('attachment') && $request->file('attachment')->isValid()) {
            $attachment = Storage::disk('local')->putFile('clinical-records', new File($request->file('attachment')));
            abort_unless($attachment, 503, 'The attachment could not be saved.');
        }

        $prescription = DB::transaction(function () use ($request, $complaint, $data, $attachment, $medications, $pdfService) {
            $consultation = Consultation::where('student_complaint_id', $complaint->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $consultation->doctor_id === (int) $request->user()->id, 403);
            abort_unless($consultation->status === 'In Consultation', 422, 'Start the consultation before completing it.');
            $completedAt = now();
            $consultation->update([
                'status' => 'Completed',
                'completed_at' => $completedAt,
                'doctor_id' => $request->user()->id,
                'subjective' => $data['subjective'],
                'objective' => $data['objective'],
                'assessment' => $data['assessment'],
                'plan' => $data['plan'],
                'diagnosis' => $data['assessment'],
                'treatment' => $data['plan'],
                'prescription' => $this->prescriptionSummary($data['prescription_type'] ?? null, $medications, $data['prescription'] ?? null),
                'doctor_notes' => $data['doctor_notes'] ?? null,
                'follow_up_date' => $data['follow_up_date'] ?? null,
                'attachment' => $attachment ?: $consultation->attachment,
            ]);
            $complaint->update([
                'status' => 'Completed',
                'completed_at' => $completedAt,
                'diagnosis' => $data['assessment'],
                'treatment' => $data['plan'],
                'prescription' => $this->prescriptionSummary($data['prescription_type'] ?? null, $medications, $data['prescription'] ?? null),
            ]);
            $record = MedicalRecord::updateOrCreate(['student_complaint_id'=>$complaint->id], [
                'patient_id'=>$consultation->patient_id,
                'consultation_id'=>$consultation->id,
                'record_type'=>'Consultation','source'=>'Doctor Consultation',
                'performed_service'=>$consultation->service_needed ?: 'Medical Consultation',
                'date_of_consultation'=>$completedAt->toDateString(),'time_of_consultation'=>$completedAt->format('H:i:s'),
                'chief_complaint'=>$complaint->chief_complaint,'symptoms_description'=>$complaint->symptoms_description,
                'urgency_level'=>ucfirst($complaint->triage_priority ?: 'unassigned'),
                'consultation_status' => 'Completed',
                'outcome' => 'Completed',
                'diagnosis' => $data['assessment'],
                'recommendation' => $data['plan'],
                'medication_taken' => $this->prescriptionSummary($data['prescription_type'] ?? null, $medications, $data['prescription'] ?? null),
                'findings' => $data['doctor_notes'] ?? null,
                'file' => $attachment ?: optional($complaint->medicalRecord)->file,
                'attending_staff_id' => $request->user()->id,
                'attending_physician' => $request->user()->fullName(),
            ]);
            if ((int)$complaint->medical_record_id !== (int)$record->id) $complaint->update(['medical_record_id'=>$record->id]);
            $this->logStatus($complaint, $request, 'In Consultation', 'Completed', $data['doctor_notes'] ?? 'Doctor completed consultation.');
            $activeQueue = ClinicQueue::where('student_complaint_id', $complaint->id)->where('queue_type', 'consultation')
                ->whereIn('status', ['waiting','called','serving'])->lockForUpdate()->first();
            if ($activeQueue) {
                app(ClinicQueueService::class)->transition($activeQueue, 'completed', $request->user()->id, 'Doctor consultation completed.');
            }
            ActivityLogger::log('SOAP record saved for ' . $complaint->student_name);
            ActivityLogger::log('completed consultation for ' . $complaint->student_name);
            $hasOtherActive = Consultation::where('doctor_id', $request->user()->id)
                ->where('status', 'In Consultation')->where('id', '<>', $consultation->id)->exists();
            if (! $hasOtherActive && optional($request->user()->doctorProfile)->availability === 'busy') {
                $request->user()->doctorProfile->update(['availability' => 'available']);
            }

            app(ClinicNotificationService::class)->sendToRoles(['Nurse','Staff'],'consultation_completed',
                'Consultation Completed','Consultation queue service has been completed. You may now call the next student.',
                ['complaint_id'=>$complaint->id,'consultation_id'=>$consultation->id,
                    'patient_id'=>$consultation->patient_id,'action_url'=>route('student-complaints.show',$complaint)]);

            if (empty($data['prescription_type'])) {
                return null;
            }

            $profile = $request->user()->doctorProfile;
            $prescription = Prescription::create([
                'consultation_id' => $consultation->id,
                'patient_id' => $consultation->patient_id,
                'doctor_id' => $request->user()->id,
                'prescription_number' => 'RX-' . $completedAt->format('Y') . '-' . str_pad($consultation->id, 6, '0', STR_PAD_LEFT),
                'prescription_type' => $data['prescription_type'],
                'medications' => $medications ?: null,
                'follow_up_date' => $data['follow_up_date'] ?? null,
                'issuing_doctor_name' => $request->user()->fullName(),
                'issuing_doctor_specialty' => optional($profile)->specialty,
                'issuing_doctor_prc_number' => optional($profile)->prc_number ?: $request->user()->license_number,
                'issuing_doctor_ptr_number' => optional($profile)->ptr_number,
                'issuing_doctor_title' => optional($profile)->professional_title ?: 'Attending Physician',
                'signature_version' => optional($profile)->signature_status === 'verified' ? optional($profile)->signature_version : null,
                'template_snapshot' => [
                    'clinic_designation' => optional($profile)->clinic_designation,
                    'clinic_address' => optional($profile)->clinic_address,
                    'footer' => optional($profile)->prescription_footer,
                    'signature_status' => optional($profile)->signature_status ?: 'not_uploaded',
                ],
            ]);

            $pdfService->generate($prescription);
            MedicalRecord::create([
                'patient_id' => $consultation->patient_id,
                'consultation_id' => $consultation->id,
                'prescription_id' => $prescription->id,
                'record_type' => 'Prescription',
                'source' => 'Doctor Consultation',
                'description' => $prescription->summary,
                'outcome' => 'Issued',
                'consultation_status' => 'Completed',
                'date_of_consultation' => $completedAt->toDateString(),
                'time_of_consultation' => $completedAt->format('H:i:s'),
                'chief_complaint' => $complaint->chief_complaint,
                'diagnosis' => $data['assessment'],
                'medication_taken' => $prescription->summary,
                'recommendation' => $data['plan'],
                'attending_staff_id' => $request->user()->id,
                'attending_physician' => $request->user()->fullName(),
                'created_by' => $request->user()->id,
            ]);
            ActivityLogger::log('generated prescription for ' . $complaint->student_name, $prescription->prescription_number);

            return $prescription;
        });

        if ($prescription && $request->boolean('print_after')) {
            return redirect()->route('student-complaints.show', $complaint)
                ->with('success', 'Consultation completed and prescription generated.')
                ->with('open_prescription_id', $prescription->id)
                ->with('print_prescription_id', $prescription->id);
        }

        if ($prescription) {
            return redirect()->route('student-complaints.show', $complaint)
                ->with('success', 'Consultation completed and prescription generated.')
                ->with('open_prescription_id', $prescription->id);
        }

        return redirect()->route('student-complaints.show', $complaint)->with('success', 'Consultation completed and medical record updated.');
    }

    private function prescriptionSummary($type, array $medications, $legacyPrescription = null)
    {
        if (!empty($medications)) {
            return collect($medications)->map(function ($medication) {
                return trim($medication['medication'] . ' ' . $medication['dosage']);
            })->implode(', ');
        }

        return $legacyPrescription ?: $type;
    }

    private function logStatus(StudentComplaint $complaint, Request $request, $from, $to, $notes = null)
    {
        ComplaintStatusLog::create([
            'student_complaint_id' => $complaint->id,
            'changed_by' => $request->user()->id,
            'from_status' => $from,
            'to_status' => $to,
            'notes' => $notes,
        ]);
    }

    private function reviewComplaint(StudentComplaint $complaint, Request $request)
    {
        $this->syncPatient($complaint, $request, true);
    }

    private function syncPatient(StudentComplaint $complaint, Request $request, $markReviewed)
    {
        $student = $complaint->student()->with('user')->firstOrFail();
        $user = $student->user;
        $processedAt = now();
        $patientData = [
            'id_number' => $student->student_id_number,
            'first_name' => $student->first_name ?: $user->first_name,
            'middle_name' => $student->middle_name ?: $user->middle_name,
            'last_name' => $student->last_name ?: $user->last_name,
            'email' => $student->email ?: $user->email,
            'gender' => $student->gender ?: $user->gender,
            'birthdate' => $student->birth_date ?: $user->birthdate,
            'age' => $student->age !== null ? $student->age : $user->age,
            'civil_status' => $student->civil_status ?: $user->civil_status,
            'home_address' => $student->home_address ?: $user->home_address,
            'present_address' => $student->present_address ?: $user->present_address,
            'college_department' => $student->college_department,
            'phone_number' => $student->contact_number ?: $user->phone_number,
            'type' => 'Student',
        ];

        $patient = Patient::withTrashed()
            ->where('id_number', $student->student_id_number)
            ->lockForUpdate()
            ->first();

        if ($patient) {
            if ($patient->trashed()) {
                $patient->restore();
            }

            $updates = [
                'status' => 'Active',
                'updated_by' => $request->user()->id,
            ];

            foreach ($patientData as $field => $value) {
                if (($patient->{$field} === null || $patient->{$field} === '') && $value !== null && $value !== '') {
                    $updates[$field] = $value;
                }
            }

            if ($markReviewed) {
                $updates['last_reviewed_at'] = $processedAt;
            }

            $patient->update($updates);
            ActivityLogger::log('linked complaint to existing patient (' . $complaint->student_name . ')');
        } else {
            $patient = Patient::create(array_merge($patientData, [
                'status' => 'Active',
                'added_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
                'date_registered' => $processedAt,
                'last_reviewed_at' => $markReviewed ? $processedAt : null,
            ]));
            ActivityLogger::log('Created patient record from student intake: ' . $student->full_name);
        }

        $healthRecord = HealthExaminationRecord::firstOrCreate(
            ['patient_id' => $patient->id],
            [
                'past_medical_history' => [
                    'pastmedical_history' => [],
                    'last_menstrual_period' => '',
                    'menstrual_pattern' => '',
                ],
                'family_history' => ['family_history' => []],
                'social_history' => [
                    'is_smoking' => '',
                    'packs_smoked' => '',
                    'is_drinking_beer' => '',
                    'drinking_frequency' => '',
                    'is_taking_medication' => '',
                    'medications' => [],
                    'allergies' => [],
                    'exercise' => '',
                    'diet' => '',
                ],
                'phyiscal_examination' => [],
                'vital_signs' => [
                    'temperature' => '',
                    'pulse_rate' => '',
                    'respiratory_rate' => '',
                    'blood_pressure' => '',
                    'weight' => '',
                ],
                'assessment' => [
                    'physically_fit' => '',
                    'physically_fit_description' => '',
                    'date_examined' => '',
                    'by' => '',
                    'license_no' => '',
                ],
                'nursing_interventions' => ['nursing_interventions' => []],
                'added_by' => $request->user()->id,
            ]
        );
        $this->normalizeHealthRecordStructure($healthRecord);

        $complaint->patient_id = $patient->id;
        if ($markReviewed) {
            $complaint->reviewed_at = $processedAt;
        }
        $complaint->save();

        return $patient;
    }

    private function normalizeHealthRecordStructure(HealthExaminationRecord $record)
    {
        $pastMedicalHistory = array_merge([
            'pastmedical_history' => [],
            'last_menstrual_period' => '',
            'menstrual_pattern' => '',
        ], $this->normalizeStructuredValue($record->past_medical_history));
        $familyHistory = array_merge([
            'family_history' => [],
        ], $this->normalizeStructuredValue($record->family_history));
        $socialHistory = array_merge([
            'is_smoking' => '',
            'packs_smoked' => '',
            'is_drinking_beer' => '',
            'drinking_frequency' => '',
            'is_taking_medication' => '',
            'medications' => [],
            'allergies' => [],
            'exercise' => '',
            'diet' => '',
        ], $this->normalizeStructuredValue($record->social_history));
        $nursingInterventions = $this->normalizeStructuredValue($record->nursing_interventions);

        $pastMedicalHistory['pastmedical_history'] = $this->normalizeListValue($pastMedicalHistory['pastmedical_history'] ?? []);
        $familyHistory['family_history'] = $this->normalizeListValue($familyHistory['family_history'] ?? []);
        $socialHistory['medications'] = $this->normalizeListValue($socialHistory['medications'] ?? []);
        $socialHistory['allergies'] = $this->normalizeListValue($socialHistory['allergies'] ?? []);
        $nursingInterventions['nursing_interventions'] = $this->normalizeListValue(
            $nursingInterventions['nursing_interventions'] ?? []
        );

        $record->update([
            'past_medical_history' => $pastMedicalHistory,
            'family_history' => $familyHistory,
            'social_history' => $socialHistory,
            'phyiscal_examination' => $this->normalizeStructuredValue($record->phyiscal_examination),
            'vital_signs' => array_merge([
                'temperature' => '',
                'pulse_rate' => '',
                'respiratory_rate' => '',
                'blood_pressure' => '',
                'weight' => '',
            ], $this->normalizeStructuredValue($record->vital_signs)),
            'assessment' => array_merge([
                'physically_fit' => '',
                'physically_fit_description' => '',
                'date_examined' => '',
                'by' => '',
                'license_no' => '',
            ], $this->normalizeStructuredValue($record->assessment)),
            'nursing_interventions' => $nursingInterventions,
        ]);
    }

    private function normalizeStructuredValue($value)
    {
        if ($value instanceof \Illuminate\Support\Collection) {
            return $value->toArray();
        }

        if (is_array($value)) {
            return $value;
        }

        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return is_array($decoded) ? $decoded : [$decoded];
            }

            return strpos($value, ',') !== false
                ? array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'))
                : [$value];
        }

        return [$value];
    }

    private function normalizeListValue($value)
    {
        return array_values($this->normalizeStructuredValue($value));
    }

    public function linkRecord(Request $request, StudentComplaint $complaint)
    {
        $data = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'medical_record_id' => 'nullable|exists:medical_records,id',
        ]);

        $account = $complaint->patientAccount ?: optional(optional($complaint->student)->user)->patientAccount;
        $patient = Patient::findOrFail($data['patient_id']);
        $expectedPatientId = $complaint->dependent_id
            ? optional(optional($complaint->dependent)->patientAccount)->patient_id
            : optional($account)->patient_id;
        $legacyMatch = !$account && !$complaint->dependent_id && $complaint->student_id_number
            && $patient->id_number === $complaint->student_id_number;
        abort_unless(($expectedPatientId && (int) $expectedPatientId === (int) $patient->id) || $legacyMatch,
            422, 'Reconcile this complaint with the verified patient profile before linking a record.');

        if (!empty($data['medical_record_id'])) {
            $belongsToPatient = MedicalRecord::where('id', $data['medical_record_id'])
                ->where('patient_id', $data['patient_id'])
                ->exists();
            abort_unless($belongsToPatient, 422, 'The selected medical record does not belong to this patient.');
        }

        $complaint->update([
            'patient_id' => $data['patient_id'],
            'medical_record_id' => $data['medical_record_id'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Patient or medical record linked successfully.');
    }

    public function updateClinicalNotes(Request $request, StudentComplaint $complaint)
    {
        $data = $request->validate([
            'diagnosis' => 'required|string|max:5000',
            'treatment' => 'nullable|string|max:5000',
            'prescription' => 'nullable|string|max:5000',
        ]);

        DB::transaction(function () use ($request, $complaint, $data) {
            $consultation = $complaint->consultation()->lockForUpdate()->first();
            $complaint = StudentComplaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            $isDoctor = $request->user()->role->name === 'Doctor';
            if ($isDoctor) {
                abort_unless($consultation && (int) $consultation->doctor_id === (int) $request->user()->id, 403);
            }

            $record = $complaint->medicalRecord()->lockForUpdate()->first();
            if ($record) {
                abort_unless($complaint->patient_id && (int) $record->patient_id === (int) $complaint->patient_id
                    && (!$consultation || (int) $record->patient_id === (int) $consultation->patient_id),
                    422, 'Reconcile the linked patient before updating the clinical notes.');
                $record->update([
                    'diagnosis' => $data['diagnosis'],
                    'recommendation' => $data['treatment'] ?? null,
                    'medication_taken' => $data['prescription'] ?? null,
                    'attending_physician' => $isDoctor ? $request->user()->fullName() : $record->attending_physician,
                ]);
            }

            $complaint->update($data);
            ActivityLogger::log('updated clinical notes for complaint #' . $complaint->id);
        });

        return redirect()->back()->with('success', 'Clinical notes saved.');
    }
}
