<?php

/*
| The 0-100 path (docs/plan-camino.md, docs/contrato-camino.md). Shown only where modules are on (config/modules.php).
| Titles, topics and texts are Spanish source strings; their English is in lang/en.json.
*/
return [
    /*
    | The ten stages. practice = what the main step and the test use (null = no content yet, «Próximamente»).
    | topic / talk_en = what the short chat with Brainy is about (for the learner / for the prompt).
    | talk_words = words a turn needs to count: at stage 1 «Coffee» is already an answer; «I'm tired» has two.
    */
    'stages' => [
        1 => ['to' => 10, 'level' => 'A1', 'title' => 'Sonidos y primeras palabras', 'example' => 'coffee, dog, house', 'practice' => 'images',
            'topic' => 'Las cosas que tienes en casa', 'talk_en' => 'things the student has at home (answers of one or two words are fine)', 'talk_words' => 1],
        2 => ['to' => 20, 'level' => 'A1', 'title' => 'Decir qué es y cómo está', 'example' => 'This is my car. I am tired.', 'practice' => 'sentences',
            'topic' => 'Quién eres y cómo estás hoy', 'talk_en' => 'who the student is and how they feel today (I am…, this is my…)', 'talk_words' => 2],
        3 => ['to' => 30, 'level' => 'A1', 'title' => 'Contar qué está pasando', 'example' => 'The dog is running.', 'practice' => 'sentences',
            'topic' => 'Qué está pasando a tu alrededor', 'talk_en' => 'what is happening around the student right now (he is …ing)', 'talk_words' => 2],
        4 => ['to' => 40, 'level' => 'A1', 'title' => 'Tu día a día', 'example' => 'I work in Miami.', 'practice' => 'sentences',
            'topic' => 'Un día normal en tu vida', 'talk_en' => "a normal day in the student's life, in simple present (I work…, she drinks…)", 'talk_words' => 2],
        5 => ['to' => 50, 'level' => 'A2', 'title' => 'Hacer preguntas', 'example' => 'Where do you live?', 'practice' => null,
            'topic' => 'Pregúntale cosas a Brainy', 'talk_en' => 'let the student ask you simple questions about yourself', 'talk_words' => 2],
        6 => ['to' => 60, 'level' => 'A2', 'title' => 'Contar lo que pasó', 'example' => 'I went to the store.', 'practice' => null,
            'topic' => 'Lo que hiciste ayer', 'talk_en' => 'what the student did yesterday', 'talk_words' => 2],
        7 => ['to' => 70, 'level' => 'A2', 'title' => 'Hablar de planes', 'example' => 'I am going to call you.', 'practice' => null,
            'topic' => 'Tus planes para el fin de semana', 'talk_en' => "the student's plans for the weekend", 'talk_words' => 2],
        8 => ['to' => 80, 'level' => 'B1', 'title' => 'Explicar y opinar', 'example' => 'I think so because…', 'practice' => null,
            'topic' => 'Algo que te gusta y por qué', 'talk_en' => 'something the student likes and why', 'talk_words' => 2],
        9 => ['to' => 90, 'level' => 'B1', 'title' => 'Resolver cosas de verdad', 'example' => 'I need to change my appointment.', 'practice' => null,
            'topic' => 'Una llamada que tienes que hacer', 'talk_en' => 'a role play of a simple phone call', 'talk_words' => 2],
        10 => ['to' => 100, 'level' => 'B1', 'title' => 'Conversar sin guion', 'example' => 'So, what do you think?', 'practice' => null,
            'topic' => 'Lo que tú quieras', 'talk_en' => 'anything the student wants to talk about', 'talk_words' => 2],
    ],

    // Right at least once to open the test: this many words (stage 1), or this share of the stage's sentences.
    'goal_words' => 40,
    'goal_sentences' => 0.8,

    // How many items of a round come from stages already passed.
    'review_items' => 2,

    // A daily step is done with this share of a round answered (different items), so a silent one does not block it.
    'step_share' => 0.8,

    // Student turns of the short chat: for today's step, and in the stage before passing it.
    'talk_turns' => 4,

    // «Lo que fallaste»: items whose last answer was not right, in the last days, and how many per day.
    'mistake_days' => 14,
    'mistake_items' => 5,

    'test' => ['size' => 10, 'right' => 8, 'reaction_ms' => 2000, 'ttl_minutes' => 60],

    // Suggestions: rules over the learner's own numbers. Below `min_answers` nothing is said.
    'suggest' => [
        'refused_days' => 7,
        'window_days' => 7,
        'min_answers' => 10,
        'last_answers' => 20,
        'missing_times' => 3,        // the same piece missing at least this many times…
        'missing_share' => 0.25,     // …and in this share of the answers
        'item_fails' => 3,           // the same word or sentence failed this many times in mistake_days
        'slow_ms' => 3000,
        'sound_fails' => 5,
    ],
];
