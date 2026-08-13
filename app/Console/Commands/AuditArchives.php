<?php

namespace App\Console\Commands;

use App\Services\ArchiveWorkflowService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditArchives extends Command
{
    protected $signature = 'clinic:audit-archives {--fix : Synchronize archive state after reviewing this dry run}';
    protected $description = 'Report non-destructive user, patient, and active-workflow archive mismatches';

    public function handle(ArchiveWorkflowService $archives)
    {
        $counts=$this->counts();
        $this->table(['Check','Count'], collect($counts)->map(fn($count,$label)=>[$label,$count])->values());
        if (! $this->option('fix')) { $this->comment('Dry run only. No records were modified. Review results, then run php artisan clinic:audit-archives --fix if approved.'); return 0; }

        DB::transaction(function () use ($archives) {
            $actorId=auth()->id();
            $ids=DB::table('users as u')->join('patient_accounts as a','a.user_id','=','u.id')->join('patients as p','p.id','=','a.patient_id')
                ->whereNotNull('u.deleted_at')->whereNull('p.deleted_at')->pluck('u.id');
            foreach ($ids as $id) $archives->archiveUser($id, $actorId);
            $ids=DB::table('users as u')->join('patient_accounts as a','a.user_id','=','u.id')->join('patients as p','p.id','=','a.patient_id')
                ->whereNull('u.deleted_at')->whereNotNull('p.deleted_at')->pluck('u.id');
            foreach ($ids as $id) $archives->restoreUser($id, $actorId);
        });
        $this->info('Archive synchronization repaired without deleting clinical history.');
        return 0;
    }

    private function counts()
    {
        $archivedUsersActivePatients=DB::table('users as u')->join('patient_accounts as a','a.user_id','=','u.id')->join('patients as p','p.id','=','a.patient_id')->whereNotNull('u.deleted_at')->whereNull('p.deleted_at')->count();
        $activeUsersArchivedPatients=DB::table('users as u')->join('patient_accounts as a','a.user_id','=','u.id')->join('patients as p','p.id','=','a.patient_id')->whereNull('u.deleted_at')->whereNotNull('p.deleted_at')->count();
        $base=function($table,$patientColumn='patient_id'){return DB::table('patients as p')->join($table.' as x','x.'.$patientColumn,'=','p.id')->whereNotNull('p.deleted_at');};
        return ['Archived Users with Active Patients'=>$archivedUsersActivePatients,'Active Users with Archived Patients'=>$activeUsersArchivedPatients,
            'Archived Patients with Active Complaints'=>$base('student_complaints')->whereIn('x.status',ArchiveWorkflowService::ACTIVE_COMPLAINTS)->count(),
            'Archived Patients with Active Queues'=>DB::table('patients as p')->join('student_complaints as c','c.patient_id','=','p.id')->join('clinic_queues as q','q.student_complaint_id','=','c.id')->whereNotNull('p.deleted_at')->whereIn('q.status',ArchiveWorkflowService::ACTIVE_QUEUES)->count(),
            'Archived Patients with Pending Consultations'=>$base('consultations')->whereIn('x.status',ArchiveWorkflowService::CANCELLABLE_CONSULTATIONS)->count()];
    }
}
