<?php
namespace App\Console\Commands;
use Illuminate\Console\Command; use Illuminate\Support\Facades\DB;
class AuditTriage extends Command {protected $signature='clinic:audit-triage';protected $description='Report completed counter cases whose nurse triage was not recorded';public function handle(){$count=DB::table('counter_services as s')->join('student_complaints as c','c.id','=','s.student_complaint_id')->where(function($q){$q->whereNull('c.triage_priority')->orWhere('c.triage_priority','unassigned');})->count();$this->line('Counter-resolved cases with missing triage: '.$count);$this->comment('Dry run only. No medical priority was assigned.');return 0;}}
