<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\AidController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CoachController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\DemoController;
use App\Http\Controllers\Api\EarController;
use App\Http\Controllers\Api\ExperimentController;
use App\Http\Controllers\Api\I18nController;
use App\Http\Controllers\Api\JourneyController;
use App\Http\Controllers\Api\LevelController;
use App\Http\Controllers\Api\LookController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\ModuleTestController;
use App\Http\Controllers\Api\PaceController;
use App\Http\Controllers\Api\PathController;
use App\Http\Controllers\Api\PetController;
use App\Http\Controllers\Api\PetTalkController;
use App\Http\Controllers\Api\PetTeachController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\PronunciationController;
use App\Http\Controllers\Api\PronunciationLabController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\SpanishController;
use App\Http\Controllers\Api\SpeakingController;
use App\Http\Controllers\Api\SpeakReviewController;
use App\Http\Controllers\Api\StudyController;
use App\Http\Controllers\Api\SuggestionController;
use App\Http\Controllers\Api\TtsController;
use App\Http\Controllers\Api\VerbController;
use Illuminate\Support\Facades\Route;

// Todas estas rutas quedan bajo /api (Laravel 11+).

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:signup');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
// Borrar la cuenta sin la app (página /cuenta/borrar/, como pide Google Play).
Route::post('/account/delete', [AccountController::class, 'destroyWithPassword'])->middleware('throttle:5,1');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
Route::get('/config', [StudyController::class, 'config']);

// Traducciones de la interfaz (web y app).
Route::get('/i18n/{lang}', [I18nController::class, 'show'])->middleware('throttle:60,1');

