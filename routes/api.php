<?php

use App\Http\Controllers\Api\AidController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\LevelController;
use App\Http\Controllers\Api\PronunciationController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\SpeakingController;
use App\Http\Controllers\Api\StudyController;
use Illuminate\Support\Facades\Route;

// Todas estas rutas quedan bajo /api (Laravel 11+).

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:signup');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
// Borrar la cuenta sin la app (página /cuenta/borrar/, como pide Google Play).
Route::post('/account/delete', [\App\Http\Controllers\Api\AccountController::class, 'destroyWithPassword'])->middleware('throttle:5,1');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
Route::get('/config', [StudyController::class, 'config']);

// Traducciones de la interfaz (web y app).
Route::get('/i18n/{lang}', [\App\Http\Controllers\Api\I18nController::class, 'show'])->middleware('throttle:60,1');

// "Probar la demo": alumno de ejemplo solo para este visitante (se borra en 24 h).
Route::post('/auth/demo', [\App\Http\Controllers\Api\DemoController::class, 'store'])->middleware('throttle:demo');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    // Cursos: qué idioma aprende el alumno (solo los activos; los apagados, solo cuentas de prueba).
    Route::get('/courses', [\App\Http\Controllers\Api\CourseController::class, 'index']);
    Route::put('/course', [\App\Http\Controllers\Api\CourseController::class, 'update'])->middleware('throttle:10,1');
    Route::delete('/account', [\App\Http\Controllers\Api\AccountController::class, 'destroy'])->middleware('throttle:5,1');
    Route::post('/i18n/missing', [\App\Http\Controllers\Api\I18nController::class, 'missing'])->middleware('throttle:10,1');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1');

    // Niveles MCER: prueba inicial, progreso y examen para subir.
    Route::get('/levels', [LevelController::class, 'index']);
    Route::get('/levels/placement', [LevelController::class, 'placement']);
    Route::post('/levels/placement', [LevelController::class, 'gradePlacement']);
    Route::put('/levels/current', [LevelController::class, 'choose']);
    Route::get('/levels/exam', [LevelController::class, 'exam']);
    Route::post('/levels/exam', [LevelController::class, 'gradeExam'])->middleware('throttle:10,1');

    // Recordatorios por notificación push.
    Route::get('/push/key', [ReminderController::class, 'key']);
    Route::post('/push/subscriptions', [ReminderController::class, 'subscribe']);
    Route::delete('/push/subscriptions', [ReminderController::class, 'unsubscribe']);
    Route::put('/reminders', [ReminderController::class, 'update']);

    Route::get('/today', [StudyController::class, 'today']);
    Route::get('/stats', [StudyController::class, 'stats']);
    Route::get('/families', [StudyController::class, 'families']);
    Route::put('/settings', [StudyController::class, 'settings']);
    Route::get('/professions', [StudyController::class, 'professions']);
    Route::put('/profile', [StudyController::class, 'profile']);
    Route::post('/debug/next-day', [StudyController::class, 'nextDay']);
    Route::post('/reset', [StudyController::class, 'reset'])->middleware('throttle:5,1');

    Route::post('/words/{word}/learn', [StudyController::class, 'learn']);
    Route::post('/words/{word}/review', [StudyController::class, 'review']);
    Route::post('/words/{word}/ear', [\App\Http\Controllers\Api\EarController::class, 'answer'])->middleware('throttle:120,1');
    Route::get('/ear', [\App\Http\Controllers\Api\EarController::class, 'index']);
    Route::get('/words/lookup', [\App\Http\Controllers\Api\EarController::class, 'lookup'])->middleware('throttle:60,1');
    // Irregular verbs by family: learn tables and the game «¿De qué familia es?».
    Route::get('/verbs', [\App\Http\Controllers\Api\VerbController::class, 'index']);
    Route::post('/verbs/answer', [\App\Http\Controllers\Api\VerbController::class, 'answer'])->middleware('throttle:60,1');

    Route::put('/words/{word}/aid', [AidController::class, 'update']);
    Route::post('/words/{word}/aid/suggest', [AidController::class, 'suggest'])->middleware('throttle:20,1');

    Route::post('/words/{word}/pronunciation', [PronunciationController::class, 'store'])->middleware('throttle:60,1');

    // Taller de pronunciación: tus sonidos difíciles, ejercicios evaluados y repetición espaciada.
    Route::get('/pronunciation/sounds', [\App\Http\Controllers\Api\PronunciationLabController::class, 'index']);
    Route::post('/pronunciation/tips', [PronunciationController::class, 'tips'])->middleware('throttle:40,1');
    Route::post('/pronunciation/assess', [\App\Http\Controllers\Api\PronunciationLabController::class, 'assess'])->middleware('throttle:60,1');
    Route::post('/pronunciation/sounds/result', [\App\Http\Controllers\Api\PronunciationLabController::class, 'result']);

    // Voz natural (Azure) para leer palabras, frases y consejos.
    Route::get('/tts', [\App\Http\Controllers\Api\TtsController::class, 'show'])->middleware('throttle:240,1');

    Route::post('/conversation', [ConversationController::class, 'store'])->middleware('throttle:30,1');
    // Sugerencias de los alumnos: 5 cada 10 minutos, y además un tope diario por alumno (en el controlador).
    Route::post('/suggestions', [\App\Http\Controllers\Api\SuggestionController::class, 'store'])->middleware('throttle:5,10');
    Route::get('/progress', \App\Http\Controllers\Api\ProgressController::class);
    // Modules of 100 words (plan-modulos F1; off unless W2W_MODULES allows this learner).
    Route::get('/modules', [\App\Http\Controllers\Api\ModuleController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/pet', \App\Http\Controllers\Api\PetController::class)->middleware('throttle:60,1');
    Route::put('/pet/color', [\App\Http\Controllers\Api\PetController::class, 'recolor'])->middleware('throttle:20,1');
    Route::put('/pet/alerts', [\App\Http\Controllers\Api\PetController::class, 'alerts'])->middleware('throttle:10,1');
    Route::put('/pet/name', [\App\Http\Controllers\Api\PetController::class, 'rename'])->middleware('throttle:10,1');
    // Talk with Brainy: per-student and global daily caps live in BrainyTalk (config pet.talk).
    Route::post('/pet/talk', \App\Http\Controllers\Api\PetTalkController::class)->middleware('throttle:12,1');
    // Teach Brainy a word (6b): the answer is an FSRS review; audio only to the local Whisper.
    Route::get('/pet/teach', [\App\Http\Controllers\Api\PetTeachController::class, 'show'])->middleware('throttle:60,1');
    Route::post('/pet/teach', [\App\Http\Controllers\Api\PetTeachController::class, 'answer'])->middleware('throttle:20,1');
    // «Olvidar todo»: Brainy forgets what the student told it and the words they taught it.
    Route::delete('/pet/memory', [\App\Http\Controllers\Api\PetTeachController::class, 'forget'])->middleware('throttle:10,1');
    Route::post('/pet/{action}', [\App\Http\Controllers\Api\PetController::class, 'act'])
        ->whereIn('action', ['feed', 'play', 'clean', 'medicine'])->middleware('throttle:30,1');
    // Experimentos A/B: la app informa del modo real en uso (lista fija de experimentos).
    Route::post('/experiments/{experiment}', [\App\Http\Controllers\Api\ExperimentController::class, 'store'])
        ->whereIn('experiment', ['brainy'])->middleware('throttle:30,1');
    Route::get('/achievements', [\App\Http\Controllers\Api\AchievementController::class, 'index']);
    Route::get('/league', [\App\Http\Controllers\Api\AchievementController::class, 'league']);
    Route::put('/league/visibility', [\App\Http\Controllers\Api\AchievementController::class, 'visibility']);
    Route::get('/path', [\App\Http\Controllers\Api\PathController::class, 'index']);
    Route::get('/path/units/{unit}/words', [\App\Http\Controllers\Api\PathController::class, 'words'])->where('unit', '[a-z0-9-]+');
    Route::post('/path/units/{unit}/shadow', [\App\Http\Controllers\Api\PathController::class, 'shadow'])->where('unit', '[a-z0-9-]+');
    Route::post('/path/units/{unit}/test', [\App\Http\Controllers\Api\PathController::class, 'test'])->where('unit', '[a-z0-9-]+')->middleware('throttle:10,1');
    Route::get('/session/today', [\App\Http\Controllers\Api\SessionController::class, 'today']);
    Route::post('/session/complete', [\App\Http\Controllers\Api\SessionController::class, 'complete'])->middleware('throttle:10,1');
    Route::get('/speaking/scenarios', [SpeakingController::class, 'scenarios']);
    Route::get('/speaking/stats', [SpeakingController::class, 'stats']);
    Route::get('/speaking/weekly', [SpeakingController::class, 'weekly']);
    Route::post('/listening/help', [\App\Http\Controllers\Api\SpanishController::class, 'listeningHelp'])->middleware('throttle:60,1');
    Route::put('/speaking/goal', [SpeakingController::class, 'goal']);
    Route::post('/speaking/sessions', [SpeakingController::class, 'start'])->middleware('throttle:20,1');
    Route::post('/speaking/sessions/{session}/turns', [SpeakingController::class, 'turn'])->middleware('throttle:40,1');
    Route::get('/speaking/shadowing', [SpeakingController::class, 'shadowing'])->middleware('throttle:20,1');
    Route::get('/speaking/picture', [SpeakingController::class, 'picture'])->middleware('throttle:20,1');
    Route::post('/speaking/sessions/{session}/picture', [SpeakingController::class, 'describe'])->middleware('throttle:10,1');
    Route::post('/words/personal', [StudyController::class, 'addPersonal'])->middleware('throttle:30,1');
    Route::post('/speaking/sessions/{session}/narration', [SpeakingController::class, 'narration'])->middleware('throttle:10,1');
    Route::post('/speaking/sessions/{session}/finish', [SpeakingController::class, 'finish']);
    Route::get('/speaking/mistakes', [SpeakingController::class, 'mistakes']);
    Route::post('/speaking/mistakes/{mistake}/review', [SpeakingController::class, 'review'])->middleware('throttle:60,1');
    // Solo transcribir: órdenes de voz y notas del modo manos libres de la app.
    // Escalera de español.
    Route::get('/spanish', [\App\Http\Controllers\Api\SpanishController::class, 'show']);
    Route::put('/spanish', [\App\Http\Controllers\Api\SpanishController::class, 'update']);
    Route::post('/spanish/use', [\App\Http\Controllers\Api\SpanishController::class, 'use'])->middleware('throttle:60,1');
    Route::post('/spanish/translate', [\App\Http\Controllers\Api\SpanishController::class, 'translate'])->middleware('throttle:30,1');
    Route::post('/speech/transcribe', [SpeakingController::class, 'transcribe'])->middleware('throttle:60,1');
});
