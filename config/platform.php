<?php

return [
    'mfa_required' => filter_var(env('PLATFORM_MFA_REQUIRED', true), FILTER_VALIDATE_BOOL),
];
