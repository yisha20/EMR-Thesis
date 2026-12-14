<?php

namespace App\Http\Controllers;

use App\MedicalRecord;
use App\Consultation;
use App\Models\ActivityLog;
use App\Patient;
use App\Service;
use App\StudentComplaint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\ClinicQueue;
use App\Services\ClinicQueueService;
use App\EmergencyEncounter;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $roleName = $request->user()->role->name;
        $today = today();
        $totalPatients = Patient::count();
        $pendingComplaints = $this->activeComplaints()->where('status', 'Pending')->count();
        $consultationsToday = MedicalRecord::whereDate('date_of_consultation', $today)->count();
        $activeServices = Service::where('status', 'Active')->count();
        $reviewedComplaints = $this->activeComplaints()->where('status', 'Reviewed')->count();
        $patientsToday = Patient::where(function ($query) use ($today) {
            $query->whereDate('date_registered', $today)
                ->orWhere(function ($query) use ($today) {
                    $query->whereNull('date_registered')->whereDate('created_at', $today);
                });
        })->count();

        $pendingConsultations = MedicalRecord::where('consultation_status', 'Pending Consultation')->count();
        $inConsultation = MedicalRecord::where('consultation_status', 'In Consultation')->count();
        $completedToday = MedicalRecord::where('consultation_status', 'Completed')
            ->whereDate('updated_at', $today)
            ->count();

        if ($roleName === 'Doctor') {
            $pendingConsultations = Consultation::where('doctor_id', $request->user()->id)
                ->whereHas('patient', fn($q) => $q->whereNull('deleted_at')->where('status','Active'))
                ->whereIn('status', ['Pending Consultation', 'Called'])->count();
            $inConsultation = Consultation::where('doctor_id', $request->user()->id)
                ->whereHas('patient', fn($q) => $q->whereNull('deleted_at')->where('status','Active'))
                ->where('status', 'In Consultation')->count();
            $completedToday = Consultation::where('doctor_id', $request->user()->id)
                ->where('status', 'Completed')->whereDate('completed_at', $today)->count();
        }

        $recentActivityLogs = ActivityLog::latest()->with('user')
            ->when($roleName !== 'Administrator', function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            })->take(5)->get();
        $recentConsultations = MedicalRecord::with('patient')
            ->where(function ($query) {
                $query->whereNull('record_type')->orWhere('record_type', 'Consultation');
            })
            ->orderBy('date_of_consultation', 'desc')
            ->when($roleName === 'Doctor', function ($query) use ($request) {
                $query->whereHas('consultation', function ($consultation) use ($request) {
                    $consultation->where('doctor_id', $request->user()->id);
                });
            })
            ->orderBy('time_of_consultation', 'desc')
            ->take(5)
            ->get();

        $kpis = $this->kpisForRole($roleName, [
            'totalPatients' => $totalPatients,
            'pendingComplaints' => $pendingComplaints,
            'consultationsToday' => $consultationsToday,
            'activeServices' => $activeServices,
            'reviewedComplaints' => $reviewedComplaints,
            'patientsToday' => $patientsToday,
            'pendingConsultations' => $pendingConsultations,
            'inConsultation' => $inConsultation,
            'completedToday' => $completedToday,
        ]);

        $analytics = $this->analyticsForRole($roleName, $request);
        $nextConsultation = null;
        if (in_array($roleName, ['Nurse', 'Staff'], true)) {
            $nextConsultation = Consultation::with(['complaint', 'patient'])
                ->whereHas('patient', fn($q) => $q->whereNull('deleted_at')->where('status','Active'))
                ->where('status', 'Pending Consultation')
                ->orderByRaw("CASE priority WHEN 'High' THEN 1 WHEN 'Moderate' THEN 2 ELSE 3 END")
                ->orderBy('forwarded_at')
                ->first();
        }
        $queueEntries=collect(); $nextQueue=null; $nextCounterQueue=null; $nextConsultationQueue=null; $queuePolicy='alternating';
        $emergencyEncounters=collect();
        if (in_array($roleName,['Administrator','Nurse','Staff','Doctor'],true)) {
            $emergencyEncounters=EmergencyEncounter::with(['patient','doctor'])->whereIn('status',['active','waiting'])
                ->whereHas('patient', fn($q) => $q->whereNull('deleted_at')->where('status','Active'))
                ->when($roleName==='Doctor',function($q)use($request){$q->where('assigned_doctor_id',$request->user()->id);})
                ->orderByRaw("CASE triage_priority WHEN 'emergency' THEN 1 WHEN 'high' THEN 2 WHEN 'moderate' THEN 3 ELSE 4 END")->orderBy('arrival_at')->get();
            $queueEntries=ClinicQueue::with(['complaint.student.user','account.user','consultation.forwarder','doctor'])
                ->forActivePatient()->where('queue_date',$today)->whereIn('status',['waiting','called','serving','missed'])
                ->when($roleName==='Doctor',function($query) use ($request) {
                    $query->where('queue_type','consultation')
                        ->where('assigned_doctor_id', $request->user()->id)
                        ->whereHas('consultation', function ($consultation) use ($request) {
                            $consultation->where('doctor_id', $request->user()->id);
                        });
                })
                ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'moderate' THEN 3 WHEN 'low' THEN 4 ELSE 5 END")
                ->orderBy('created_at')->get();
            $nextQueue=$roleName === 'Doctor'
                ? $queueEntries->where('status', 'waiting')->first()
                : app(ClinicQueueService::class)->nextCandidate($today->toDateString());
            if ($roleName !== 'Doctor') {
                $nextCounterQueue=app(ClinicQueueService::class)->nextCandidate($today->toDateString(),'counter');
                $nextConsultationQueue=app(ClinicQueueService::class)->nextCandidate($today->toDateString(),'consultation');
            }
            $queuePolicy=DB::table('clinic_queue_dispatch_states')->where('queue_date',$today)->value('policy') ?: 'alternating';
        }

        return view('dashboard', compact(
            'roleName',
            'kpis',
            'analytics',
            'recentActivityLogs',
            'recentConsultations',
            'nextConsultation','queueEntries','nextQueue','nextCounterQueue','nextConsultationQueue','queuePolicy','emergencyEncounters'
        ));
    }

    private function activeComplaints()
    {
        return StudentComplaint::query()
            ->where(function ($query) {
                $query->whereNull('patient_id')->orWhereHas('patient', fn($q) => $q->whereNull('deleted_at')->where('status','Active'));
            })
            ->whereHas('patientAccount.user', fn($q) => $q->whereNull('deleted_at')->where('status','Active'));
    }

    private function kpisForRole($roleName, array $counts)
    {
        if ($roleName === 'Doctor') {
            return [
                ['label' => 'Pending Consultations', 'value' => $counts['pendingConsultations'], 'icon' => 'fa-clock-o', 'tone' => 'amber'],
                ['label' => 'In Consultation', 'value' => $counts['inConsultation'], 'icon' => 'fa-stethoscope', 'tone' => 'blue'],
                ['label' => 'Completed Today', 'value' => $counts['completedToday'], 'icon' => 'fa-check-circle-o', 'tone' => 'green'],
                ['label' => 'Total Patients', 'value' => $counts['totalPatients'], 'icon' => 'fa-users', 'tone' => 'teal'],
            ];
        }

        if (in_array($roleName, ['Nurse', 'Staff'], true)) {
            return [
                ['label' => 'Pending Complaints', 'value' => $counts['pendingComplaints'], 'icon' => 'fa-inbox', 'tone' => 'amber'],
                ['label' => 'Reviewed Complaints', 'value' => $counts['reviewedComplaints'], 'icon' => 'fa-check-square-o', 'tone' => 'teal'],
                ['label' => 'Consultations Today', 'value' => $counts['consultationsToday'], 'icon' => 'fa-stethoscope', 'tone' => 'green'],
                ['label' => 'Patients Today', 'value' => $counts['patientsToday'], 'icon' => 'fa-user-plus', 'tone' => 'blue'],
            ];
        }

        return [
            ['label' => 'Total Patients', 'value' => $counts['totalPatients'], 'icon' => 'fa-users', 'tone' => 'blue'],
            ['label' => 'Pending Complaints', 'value' => $counts['pendingComplaints'], 'icon' => 'fa-inbox', 'tone' => 'amber'],
            ['label' => 'Consultations Today', 'value' => $counts['consultationsToday'], 'icon' => 'fa-stethoscope', 'tone' => 'green'],
            ['label' => 'Active Services', 'value' => $counts['activeServices'], 'icon' => 'fa-medkit', 'tone' => 'teal'],
        ];
    }

    private function analyticsForRole($roleName, Request $request)
    {
        if ($roleName === 'Doctor') {
            $startDate = today()->subDays(6);
            $counts = MedicalRecord::selectRaw('date_of_consultation, COUNT(*) as total')
                ->whereHas('consultation', function ($consultation) use ($request) {
                    $consultation->where('doctor_id', $request->user()->id);
                })
                ->whereBetween('date_of_consultation', [$startDate, today()])
                ->groupBy('date_of_consultation')
                ->pluck('total', 'date_of_consultation');

            $days = collect(range(0, 6))->map(function ($offset) use ($startDate, $counts) {
                $date = $startDate->copy()->addDays($offset);

                return [
                    'label' => $date->format('D'),
                    'date' => $date->format('M j'),
                    'value' => (int) ($counts[$date->format('Y-m-d')] ?? 0),
                ];
            });

            return [
                'type' => 'line',
                'title' => 'Daily Consultation Trend',
                'subtitle' => 'Last 7 days',
                'items' => $days,
            ];
        }

        if (in_array($roleName, ['Nurse', 'Staff'], true)) {
            $statuses = ['Pending', 'Reviewed', 'In Consultation', 'Completed'];
            $counts = StudentComplaint::select('status', DB::raw('COUNT(*) as total'))
                ->whereIn('status', $statuses)
                ->groupBy('status')
                ->pluck('total', 'status');

            return [
                'type' => 'donut',
                'title' => 'Complaint Status Summary',
                'subtitle' => 'Current complaint distribution',
                'items' => collect($statuses)->map(function ($status) use ($counts) {
                    return ['label' => $status, 'value' => (int) ($counts[$status] ?? 0)];
                }),
            ];
        }

        $services = MedicalRecord::selectRaw("COALESCE(NULLIF(performed_service, ''), 'Unspecified') as label, COUNT(*) as total")
            ->groupBy('label')
            ->orderByDesc('total')
            ->take(5)
            ->get()
            ->map(function ($service) {
                return ['label' => $service->label, 'value' => (int) $service->total];
            });

        return [
            'type' => 'bar',
            'title' => 'Consultations by Service',
            'subtitle' => 'Top services by consultation volume',
            'items' => $services,
        ];
    }
}
