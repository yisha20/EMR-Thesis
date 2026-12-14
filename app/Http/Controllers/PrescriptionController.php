<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogger;
use App\MedicalCertificate;
use App\PatientAccount;
use App\Patient;
use App\Prescription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PrescriptionController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->query('type');
        $documentType = in_array($type, ['certificates', 'legacy'], true) ? $type : 'prescriptions';
        if ($documentType === 'certificates') {
            $account = $request->user()->patientAccount;
            $documents = MedicalCertificate::with('doctor')->where('status', 'issued')
                ->whereIn('patient_id', PatientAccount::whereIn('id', $account ? $account->accessibleAccountIds() : [])
                    ->whereNotNull('patient_id')->select('patient_id'))
                ->latest('issued_at')->paginate(10)->appends(['type' => $documentType]);

            return view('student.prescriptions', compact('documents', 'documentType'));
        }

        $student = $request->user()->student()->firstOrFail();
        $patient = Patient::where('id_number', $student->student_id_number)->first();
        $documents = Prescription::with(['patient', 'doctor', 'consultation'])
            ->when($patient, function ($query) use ($patient) { $query->where('patient_id', $patient->id); })
            ->when(!$patient, function ($query) { $query->whereRaw('1 = 0'); })
            ->when($documentType === 'legacy', function ($query) {
                $query->where('prescription_type', 'Medical Certificate');
            }, function ($query) {
                $query->where(function ($prescriptions) {
                    $prescriptions->whereNull('prescription_type')->orWhere('prescription_type', '<>', 'Medical Certificate');
                });
            })->latest()->paginate(10)->appends(['type' => $documentType]);

        return view('student.prescriptions', compact('documents', 'documentType'));
    }

    public function show(Request $request, Prescription $prescription)
    {
        $this->authorizeAccess($request, $prescription);
        $prescription->load(['patient', 'doctor', 'consultation.complaint']);

        return view('prescriptions.show', ['prescription' => $prescription, 'autoPrint' => false]);
    }

    public function print(Request $request, Prescription $prescription)
    {
        $this->authorizeAccess($request, $prescription);
        $this->authorizeExport($request);
        $prescription->load(['patient', 'doctor', 'consultation.complaint']);
        ActivityLogger::log('printed prescription for ' . $prescription->patient->first_name . ' ' . $prescription->patient->last_name);

        return view('prescriptions.show', ['prescription' => $prescription, 'autoPrint' => true]);
    }

    public function pdf(Request $request, Prescription $prescription)
    {
        $this->authorizeAccess($request, $prescription);
        $this->authorizeExport($request);
        abort_unless($prescription->pdf_path && Storage::disk('local')->exists($prescription->pdf_path), 404);

        return response()->file(Storage::disk('local')->path($prescription->pdf_path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $prescription->prescription_number . '.pdf"',
        ]);
    }

    public function download(Request $request, Prescription $prescription)
    {
        $this->authorizeAccess($request, $prescription);
        $this->authorizeExport($request);
        abort_unless($prescription->pdf_path && Storage::disk('local')->exists($prescription->pdf_path), 404);
        ActivityLogger::log('downloaded prescription', $prescription->prescription_number);

        return response()->download(Storage::disk('local')->path($prescription->pdf_path), $prescription->prescription_number . '.pdf');
    }

    private function authorizeAccess(Request $request, Prescription $prescription)
    {
        $prescription->loadMissing('patient');
        $roleName = optional($request->user()->role)->name;
        if (in_array($roleName, ['Student', 'Patient'], true)) {
            $student = $request->user()->student;
            abort_unless($student && $prescription->patient && $prescription->patient->id_number === $student->student_id_number, 403);
            return;
        }

        abort_unless(in_array($roleName, ['Administrator', 'Doctor', 'Nurse', 'Staff'], true), 403);
        if ($roleName === 'Doctor') {
            abort_unless((int) $prescription->doctor_id === (int) $request->user()->id, 403);
        }
    }

    private function authorizeExport(Request $request)
    {
        // Ownership/role access is enforced before export. Patient portal users may
        // export only prescriptions already proven to belong to their patient record.
    }
}
