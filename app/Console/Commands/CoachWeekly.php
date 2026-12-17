<?php

namespace App\Console\Commands;

use App\Services\CoachService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Weekly coach (plan-modulos F7): one report per learner with modules enabled and reviews in the last 7 days.
 *
 *   php artisan coach:weekly            → builds and saves this week's reports (AI tip under the daily caps)
 *   php artisan coach:weekly --dry      → shows what it would save, writes NOTHING and spends no AI
 *   php artisan coach:weekly --user=5   → only that account
 *   php artisan coach:weekly --no-ai    → always the fixed Spanish template
 *
 * With W2W_MODULES=off it does nothing. Only prints account ids (no names or emails).
 */
class CoachWeekly extends Command
{
    protected $signature = 'coach:weekly {--dry : solo mostrar, no guarda nada} {--user= : solo esta cuenta (id)} {--no-ai : sin IA, solo la plantilla}';

    protected $description = 'Entrenador semanal: informe, consejo y 5 ejercicios por alumno';

    public function handle(CoachService $coach): int
    {
        if (config('modules.mode') === 'off') {
            $this->line('Módulos apagados (W2W_MODULES=off): no se hace nada.');

            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry');
        $this->line($dry ? 'Vista previa: no se guarda nada.' : 'Semana '.CoachService::weekStart().'.');

        $only = $this->option('user') !== null ? (int) $this->option('user') : null;
        $rows = [];
        foreach ($coach->learners($only) as $user) {
            try {
                $report = $coach->build($user, useAi: ! $this->option('no-ai'), dry: $dry);
            } catch (Throwable $e) {
                report($e);
                $rows[] = [$user->id, '-', '-', '-', 'error'];

                continue;
            }
            if ($report === null) {
                $rows[] = [$user->id, 0, 0, '-', 'sin repasos'];

                continue;
            }
            $rows[] = [
                $user->id,
                $report['stats']['reviews'],
                $report['stats']['study_days'],
                implode(',', array_column($report['exercises'], 'word_id')),
                ($report['ai'] ? 'IA' : 'plantilla').($dry ? ' (no guardado)' : ''),
            ];
        }

        $this->table(['id', 'repasos', 'días', 'ejercicios', 'consejo'], $rows);

        return self::SUCCESS;
    }
}
