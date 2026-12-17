<?php

/*
| Weekly coach (docs/plan-modulos.md, F7). Behind W2W_MODULES: with modules off for a learner nothing here runs.
| Almost everything is free rules over review_logs; the AI only writes the short tip, with two daily caps
| counted in daily_counters (per learner and for the whole app, user_id = 0).
*/
return [
    // Days of review_logs the report looks at (ending today, in vocab.timezone).
    'days' => 7,

    // Word ids to practise in each report.
    'exercises' => 5,

    // How many words each list of the report keeps (most failed, weak pronunciation).
    'top_words' => 5,

    // A word whose average pronunciation score (review_logs.word_score, 0-100) is below this is «weak».
    'weak_score' => 70,

    'ai' => [
        // COACH_AI=false → always the fixed Spanish template (no AI at all).
        'enabled' => (bool) env('COACH_AI', true),
        // daily_counters.name for the coach tip.
        'counter' => 'coach_ai',
        // AI tips per learner and day (the command runs once a week, so 1 is plenty).
        'per_user_daily' => 1,
        // AI tips per day for the whole app. Over it → template.
        'global_daily' => (int) env('COACH_AI_GLOBAL_DAILY', 100),
        // Longest tip kept from the AI (characters). Longer or empty → template.
        'max_chars' => 400,
    ],
];
