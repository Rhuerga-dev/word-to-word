<?php

/*
| Modules of 100 words (docs/plan-modulos.md).
| W2W_MODULES: off (nobody sees modules, the app works as before) | testers (only MODULE_TESTERS) | on (everyone).
*/
return [
    'mode' => in_array($m = strtolower((string) env('W2W_MODULES', 'off')), ['off', 'testers', 'on'], true) ? $m : 'off',

    // Accounts (ids) that see modules when mode = testers. Fixed list: MODULE_TESTERS=1,2
    'testers' => array_values(array_filter(array_map('intval', explode(',', (string) env('MODULE_TESTERS', ''))))),

    // Words per module (by frequency). Changing it does NOT renumber modules already assigned.
    'size' => 100,

    // % of a module's words a learner must have introduced (carry-over) or get right (test) to pass it.
    'pass' => 80,

    // Carry-over: daily_new equal to this (the old default) becomes `new_daily` with automatic pace.
    'old_daily_default' => 10,
    'new_daily' => 20,
];
