<?php

return [
    // Tests that are not about MFA switch this off (MFA_ENFORCE=false); production default is on.
    'enforce' => env('MFA_ENFORCE', true),
    'issuer' => 'BizLedger',
    'max_failures' => 5,
    'lock_minutes' => 15,
    'privileged_roles' => ['owner', 'accountant'],
];
