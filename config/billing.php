<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Health Package Entry
    |--------------------------------------------------------------------------
    |
    | `default_doctor_code`: the doctor (`sh_doctors.code`) the Health Package Entry form fills in as the referral
    | when it opens; the cashier may change it. Left empty, or naming no active doctor, the form starts without one.
    |
    */

    'health_package' => [
        'default_doctor_code' => env('BILLING_HEALTH_PACKAGE_DOCTOR_CODE'),
    ],

];
