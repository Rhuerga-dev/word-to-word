<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ModuleService;
use App\Services\PaceService;
use Illuminate\Console\Command;

/**
 * Adaptive pace (plan-modulos F6): once a week, moves daily_new up or down for each eligible learner.
 *
 *   php artisan pace:weekly            → applies the weekly rule (scheduled in routes/console.php)
 *   php artisan pace:weekly --dry      → shows what would change, writes NOTHING
 *   php artisan pace:weekly --user=ID  → only this account
 *
 * With W2W_MODULES off nobody is eligible and it does nothing. Only prints account ids (no names or emails).
 */
class PaceWeekly extends Command
{
    protected $signature = 'pace:weekly {--dry : solo mostrar, no guardar nada} {--user= : solo esta cuenta (id)}';

    protected $description = 'Ritmo adaptativo semanal: sube o baja las palabras nuevas al día de cada alumno';

    public function handle(PaceService $pace, ModuleService $modules): int
    {
        if (config('modules.mode') === 'off') {
            $this->line('Módulos apagados (W2W_MODULES=off): no se hace nada.');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry');
        $users = User::query()->where('daily_new_auto', true)->orderBy('id');
        if ($this->option('user')) {
            $users->where('id', (int) $this->option('user'));
        }

        $changed = 0;
        $users->chunkById(200, function ($chunk) use ($pace, $modules, $dry, &$changed) {
            foreach ($chunk as $user) {
                if (! $modules->enabledFor($user)) {
                    continue;
                }
                $r = $pace->run($user, $dry);
                if ($r['reason'] !== null) {
                    $changed++;
                }
                $this->line(sprintf('#%d: %d → %d (%s) · repasos %d, aciertos %s, días %d, atrasados %d',
                    $user->id, $r['from'], $r['to'], $r['reason'] ?? $r['skip'], $r['reviews'],
                    $r['accuracy'] === null ? '-' : round($r['accuracy'] * 100).'%', $r['days'], $r['backlog']));
            }
        });

        $this->line(($dry ? 'Vista previa (--dry): cambiarían ' : 'Cambiados: ').$changed);

        return self::SUCCESS;
    }
}
