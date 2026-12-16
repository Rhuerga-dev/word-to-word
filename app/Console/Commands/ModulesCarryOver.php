<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ModuleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Shows, learner by learner, how they move into modules (plan-modulos «Cómo pasan los alumnos que ya hay»).
 *
 *   php artisan modules:carry-over             → preview only, writes NOTHING (the safe default)
 *   php artisan modules:carry-over --dry-run   → the same, said explicitly
 *   php artisan modules:carry-over --apply     → does it now for everyone (otherwise it happens by itself,
 *                                                the first time each learner opens Modules)
 *
 * Only prints account ids (no names or emails). Assigning modules to new words only happens with --apply.
 */
class ModulesCarryOver extends Command
{
    protected $signature = 'modules:carry-over {--dry-run : solo mostrar (es lo que hace por defecto)} {--apply : guardar de verdad} {--user= : solo esta cuenta (id)}';

    protected $description = 'Muestra (o con --apply guarda) cómo pasa cada alumno a los módulos';

    public function handle(ModuleService $modules): int
    {
        $apply = (bool) $this->option('apply') && ! $this->option('dry-run');
        $this->line($apply ? 'Guardando (--apply).' : 'Vista previa: no se guarda nada (usa --apply para guardar).');

        foreach (DB::table('courses')->orderBy('id')->get() as $course) {
            $general = DB::table('words')->where('course_id', $course->id)->whereNotIn('source', ModuleService::EXCLUDED_SOURCES);
            $this->line(sprintf('Curso %s: %d palabras generales, %d módulos, %d sin módulo.',
                $course->code, (clone $general)->count(), $modules->count((int) $course->id), (clone $general)->whereNull('module')->count()));
        }

        $users = User::query()->orderBy('id');
        if ($this->option('user')) {
            $users->where('id', (int) $this->option('user'));
        }

        $rows = [];
        foreach ($users->cursor() as $user) {
            $plan = $apply ? $modules->ensureStarted($user) : $modules->plan($user);
            $d = $plan['daily_new'];
            $rows[] = [
                $user->id,
                $plan['course_id'],
                $user->cefr_level ?? '-',
                $plan['started'] ? 'ya' : ($apply ? 'ahora' : 'no'),
                $plan['current'] ?? '-',
                self::ranges($plan['passed']),
                self::ranges($plan['skipped']),
                $d['pending'] ? "{$d['from']} → {$d['to']}".($d['auto'] ? ' (auto)' : ' (fijo)') : "{$d['to']} (hecho)",
            ];
        }

        $this->table(['id', 'curso', 'nivel', 'empezado', 'actual', 'aprobados', 'saltados', 'palabras/día'], $rows);

        return self::SUCCESS;
    }

    /** [1,2,3,5] → "1-3, 5" */
    private static function ranges(array $nums): string
    {
        if (! $nums) {
            return '-';
        }
        sort($nums);
        $out = [];
        $start = $prev = array_shift($nums);
        foreach ($nums as $n) {
            if ($n === $prev + 1) {
                $prev = $n;

                continue;
            }
            $out[] = $start === $prev ? "$start" : "$start-$prev";
            $start = $prev = $n;
        }
        $out[] = $start === $prev ? "$start" : "$start-$prev";

        return implode(', ', $out);
    }
}
