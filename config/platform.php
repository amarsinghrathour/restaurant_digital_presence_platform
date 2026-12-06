<?php

return [
    'mfa_required' => filter_var(env('PLATFORM_MFA_REQUIRED', false), FILTER_VALIDATE_BOOL),
];
