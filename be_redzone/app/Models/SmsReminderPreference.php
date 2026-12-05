<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsReminderPreference extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['phone', 'consent_note'];
    protected $casts = ['enabled' => 'boolean', 'phone' => 'encrypted', 'consent_note' => 'encrypted'];
}
