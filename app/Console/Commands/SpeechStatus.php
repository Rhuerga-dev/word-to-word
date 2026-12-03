<?php

namespace App\Console\Commands;

use App\Services\AzureSpeech;
use Illuminate\Console\Command;

/** Is Azure Speech working? Never prints the key. With --probe, asks Azure for a token (free) and prints the HTTP status. */
class SpeechStatus extends Command
{
    protected $signature = 'speech:status {--probe : Ask Azure now (issueToken) and print only the HTTP status}';

    protected $description = 'Estado de Azure Speech (clave rechazada, caído u OK)';

    public function handle(AzureSpeech $azure): int
    {
        if ($this->option('probe')) {
            $status = $azure->probe();
            $this->line((string) $status);

            return $status >= 200 && $status < 300 ? self::SUCCESS : self::FAILURE;
        }
        $s = $azure->status();
        $this->line($s['message']);

        return $s['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
