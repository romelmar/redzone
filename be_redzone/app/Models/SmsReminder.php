<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsReminder extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['phone', 'message', 'request_key'];
    protected $casts = ['phone' => 'encrypted', 'message' => 'encrypted', 'sent_at' => 'datetime', 'delivered_at' => 'datetime'];

    public function subscription() { return $this->belongsTo(Subscription::class); }
}
