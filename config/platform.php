<?php

return [
    'mfa_required' => filter_var(env('PLATFORM_MFA_REQUIRED', false), FILTER_VALIDATE_BOOL),
    'public_registration_enabled' => filter_var(env('PLATFORM_PUBLIC_REGISTRATION_ENABLED', false), FILTER_VALIDATE_BOOL),
];
