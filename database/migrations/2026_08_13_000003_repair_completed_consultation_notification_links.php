<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class RepairCompletedConsultationNotificationLinks extends Migration
{
    public function up()
    {
        DB::table('notifications')->where('notification_type','consultation_completed')
            ->orderBy('id')->chunk(100,function($notifications){
                foreach($notifications as $notification){
                    $role=DB::table('users')->join('roles','roles.id','=','users.role_id')
                        ->where('users.id',$notification->user_id)->value('roles.name');
                    $url=in_array($role,['Nurse','Staff','Administrator'],true) && $notification->related_complaint_id
                        ? route('student-complaints.show',$notification->related_complaint_id)
                        : route('student.medical-history');
                    DB::table('notifications')->where('id',$notification->id)->update(['action_url'=>$url,'updated_at'=>now()]);
                }
            });
    }

    public function down() {}
}
