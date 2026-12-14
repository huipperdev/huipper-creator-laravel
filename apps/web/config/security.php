<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Staff Admin Security & Brute-Force Protection (PRD Section 07 & 25)
    |--------------------------------------------------------------------------
    */
    'require_staff_mfa' => filter_var(env('REQUIRE_STAFF_MFA', true), FILTER_VALIDATE_BOOLEAN),
    'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
    'login_lockout_seconds' => (int) env('LOGIN_LOCKOUT_SECONDS', 900),
];
