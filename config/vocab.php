<?php

return [
    // Zona horaria que define cuándo empieza "un día nuevo" de estudio.
    'timezone' => env('VOCAB_TIMEZONE', 'America/New_York'),

    // Palabras nuevas por día por defecto (cada usuario puede cambiarlo).
    'daily_new_default' => (int) env('VOCAB_DAILY_NEW', 10),

    // Intervalos de repaso en días según el nivel de la palabra (0..6).
    'intervals' => [1, 3, 7, 15, 30, 60, 120],

    // Método de repaso: fsrs (aprende de cada alumno) o classic (los saltos de arriba).
    // Para volver al de antes: VOCAB_SRS=classic en .env.
    'srs' => env('VOCAB_SRS', 'fsrs'),
    'fsrs' => ['retention' => 0.9, 'max_days' => 365],

    // Freno de palabras nuevas: con MÁS de estos repasos atrasados no se ofrecen palabras nuevas hasta ponerse al día
    // (si no, el atraso crece y se olvida lo aprendido). 0 = sin freno.
    'new_pause_reviews' => (int) env('VOCAB_NEW_PAUSE_REVIEWS', 20),

    // Una palabra marcada «Olvidé» vuelve HOY mismo (al final de la cola) en vez de mañana: se reaprende en la sesión.
    'relearn_same_day' => (bool) env('VOCAB_RELEARN_SAME_DAY', true),

    // Protectores de racha: uno nuevo cada N días seguidos, hasta un máximo.
    'streak_freeze_every' => 7,
    'streak_freeze_max' => 2,

    // Nivel a partir del cual una palabra cuenta como "dominada".
    'mastered_level' => 4,

    // Desde este nivel de repaso la ficha se estudia sin español: definición en inglés y frase con hueco.
    'english_only_level' => 3,

    // Familias de palabras (temas). La clave se guarda en words.category.
    'families' => [
        'body' => ['label' => 'Partes del cuerpo', 'emoji' => '🖐️'],
        'food' => ['label' => 'Comida', 'emoji' => '🍽️'],
        'fruits' => ['label' => 'Frutas', 'emoji' => '🍎'],
        'vegetables' => ['label' => 'Verduras', 'emoji' => '🥕'],
        'drinks' => ['label' => 'Bebidas', 'emoji' => '☕'],
        'animals' => ['label' => 'Animales', 'emoji' => '🐶'],
        'home' => ['label' => 'La casa', 'emoji' => '🏠'],
        'clothes' => ['label' => 'Ropa', 'emoji' => '👕'],
        'family' => ['label' => 'Familia', 'emoji' => '👨‍👩‍👧'],
        'colors' => ['label' => 'Colores', 'emoji' => '🎨'],
        'weather' => ['label' => 'El clima', 'emoji' => '☀️'],
        'transport' => ['label' => 'Transporte', 'emoji' => '🚗'],
        'places' => ['label' => 'Lugares de la ciudad', 'emoji' => '🏙️'],
        'feelings' => ['label' => 'Emociones', 'emoji' => '😊'],
    ],

    // Registro solo con código de invitación (los crea Reynaldo desde el panel). W2W_INVITE_REQUIRED=false lo abre.
    'invites_required' => (bool) env('W2W_INVITE_REQUIRED', true),

    // Permite el botón "Adelantar un día" (solo para pruebas).
    // Apagado por defecto: actívalo solo en tu Mac para probar (VOCAB_ALLOW_TIME_TRAVEL=true).
    'allow_time_travel' => (bool) env('VOCAB_ALLOW_TIME_TRAVEL', false),

    /*
    | Niveles MCER. "from"/"to" son posiciones en la lista general por frecuencia
    | (sin contar el paquete de freelance). La NGSL cubre ~2.800 palabras; para
    | C1 hace falta importar una lista más larga.
    */
    // Cuentas (id) que ven también los cursos apagados, para probarlos antes de abrirlos. Lista fija: COURSE_TESTERS=1,2
    'course_testers' => array_values(array_filter(array_map('intval', explode(',', (string) env('COURSE_TESTERS', '1,2'))))),

    'levels' => [
        'A1' => ['name' => 'Básico', 'from' => 1, 'to' => 500, 'can' => [
            'Presentarte y hablar de ti y de tu trabajo',
            'Entender preguntas simples si te hablan despacio',
            'Escribir mensajes cortos con frases conocidas',
        ]],
        'A2' => ['name' => 'Elemental', 'from' => 501, 'to' => 1000, 'can' => [
            'Pedir y dar información en situaciones del día a día',
            'Describir lo que haces y lo que necesitas',
            'Mantener una conversación corta con ayuda',
        ]],
        'B1' => ['name' => 'Intermedio', 'from' => 1001, 'to' => 2000, 'can' => [
            'Explicar un proyecto y responder preguntas de un cliente',
            'Entender llamadas claras sobre temas de trabajo',
            'Escribir propuestas y correos sin traductor',
        ]],
        'B2' => ['name' => 'Intermedio alto', 'from' => 2001, 'to' => 3500, 'can' => [
            'Negociar precio y plazos en una reunión',
            'Entender hablantes nativos a velocidad normal',
            'Defender tus ideas con argumentos',
        ]],
        'C1' => ['name' => 'Avanzado', 'from' => 3501, 'to' => 6000, 'can' => [
            'Hablar con fluidez y naturalidad de casi cualquier tema',
            'Entender reuniones largas y acentos variados',
            'Ajustar tu tono según la situación',
        ]],
    ],

    // Para presentar el examen de un nivel hay que haber aprendido este % de sus palabras.
    'level_exam_coverage' => 0.8,
    'level_exam_size' => 20,
    'level_exam_pass' => 0.8,          // % de aciertos para subir
    'placement_per_level' => 5,        // preguntas por nivel en la prueba inicial
    'placement_pass' => 0.7,           // % de aciertos para dar un nivel por dominado

    // Recordatorios: no enviar si pasaron más de estas horas desde la hora elegida.
    'reminder_window_hours' => 3,

    // Tarifas para medir el coste por alumno (USD; revísalas si cambian). ai:costs las usa.
    // Claude Haiku 5.5 por millón de tokens; Azure Speech pago por uso (STT por hora de audio,
    // evaluación de pronunciación = STT + extra, voz neural por millón de caracteres).
    'prices' => [
        'claude_input' => (float) env('PRICE_CLAUDE_INPUT', 0.10),
        'claude_cached' => (float) env('PRICE_CLAUDE_CACHED', 0.01),
        'claude_output' => (float) env('PRICE_CLAUDE_OUTPUT', 0.50),
        'azure_stt_hour' => (float) env('PRICE_AZURE_STT_HOUR', 1.00),
        'azure_assess_hour' => (float) env('PRICE_AZURE_ASSESS_HOUR', 1.30),
        'azure_tts_million_chars' => (float) env('PRICE_AZURE_TTS_M', 15.00),
    ],

    // Gateway de IA del panel (regla de Huerga Labs). Si HUERGA_AI_KEY está puesta, todo pasa por ahí;
    // si no, se llama directo a Anthropic como antes. El agente "w2w" del panel debe ser solo-Claude.
    'ai_gateway' => [
        'key' => env('HUERGA_AI_KEY'),
        'url' => env('HUERGA_AI_URL', 'http://127.0.0.1:8000/api/ai/chat'),
        'agent' => env('HUERGA_AI_AGENT', 'w2w'),
        'max_chars' => 8000,   // el gateway no acepta mensajes más largos
    ],

    // No direct Anthropic key any more (3-dec-2026): all AI goes through the panel gateway above,
    // which has the daily cap. ANTHROPIC_API_KEY / ANTHROPIC_MODEL in .env are unused.

    // Voces naturales (3-dec-2026): lo ya guardado → Azure (F0 gratis, si funciona) → Brainy (local) → Kokoro → voz del teléfono.
    'tts' => [
        'enabled' => env('TTS_ENABLED', true),
        // TTS_AZURE_FIRST=false: back to local voices first (Brainy → Kokoro) and Azure only as a backup.
        'azure_first' => env('TTS_AZURE_FIRST', true),
        'voice_en' => env('TTS_VOICE_EN', 'en-US-AvaMultilingualNeural'),
        'voice_es' => env('TTS_VOICE_ES', 'es-MX-DaliaNeural'),
        // Brainy's voice server on this PC (brainy-tts, free): used when Azure can not. Empty BRAINY_TTS_URL turns it off.
        // Voices: en_male / en_female (Piper), en_kokoro_m (Kokoro inside brainy-tts), fast (Spanish). Never cloned voices.
        // en_male by default (3-dec-2026): Piper en_female garbles single words (sit → «Setsen», checked with Whisper).
        'brainy_url' => env('BRAINY_TTS_URL', 'http://127.0.0.1:8190'),
        'brainy_voice_en' => env('W2W_TTS_VOICE', 'en_male'),
        'brainy_voice_es' => env('W2W_TTS_VOICE_ES', 'fast'),
        // Voz local Kokoro (tts-local/), opcional: solo si pones KOKORO_URL=http://127.0.0.1:8880 en el .env.
        // Se usa después de Brainy.
        'local_url' => env('KOKORO_URL'),
    ],

    // Whisper local (whisper-local/): voz a texto gratis en este Mac. Sin WHISPER_URL, todo va a Azure.
    'whisper' => [
        'url' => env('WHISPER_URL'),
    ],

    'azure_speech' => [
        'key' => env('AZURE_SPEECH_KEY'),
        'region' => env('AZURE_SPEECH_REGION') ?: 'eastus',
    ],

    // Pronunciation score (6-dec-2026): Azure first, then Brainy's LOCAL model on this PC (free, English only) when Azure
    // can not. PRONUNCIATION_ORDER=local,azure puts the local one first; "azure" alone = as before.
    // Brainy's door ("una sola puerta"): its secret is read from ~/.config/brainy/service.secret (never in .env).
    // Empty BRAINY_DOOR_URL turns the local score off.
    'pronunciation' => [
        'order' => env('PRONUNCIATION_ORDER', 'azure,local'),
        'brainy_url' => env('BRAINY_DOOR_URL', 'http://127.0.0.1:8191'),
        'brainy_secret_file' => env('BRAINY_DOOR_SECRET_FILE', ''),
        'brainy_timeout' => (int) env('BRAINY_PRONUNCIATION_TIMEOUT', 25),
    ],

    // Página /apoyo («Apoya mi desarrollo con un café»). Si faltan los dos, la página y su enlace no se muestran.
    'support' => [
        'zelle' => env('SUPPORT_ZELLE'),             // correo o teléfono de Zelle (EE. UU.)
        'paypal_url' => env('SUPPORT_PAYPAL_URL'),   // https://paypal.me/… (resto del mundo)
    ],

    // Escenas AID escritas de antemano (sin IA). Las palabras que no estén se piden a la IA.
    'aids_bank' => database_path('content/aids.json'),
];
