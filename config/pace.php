<?php

/*
| Adaptive pace (docs/plan-modulos.md, phase F6). Once a week `pace:weekly` may move each learner's daily_new
| up or down. Only for learners with modules on (W2W_MODULES) and automatic pace on (users.daily_new_auto).
*/
return [
    // daily_new always stays inside these limits (also the range a learner may pick in Ajustes when modules are on).
    'min' => 5,
    'max' => 40,

    // How much one weekly change moves daily_new.
    'step' => 5,

    // Days of review_logs looked at (the complete days before today).
    'window_days' => 7,

    // A word counts as «new or young» while it was introduced at most this many days ago.
    'young_days' => 30,

    // Grades that count as a success (hard = remembered, with effort).
    'success_grades' => ['hard', 'good', 'easy'],

    // Fewer reviews of new or young words than this in the window → not enough data, no change.
    'min_reviews' => 20,

    // Up: success rate at or above this (0-1) AND studied on at least `up_min_days` days of the window.
    'up_accuracy' => 0.90,
    'up_min_days' => 5,

    // Down: success rate below this (0-1) OR more due reviews waiting than `backlog_max`.
    'down_accuracy' => 0.70,
    'backlog_max' => 50,

    // Never two weekly changes closer than this (a second run in the same week does nothing).
    'min_days_between' => 6,
];
