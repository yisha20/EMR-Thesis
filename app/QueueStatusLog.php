<?php
namespace App;
use Illuminate\Database\Eloquent\Model;
class QueueStatusLog extends Model
{
    protected $guarded = [];

    public function actor()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