// "Probar la demo": alumno de ejemplo solo para este visitante (se borra en 24 h).
Route::post('/auth/demo', [DemoController::class, 'store'])->middleware('throttle:demo');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    // Cursos: qué idioma aprende el alumno (solo los activos; los apagados, solo cuentas de prueba).
    Route::get('/courses', [CourseController::class, 'index']);
    Route::put('/course', [CourseController::class, 'update'])->middleware('throttle:10,1');
    Route::delete('/account', [AccountController::class, 'destroy'])->middleware('throttle:5,1');
    Route::post('/i18n/missing', [I18nController::class, 'missing'])->middleware('throttle:10,1');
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
    // Spoken review (plan-modulos F4): only with modules on (404 otherwise).
    Route::post('/words/{word}/speak-review', [SpeakReviewController::class, 'store'])->middleware('throttle:30,1');
    // «Mira y dilo»: a round of pictures and each spoken answer, with its reaction time. 404 when modules are off.
    Route::get('/look', [LookController::class, 'index'])->middleware('throttle:30,1,look');
    // The 0-100 path (docs/contrato-camino.md): stage, today's steps, one suggestion and the test of the stage.
    Route::get('/journey', [JourneyController::class, 'show'])->middleware('throttle:60,1,journey');
    Route::post('/journey/test', [JourneyController::class, 'startTest'])->middleware('throttle:10,1,journey-test');
    Route::post('/journey/test/{id}/finish', [JourneyController::class, 'finishTest'])->whereUuid('id')->middleware('throttle:20,1,journey-finish');
    Route::post('/journey/suggestion', [JourneyController::class, 'suggestion'])->middleware('throttle:20,1,journey-suggestion');
    // Sentences of the learner's stage: a clip or a picture and a spoken sentence.
    Route::get('/sentences', [LookController::class, 'sentences'])->middleware('throttle:30,1,sentences');
    Route::post('/sentences/{key}', [LookController::class, 'sentence'])->where('key', '[a-z-]{1,60}')->middleware('throttle:60,1,sentence-answer');
    Route::post('/look/{word}', [LookController::class, 'answer'])->middleware('throttle:60,1,look-answer');
    Route::post('/words/{word}/ear', [EarController::class, 'answer'])->middleware('throttle:120,1');
    Route::get('/ear', [EarController::class, 'index']);
    Route::get('/words/lookup', [EarController::class, 'lookup'])->middleware('throttle:60,1');
    // Irregular verbs by family: learn tables and the game «¿De qué familia es?».
    Route::get('/verbs', [VerbController::class, 'index']);
    Route::post('/verbs/answer', [VerbController::class, 'answer'])->middleware('throttle:60,1');

    Route::put('/words/{word}/aid', [AidController::class, 'update']);
    Route::post('/words/{word}/aid/suggest', [AidController::class, 'suggest'])->middleware('throttle:20,1');

    Route::post('/words/{word}/pronunciation', [PronunciationController::class, 'store'])->middleware('throttle:60,1');

    // Taller de pronunciación: tus sonidos difíciles, ejercicios evaluados y repetición espaciada.
    Route::get('/pronunciation/sounds', [PronunciationLabController::class, 'index']);
    Route::post('/pronunciation/tips', [PronunciationController::class, 'tips'])->middleware('throttle:40,1');
    Route::post('/pronunciation/assess', [PronunciationLabController::class, 'assess'])->middleware('throttle:60,1');
    Route::post('/pronunciation/sounds/result', [PronunciationLabController::class, 'result']);

    // Voz natural (Azure) para leer palabras, frases y consejos.
    Route::get('/tts', [TtsController::class, 'show'])->middleware('throttle:240,1');

    Route::post('/conversation', [ConversationController::class, 'store'])->middleware('throttle:30,1');
    // Sugerencias de los alumnos: 5 cada 10 minutos, y además un tope diario por alumno (en el controlador).
    Route::post('/suggestions', [SuggestionController::class, 'store'])->middleware('throttle:5,10');
    Route::get('/progress', ProgressController::class);
    // Modules of 100 words (plan-modulos F1; off unless W2W_MODULES allows this learner).
    Route::get('/modules', [ModuleController::class, 'index'])->middleware('throttle:60,1');
    // Offline pack of one module (F3): only the current, the next one at the pass percent, or passed/skipped ones.
    Route::get('/modules/{module}/pack', [ModuleController::class, 'pack'])
        ->where('module', '[0-9]{1,5}')->middleware('throttle:60,1');
    // Spoken module test (F5): start (current module at the pass percent, or a skipped one) and answer word by word.
    // Own throttle keys (3rd arg) so TTS and other calls don't use up the test's limits.
    Route::post('/modules/{module}/test', [ModuleTestController::class, 'start'])
        ->where('module', '[0-9]{1,5}')->middleware('throttle:10,1,module-test');
    Route::post('/modules/{module}/test/answer', [ModuleTestController::class, 'answer'])
        ->where('module', '[0-9]{1,5}')->middleware('throttle:60,1,module-answer');
    // Adaptive pace (F6): daily_new, automatic on/off and the last change with its reason. 404 when modules are off.
    Route::get('/pace', [PaceController::class, 'show'])->middleware('throttle:60,1');
    // Weekly coach (F7): the learner's latest report; 404 with modules off, 204 when there is none yet.
    Route::get('/coach', CoachController::class)->middleware('throttle:30,1');
    Route::get('/pet', PetController::class)->middleware('throttle:60,1');
    Route::put('/pet/color', [PetController::class, 'recolor'])->middleware('throttle:20,1');
    Route::put('/pet/alerts', [PetController::class, 'alerts'])->middleware('throttle:10,1');
    Route::put('/pet/name', [PetController::class, 'rename'])->middleware('throttle:10,1');
    // Talk with Brainy: per-student and global daily caps live in BrainyTalk (config pet.talk).
    Route::post('/pet/talk', PetTalkController::class)->middleware('throttle:12,1');
    // Teach Brainy a word (6b): the answer is an FSRS review; audio only to the local Whisper.
    Route::get('/pet/teach', [PetTeachController::class, 'show'])->middleware('throttle:60,1');
    Route::post('/pet/teach', [PetTeachController::class, 'answer'])->middleware('throttle:20,1');
    // «Olvidar todo»: Brainy forgets what the student told it and the words they taught it.
    Route::delete('/pet/memory', [PetTeachController::class, 'forget'])->middleware('throttle:10,1');
    Route::post('/pet/{action}', [PetController::class, 'act'])
        ->whereIn('action', ['feed', 'play', 'clean', 'medicine'])->middleware('throttle:30,1');
    // Experimentos A/B: la app informa del modo real en uso (lista fija de experimentos).
    Route::post('/experiments/{experiment}', [ExperimentController::class, 'store'])
        ->whereIn('experiment', ['brainy'])->middleware('throttle:30,1');
    Route::get('/achievements', [AchievementController::class, 'index']);
    Route::get('/league', [AchievementController::class, 'league']);
    Route::put('/league/visibility', [AchievementController::class, 'visibility']);
    Route::get('/path', [PathController::class, 'index']);
    Route::get('/path/units/{unit}/words', [PathController::class, 'words'])->where('unit', '[a-z0-9-]+');
    Route::post('/path/units/{unit}/shadow', [PathController::class, 'shadow'])->where('unit', '[a-z0-9-]+');
    Route::post('/path/units/{unit}/test', [PathController::class, 'test'])->where('unit', '[a-z0-9-]+')->middleware('throttle:10,1');
    Route::get('/session/today', [SessionController::class, 'today']);
    Route::post('/session/complete', [SessionController::class, 'complete'])->middleware('throttle:10,1');
    Route::get('/speaking/scenarios', [SpeakingController::class, 'scenarios']);
    Route::get('/speaking/stats', [SpeakingController::class, 'stats']);
    Route::get('/speaking/weekly', [SpeakingController::class, 'weekly']);
    Route::post('/listening/help', [SpanishController::class, 'listeningHelp'])->middleware('throttle:60,1');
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
    Route::get('/spanish', [SpanishController::class, 'show']);
    Route::put('/spanish', [SpanishController::class, 'update']);
    Route::post('/spanish/use', [SpanishController::class, 'use'])->middleware('throttle:60,1');
    Route::post('/spanish/translate', [SpanishController::class, 'translate'])->middleware('throttle:30,1');
    Route::post('/speech/transcribe', [SpeakingController::class, 'transcribe'])->middleware('throttle:60,1');
});
