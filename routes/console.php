<?php

use Illuminate\Support\Facades\Schedule;

// Recordatorio diario de estudio (notificaciones push).
// En el servidor hace falta el cron: * * * * * php /ruta/a/word-to-word/artisan schedule:run
Schedule::command('reminders:send')->everyFiveMinutes()->withoutOverlapping();
// Avisos de Brainy en la web (quien los activó en Ajustes): «tiene hambre» / «quiere jugar».
Schedule::command('pet:alerts')->everyFiveMinutes()->withoutOverlapping();

// Caché de voces: borra audios viejos y no deja que pase de 500 MB.
Schedule::command('tts:prune')->daily()->withoutOverlapping();

// Definiciones en inglés para las fichas avanzadas (sin español) de lo que los alumnos ya estudian.
// Palabras de las unidades del Camino que falten.
Schedule::command('units:sync')->dailyAt('04:00')->withoutOverlapping();

Schedule::command('words:define --limit=200')->dailyAt('04:10')->withoutOverlapping();
// Escalera de español: las palabras que aún nadie estudia también reciben definición en inglés (las más comunes primero).
Schedule::command('words:define --all --limit=200')->dailyAt('04:40')->withoutOverlapping();

// Borra de la base de datos los tokens de la API ya caducados.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Borra los alumnos de la demo de más de 24 horas (también se hace al crear uno nuevo).
Schedule::call(fn () => app(\App\Services\DemoService::class)->cleanup())->hourly()->name('demo-cleanup')->withoutOverlapping();

// Textos de la interfaz que las apps no encontraron: se traducen con la IA y van a lang/en.json.
Schedule::command('i18n:translate')->everyTenMinutes()->withoutOverlapping();

// Oído: significados muy fáciles para las palabras que ya se aprendieron (cada hora, poco a poco).
Schedule::command('words:simplify --limit=100')->hourly()->withoutOverlapping();
// Y las palabras más comunes (las que salen dentro de las definiciones), poco a poco.
Schedule::command('words:simplify --all --limit=100')->hourlyAt(30)->withoutOverlapping();

// Weekly coach (modules, F7): report, tip and 5 exercises, Sunday evening. Does nothing with W2W_MODULES=off.
Schedule::command('coach:weekly')->weeklyOn(0, '18:00')->timezone(config('vocab.timezone'))->withoutOverlapping();

// Copia diaria de la base de datos (se quedan las 14 últimas). Carpeta: BACKUP_PATH.
Schedule::command('db:backup')->dailyAt('03:30')->withoutOverlapping();

// Métricas de uso para el panel (usuarios activos, retención): storage/app/metrics.json.
Schedule::command('metrics:snapshot')->hourly()->withoutOverlapping();

// Ritmo adaptativo (módulos, F6): una vez por semana sube o baja las palabras nuevas al día. Con W2W_MODULES=off no hace nada.
Schedule::command('pace:weekly')->weeklyOn(1, '05:00')->withoutOverlapping();
