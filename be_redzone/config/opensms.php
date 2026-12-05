<?php

return [
    'enabled' => env('OPENSMS_ENABLED', false),
    'api_key' => env('OPENSMS_API_KEY'),
    'device_id' => env('OPENSMS_DEVICE_ID'),
    'scheduled_reminders' => env('OPENSMS_SCHEDULED_REMINDERS', false),
];
