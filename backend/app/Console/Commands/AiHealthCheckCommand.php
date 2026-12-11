<?php

namespace App\Console\Commands;

use App\Services\AI\AiHealthCheckService;
use App\Services\AI\AiProviderManager;
use Illuminate\Console\Command;

class AiHealthCheckCommand extends Command
{
    protected $signature = 'ai:health-check {--force : Paksa probe semua provider meskipun baru saja sehat atau dalam cooldown}';

    protected $description = 'Periksa kesehatan provider AI (Gemini & Groq) dan perbarui status active/standby provider secara aman';

    public function handle(AiHealthCheckService $healthService, AiProviderManager $providerManager): int
    {
        $force = (bool) $this->option('force');
        $results = $healthService->runHealthChecks($force);
        $overview = $providerManager->getOverview();

        $this->info('=== BantuKoor AI Provider Health Check ===');
        $this->line('Preferred Provider : '.strtoupper((string) $overview['preferred_provider']));
        $this->line('Active Provider    : '.strtoupper((string) ($overview['active_provider'] ?? 'NONE')));
        $this->line('Fallback Provider  : '.strtoupper((string) ($overview['fallback_provider'] ?? 'NONE')));

        foreach ($results as $name => $res) {
            $status = $res['status'] ?? 'UNKNOWN';
            $detail = ! empty($res['skipped'])
                ? 'skipped ('.($res['reason'] ?? '-').')'
                : ('probed in '.($res['latency_ms'] ?? 0).'ms'.(! empty($res['error']) ? ' - '.$res['error'] : ''));

            $this->line(sprintf(' - %-8s | %-18s | %s', strtoupper($name), $status, $detail));
        }

        return self::SUCCESS;
    }
}
