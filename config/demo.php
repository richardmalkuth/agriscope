<?php

return [
    'initial_passwords' => [
        'sysadmin' => env('PUBLIC_DEMO_SYSADMIN_PASSWORD'),
        'admin01' => env('PUBLIC_DEMO_ADMIN_PASSWORD'),
        'manager01' => env('PUBLIC_DEMO_MANAGER_PASSWORD'),
        'customer01' => env('PUBLIC_DEMO_CUSTOMER_PASSWORD'),
    ],
    'completion_photo_uploads' => env('COMPLETION_PHOTO_UPLOADS_ENABLED', false),
];
