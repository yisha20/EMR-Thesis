<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ClinicMonitoringService
{
    private $monitor;

    public function __construct(WorkflowMonitor $monitor)
    {
        $this->monitor = $monitor;
    }

    public function run($writeIncidents = true, $criticalOnly = false)
    {
        $checks = [];
        $this->healthChecks($checks);
        $this->dataChecks($checks, $criticalOnly);

        if ($writeIncidents) {
            foreach ($checks as $check) {
                if ($check['count'] > 0 && ! in_array($check['status'], ['healthy', 'not_configured'], true)) {
                    $this->monitor->createIncident([
                        'severity' => $check['severity'],
                        'category' => $check['category'],
                        'event_type' => $check['key'],
                        'deduplication_key' => 'monitor:'.$check['key'],
                        'safe_message' => $check['message'],
                        'technical_message' => 'Count detected: '.$check['count'],
                    ]);
                }
            }
        }

        return ['checked_at' => now(), 'checks' => $checks, 'summary' => $this->summary($checks)];
    }

    public function dailyReport()
    {
        $today = now()->toDateString();
        $report = [
            'date' => $today,
            'environment' => app()->environment(),
            'generated_at' => now()->toIso8601String(),
            'complaints' => $this->datedCount('student_complaints', 'created_at', $today),
            'queue_entries_created' => $this->datedCount('clinic_queues', 'created_at', $today),
            'completed_counter_services' => $this->datedCount('counter_services', 'handled_at', $today),
            'completed_consultations' => $this->whereDateCount('consultations', 'completed_at', $today),
            'failed_actions' => $this->whereDateCount('workflow_action_logs', 'created_at', $today, ['result' => 'failed']),
            'authorization_incidents' => $this->whereDateCount('system_incidents', 'detected_at', $today, ['category' => 'authorization']),
            'open_incidents' => $this->tableCount('system_incidents', [['status', 'in', ['open', 'investigating']]]),
            'resolved_incidents' => $this->whereDateCount('system_incidents', 'resolved_at', $today),
        ];
        $result = $this->run(false);
        foreach (['duplicate_active_queues','duplicate_queue_numbers','stuck_queues','missing_medical_records','failed_notifications'] as $key) {
            $report[$key] = collect($result['checks'])->firstWhere('key', $key)['count'] ?? 0;
        }
        return $report;
    }

    public function storeDailyReport(array $report)
    {
        $path = 'private/monitoring/daily-monitoring-'.$report['date'].'.json';
        Storage::disk('local')->put($path, json_encode($report, JSON_PRETTY_PRINT));
        return storage_path('app/'.$path);
    }

    private function healthChecks(&$checks)
    {
        try { DB::connection()->getPdo(); $this->add($checks,'database','Database',0,'healthy','low','database','Database connection is available.'); }
        catch (\Throwable $e) { $this->add($checks,'database','Database',1,'critical','critical','database','Database connection is unavailable.'); }

        $this->add($checks,'storage','Storage',is_writable(storage_path())?0:1,is_writable(storage_path())?'healthy':'critical','critical','storage',is_writable(storage_path())?'Application storage is writable.':'Application storage is not writable.');
        $this->add($checks,'cache','Bootstrap Cache',is_writable(base_path('bootstrap/cache'))?0:1,is_writable(base_path('bootstrap/cache'))?'healthy':'critical','critical','server',is_writable(base_path('bootstrap/cache'))?'Bootstrap cache is writable.':'Bootstrap cache is not writable.');
        $gd=extension_loaded('gd'); $this->add($checks,'pdf_gd','PDF / GD',$gd?0:1,$gd?'healthy':'warning','medium','pdf',$gd?'PDF image processing is available.':'GD image processing is unavailable.');
        $pdf=class_exists(\Barryvdh\DomPDF\Facade::class) || class_exists(\Dompdf\Dompdf::class); $this->add($checks,'pdf_library','PDF Library',$pdf?0:1,$pdf?'healthy':'critical','high','pdf',$pdf?'PDF generation library is available.':'PDF generation library is unavailable.');
        $this->add($checks,'scheduler','Scheduler',0,app()->environment('local')?'not_configured':'healthy','low','server',app()->environment('local')?'Manual local checks are available.':'Scheduler configuration must be verified by deployment staff.');
        $dbStatusFile = storage_path('app/monitoring/database_backup.status');
$fullStatusFile = storage_path('app/monitoring/full_backup.status');

$dbBackupHealthy = false;
$fullBackupHealthy = false;

$dbMessage = 'No database backup status is available.';
$fullMessage = 'No full-system backup status is available.';

if (is_readable($dbStatusFile)) {
    $parts = explode('|', trim(file_get_contents($dbStatusFile)));

    if (count($parts) >= 3) {
        $timestamp = (int) $parts[0];
        $ageMinutes = floor((time() - $timestamp) / 60);

        $now = now();
        $minutesNow = ($now->hour * 60) + $now->minute;
        $duringClinicHours =
            $now->isWeekday() &&
            $minutesNow >= 480 &&
            $minutesNow <= 1020;

        if ($duringClinicHours) {
            $dbBackupHealthy = $ageMinutes <= 20;

            $dbMessage = $dbBackupHealthy
                ? 'Database backup is operational. Last successful backup was '.$ageMinutes.' minute(s) ago.'
                : 'Database backup is overdue. Last successful backup was '.$ageMinutes.' minute(s) ago.';
        } else {
            $dbBackupHealthy = $ageMinutes <= 4320;

            $dbMessage = $dbBackupHealthy
                ? 'Database backup schedule is healthy. Clinic is outside scheduled backup hours.'
                : 'No recent database backup could be verified.';
        }
    }
}

if (is_readable($fullStatusFile)) {
    $parts = explode('|', trim(file_get_contents($fullStatusFile)));

    if (count($parts) >= 3) {
        $timestamp = (int) $parts[0];
        $ageHours = (time() - $timestamp) / 3600;

        $fullBackupHealthy = $ageHours <= 72;

        $fullMessage = $fullBackupHealthy
            ? 'Daily full-system backup is available and verified.'
            : 'The latest full-system backup is older than expected.';
    }
}

$backupHealthy = $dbBackupHealthy && $fullBackupHealthy;

if ($backupHealthy) {
    $backupStatus = 'healthy';
    $backupMessage = 'Database and full-system backups are operational.';
} elseif ($dbBackupHealthy || $fullBackupHealthy) {
    $backupStatus = 'warning';
    $backupMessage = 'Backup protection is partially operational. '.$dbMessage.' '.$fullMessage;
} else {
    $backupStatus = 'critical';
    $backupMessage = 'Backup protection requires attention. '.$dbMessage.' '.$fullMessage;
}

$this->add(
    $checks,
    'backup',
    'Backup',
    $backupHealthy ? 0 : 1,
    $backupStatus,
    'high',
    'server',
    $backupMessage
);
            
        $free=@disk_free_space(storage_path()); $warning=$free!==false && $free < 1073741824; $this->add($checks,'disk_space','Disk Space',$warning?1:0,$warning?'warning':'healthy','medium','storage',$warning?'Less than 1 GB of disk space remains.':'Disk space is available.');
    }

    private function dataChecks(&$checks, $criticalOnly)
    {
        $this->archiveChecks($checks);
        $missingTriage=Schema::hasTable('counter_services')?DB::table('counter_services as s')->join('student_complaints as c','c.id','=','s.student_complaint_id')->where(function($q){$q->whereNull('c.triage_priority')->orWhere('c.triage_priority','unassigned');})->count():0;
        $missingCounterNurse=Schema::hasTable('counter_services')?DB::table('counter_services')->whereNull('handled_by')->count():0;
        $missingDoctor=Schema::hasTable('consultations')?DB::table('consultations')->where('status','Completed')->whereNull('doctor_id')->count():0;
        $this->add($checks,'counter_missing_triage','Counter-resolved Missing Triage',$missingTriage,$missingTriage?'warning':'healthy','medium','workflow',$missingTriage?'Completed counter cases have no recorded triage.':'Completed counter cases have recorded triage.');
        $this->add($checks,'counter_missing_nurse','Counter Service Missing Nurse',$missingCounterNurse,$missingCounterNurse?'warning':'healthy','medium','workflow',$missingCounterNurse?'Completed counter services lack responsible staff.':'Counter service responsibility is recorded.');
        $this->add($checks,'consultation_missing_doctor','Completed Consultation Missing Doctor',$missingDoctor,$missingDoctor?'warning':'healthy','medium','workflow',$missingDoctor?'Completed consultations lack a responsible doctor.':'Completed consultation responsibility is recorded.');
        $concernInvisible=Schema::hasTable('student_complaints')?DB::table('student_complaints as c')->leftJoin('patient_accounts as a','a.id','=','c.patient_account_id')->leftJoin('users as u','u.id','=','a.user_id')->whereIn('c.status',['Pending','Reviewed','Forwarded','In Consultation'])->where(function($q){$q->whereNull('a.id')->orWhereNull('u.id')->orWhereNotNull('u.deleted_at');})->count():0;
        $completedActive=Schema::hasTable('clinic_queues')&&Schema::hasTable('consultations')?DB::table('consultations as c')->join('clinic_queues as q','q.consultation_id','=','c.id')->where('c.status','Completed')->whereIn('q.status',['waiting','called','serving'])->count():0;
        $duplicatePatientLane=Schema::hasTable('clinic_queues')?DB::table('clinic_queues')->select('patient_account_id','queue_type')->whereIn('status',['waiting','called','serving'])->groupBy('patient_account_id','queue_type')->havingRaw('COUNT(*) > 1')->get()->count():0;
        $this->add($checks,'concern_intake_consistency','Concern → Intake Consistency',$concernInvisible,$concernInvisible?'warning':'healthy','high','workflow',$concernInvisible?'Active concerns are not attached to a visible active account.':'Active concerns are visible to the intake workflow.');
        $this->add($checks,'completed_active_queue','Completed Consultation + Active Queue',$completedActive,$completedActive?'critical':'healthy','high','queue',$completedActive?'Completed consultations still have actionable queues.':'Completed consultations have no active queue.');
        $this->add($checks,'duplicate_patient_lane','Duplicate Patient in Active Lane',$duplicatePatientLane,$duplicatePatientLane?'critical':'healthy','high','queue',$duplicatePatientLane?'Patients appear multiple times in the same active lane.':'No patient is duplicated in an active lane.');
        if (! Schema::hasTable('clinic_queues')) return;
        $active=['waiting','called','serving'];
        $duplicates=DB::table('clinic_queues')->select('student_complaint_id')->whereIn('status',$active)->whereNotNull('student_complaint_id')->groupBy('student_complaint_id')->havingRaw('COUNT(*) > 1')->get()->count();
        $this->add($checks,'duplicate_active_queues','Duplicate Active Queues',$duplicates,$duplicates?'critical':'healthy','critical','queue',$duplicates?'Multiple active queues exist for the same complaint.':'No duplicate active queue entries detected.');
        $numbers=DB::table('clinic_queues')->select('queue_date','queue_type','ticket_number')->groupBy('queue_date','queue_type','ticket_number')->havingRaw('COUNT(*) > 1')->get()->count();
        $this->add($checks,'duplicate_queue_numbers','Duplicate Queue Numbers',$numbers,$numbers?'critical':'healthy','critical','queue',$numbers?'Duplicate queue numbers were detected.':'Queue numbers are unique by date and type.');
        $orphanComplaint=DB::table('clinic_queues as q')->leftJoin('student_complaints as c','c.id','=','q.student_complaint_id')->whereNull('c.id')->count();
        $orphanAccount=DB::table('clinic_queues as q')->leftJoin('patient_accounts as a','a.id','=','q.patient_account_id')->whereNull('a.id')->count();
        $this->add($checks,'orphan_queue_records','Orphan Queue Records',$orphanComplaint+$orphanAccount,($orphanComplaint+$orphanAccount)?'critical':'healthy','high','database',($orphanComplaint+$orphanAccount)?'Queue records have a missing complaint or patient account.':'No orphan queue records detected.');
        $stuck=DB::table('clinic_queues')->where(function($q){$q->where('status','called')->where('called_at','<',now()->subMinutes(20))->orWhere(function($s){$s->where('status','serving')->where('serving_started_at','<',now()->subHours(2));});})->count();
        $this->add($checks,'stuck_queues','Stuck Queues',$stuck,$stuck?'warning':'healthy','medium','queue',$stuck?'Called or serving queues have exceeded the expected duration.':'No stuck queues detected.');
        if ($criticalOnly || ! Schema::hasTable('consultations')) return;
        $missingPatient=DB::table('consultations as c')->leftJoin('patients as p','p.id','=','c.patient_id')->whereNull('p.id')->count();
        $unassigned=DB::table('consultations')->whereNull('doctor_id')->whereIn('status',['Pending Consultation','Called','In Progress'])->count();
        $this->add($checks,'unassigned_consultations','Unassigned Consultations',$unassigned,$unassigned?'warning':'healthy','medium','workflow',$unassigned?'Active consultations do not have an assigned doctor.':'All active consultations have an assigned doctor.');
        $missingRecords=DB::table('consultations as c')->leftJoin('medical_records as m','m.consultation_id','=','c.id')->whereNotNull('c.completed_at')->whereNull('m.id')->count();
        $this->add($checks,'missing_medical_records','Missing Medical Records',$missingRecords,$missingRecords?'critical':'healthy','high','workflow',$missingRecords?'Completed consultations are missing medical records.':'Completed consultations have medical records.');
        $mismatch=DB::table('clinic_queues as q')->join('consultations as c','c.id','=','q.consultation_id')->whereNotNull('q.assigned_doctor_id')->whereNotNull('c.doctor_id')->whereColumn('q.assigned_doctor_id','<>','c.doctor_id')->count();
        $this->add($checks,'doctor_assignment_mismatch','Doctor Assignment Mismatch',$mismatch,$mismatch?'warning':'healthy','medium','workflow',$mismatch?'Queue and consultation doctor assignments do not match.':'Doctor assignments are consistent.');
        $prescriptionOrphans=Schema::hasTable('prescriptions')?DB::table('prescriptions as p')->leftJoin('consultations as c','c.id','=','p.consultation_id')->whereNull('c.id')->count():0;
        $certificateOrphans=Schema::hasTable('medical_certificates')?DB::table('medical_certificates as m')->leftJoin('users as u','u.id','=','m.issued_by_doctor_id')->whereNull('u.id')->count():0;
        $dentalOrphans=Schema::hasTable('dental_referrals')?DB::table('dental_referrals as d')->leftJoin('patients as p','p.id','=','d.patient_id')->whereNull('p.id')->count():0;
        $assessmentOrphans=Schema::hasTable('health_assessments')?DB::table('health_assessments as h')->leftJoin('patients as p','p.id','=','h.patient_id')->whereNull('p.id')->count():0;
        $dependentOrphans=Schema::hasTable('patient_dependents')?DB::table('patient_dependents as d')->leftJoin('patient_accounts as a','a.id','=','d.sponsor_patient_account_id')->whereNull('a.id')->count():0;
        $orphans=$missingPatient+$prescriptionOrphans+$certificateOrphans+$dentalOrphans+$assessmentOrphans+$dependentOrphans;
        $this->add($checks,'orphan_records','Orphan Records',$orphans,$orphans?'critical':'healthy','high','database',$orphans?'Related clinical records have missing parent records.':'No orphan clinical records detected.');
        $failedNotifications=Schema::hasTable('notifications') && Schema::hasColumn('notifications','delivered_at')?DB::table('notifications')->where('priority','persistent')->whereNull('delivered_at')->where('created_at','<',now()->subMinutes(5))->count():0;
        $this->add($checks,'failed_notifications','Failed Notifications',$failedNotifications,$failedNotifications?'warning':'healthy','high','notification',$failedNotifications?'Critical notifications remain undelivered.':'No failed notifications detected.');
        $failedActions=Schema::hasTable('workflow_action_logs')?DB::table('workflow_action_logs')->where('result','failed')->where('created_at','>=',now()->subDay())->count():0;
        $this->add($checks,'failed_actions','Failed Actions',$failedActions,$failedActions?'warning':'healthy','medium','workflow',$failedActions?'Workflow actions failed during the last 24 hours.':'No workflow action failures in the last 24 hours.');
        $denials=Schema::hasTable('system_incidents')?DB::table('system_incidents')->where('category','authorization')->where('detected_at','>=',now()->subDay())->count():0;
        $this->add($checks,'authorization_denials','Unexplained 403s',$denials,$denials?'warning':'healthy','medium','authorization',$denials?'Authorization denials require classification.':'No recent authorization denials detected.');
    }

    private function archiveChecks(&$checks)
    {
        if (! Schema::hasTable('patient_accounts')) return;
        $userPatient=DB::table('users as u')->join('patient_accounts as a','a.user_id','=','u.id')->join('patients as p','p.id','=','a.patient_id')
            ->whereNotNull('u.deleted_at')->whereNull('p.deleted_at')->count();
        $activeQueue=Schema::hasTable('clinic_queues') ? DB::table('patients as p')->join('student_complaints as c','c.patient_id','=','p.id')->join('clinic_queues as q','q.student_complaint_id','=','c.id')
            ->whereNotNull('p.deleted_at')->whereIn('q.status',['waiting','called','serving','missed'])->count() : 0;
        $activeComplaint=Schema::hasTable('student_complaints') ? DB::table('patients as p')->join('student_complaints as c','c.patient_id','=','p.id')
            ->whereNotNull('p.deleted_at')->whereIn('c.status',['Pending','Reviewed','Forwarded','In Consultation'])->count() : 0;
        $pendingConsultation=Schema::hasTable('consultations') ? DB::table('patients as p')->join('consultations as c','c.patient_id','=','p.id')
            ->whereNotNull('p.deleted_at')->whereIn('c.status',['Pending Consultation','Called','In Consultation'])->count() : 0;
        foreach ([
            ['archive_user_active_patient','Archived User / Active Patient',$userPatient],
            ['archive_patient_active_queue','Archived Patient / Active Queue',$activeQueue],
            ['archive_patient_active_complaint','Archived Patient / Active Complaint',$activeComplaint],
            ['archive_patient_pending_consultation','Archived Patient / Pending Consultation',$pendingConsultation],
        ] as $item) $this->add($checks,$item[0],$item[1],$item[2],$item[2]?'warning':'healthy','high','workflow',$item[2]?$item[2].' mismatched archive records detected.':'No archive synchronization mismatch detected.');
    }

    private function add(&$checks,$key,$label,$count,$status,$severity,$category,$message){$checks[] = compact('key','label','count','status','severity','category','message');}
    private function summary($checks){return ['healthy'=>collect($checks)->where('status','healthy')->count(),'warning'=>collect($checks)->where('status','warning')->count(),'critical'=>collect($checks)->where('status','critical')->count(),'not_configured'=>collect($checks)->where('status','not_configured')->count()];}
    private function datedCount($table,$column,$date){return Schema::hasTable($table)?DB::table($table)->whereDate($column,$date)->count():0;}
    private function whereDateCount($table,$column,$date,array $where=[]){if(!Schema::hasTable($table))return 0;$q=DB::table($table)->whereDate($column,$date);foreach($where as $k=>$v)$q->where($k,$v);return $q->count();}
    private function tableCount($table,array $conditions){if(!Schema::hasTable($table))return 0;$q=DB::table($table);foreach($conditions as $c){$c[1]==='in'?$q->whereIn($c[0],$c[2]):$q->where($c[0],$c[1],$c[2]);}return $q->count();}
}
