<?php

return [
    // A correction that moves a line by more than this (minor units; KES 100,000.00) needs the owner's approval.
    'correction_threshold_minor' => (int) env('CORRECTION_APPROVAL_THRESHOLD_MINOR', 10000000),
];
