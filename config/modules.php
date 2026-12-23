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

    // Module test (F5, POST /api/modules/{n}/test): words per test (failed ones first, then random) and how long
    // a started test accepts answers. Its state lives in the cache; only the result goes to module_progress.
    'test_size' => 30,
    'test_ttl_hours' => 24,

    // Spoken review (F4, POST /api/words/{word}/speak-review). Only the target word is graded.
    'speak_review' => [
        'daily_ai' => (int) env('W2W_SPEAK_REVIEW_DAILY_AI', 40),            // AI meaning checks per learner per day
        'global_daily_ai' => (int) env('W2W_SPEAK_REVIEW_GLOBAL_DAILY_AI', 800), // all learners together
        'weak_pronunciation' => (int) env('W2W_SPEAK_REVIEW_WEAK_PRON', 70),   // word score below this = hard + tip
        'max_answer_chars' => 400,
    ],

    // «Mira y dilo» (GET /api/look): pictures per round, and from which reaction time a known word counts as slow
    // (it comes back sooner). accept_score: the word counts as said from this pronunciation score. Practice only: it never changes FSRS.
    'look' => ['round' => 10, 'slow_ms' => 3000, 'accept_score' => 60],
    // Path stage 3 (GET /api/sentences): clips per round and from which reaction a right sentence counts as slow.
    'sentences' => ['round' => 10, 'slow_ms' => 4000],
];
