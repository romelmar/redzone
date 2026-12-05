<?php

return [
    'enabled' => env('OPENSMS_ENABLED', false),
    'api_key' => env('OPENSMS_API_KEY'),
    'device_id' => env('OPENSMS_DEVICE_ID'),
    // SIM-based carriers can block SMS containing URLs. Keep payment links in email/statements by default.
    'include_payment_link' => env('OPENSMS_INCLUDE_PAYMENT_LINK', false),
    'scheduled_reminders' => env('OPENSMS_SCHEDULED_REMINDERS', false),
];
