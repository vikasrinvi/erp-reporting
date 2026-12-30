<?php

namespace App\Console\Commands;

use App\Services\Ai\ErpSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

class AiRefresh extends Command
{
    protected $signature = 'ai:refresh
        {--full : Read every month again}
        {--demo : Use made-up data; the ERP is not touched}
        {--skip-sync : Only calculate again from the data already on this computer}';

    protected $description = 'Read the ERP (read only), then calculate forecasts, production plan and marketing insights';

    public function handle(): int
    {
        try {
            if ($this->option('demo')) {
                ErpSync::prepareFile();
                $hasReal = DB::connection('ai')->table('s_meta')->where('key', 'demo')->value('value') === '0';
                if ($hasReal && ! $this->confirm('This computer has results from the real ERP. Replace them with made-up data?')) {
                    return self::FAILURE;
                }
                if ($this->python('demo.py') !== 0) {
                    return self::FAILURE;
                }
            } elseif (! $this->option('skip-sync')) {
                (new ErpSync(fn ($t) => $this->line("  $t")))->run((bool) $this->option('full'));
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->python('analyze.py') !== 0) {
            return self::FAILURE;
        }
        $this->info('Done. Open /ai in the browser.');

        return self::SUCCESS;
    }

    private function python(string $script): int
    {
        DB::purge('ai');
        $p = new Process([config('ai.python'), base_path("ml/$script"), config('database.connections.ai.database')], base_path(), ['PYTHONUTF8' => '1'], null, null);
        $p->run(fn ($type, $out) => $this->output->write($out));
        if (! $p->isSuccessful()) {
            $this->error("ml/$script did not finish. Check AI_PYTHON in .env and run: pip install -r ml/requirements.txt");
        }

        return $p->getExitCode() ?? 1;
    }
}
