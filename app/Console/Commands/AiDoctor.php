<?php

namespace App\Console\Commands;

use App\Services\Ai\ErpSync;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Finds out whether a database can be used by the AI module.
 * The report has only table names, column names, row counts and first/last dates. No business record is read out.
 */
class AiDoctor extends Command
{
    protected $signature = 'ai:doctor {--choose : Offer to save the right database name in .env}';

    protected $description = 'Check the database, tables and programs needed by the AI module';

    /** Without these the module cannot work. */
    private const NEEDED = [
        'itemtran_body' => 'ENTITY_CODE DIV_CODE TCODE VRNO VRDATE ITEM_CODE QTYISSUED VALISSUED QTYRECD SCHEME_NO',
        'itemtran_head' => 'ENTITY_CODE DIV_CODE TCODE VRNO VRDATE ACC_CODE VALISSUED FLAG',
        'item_mast' => 'ITEM_CODE ITEM_NAME ITEM_HINDI_NAME PROD_CODE ITEM_NATURE UM DEFUNCTIONAL_FLAG',
        'prod_mast' => 'PROD_CODE PROD_NAME PROD_CATG MKTG_CATG',
        'acc_mast' => 'ACC_CODE ACC_NAME CITY_CODE STATE_CODE DEPOT_FLAG',
        'div_mast' => 'DIV_CODE DIV_NAME',
        'city_mast' => 'CITY_CODE CITY_NAME',
        'state_mast' => 'STATE_CODE STATE_NAME',
    ];

    /** Without these one part is missing, the rest works. */
    private const USEFUL = [
        'itembal_mast' => 'ACC_YEAR ENTITY_CODE DIV_CODE ITEM_CODE YROPQTY RQTYRECD RQTYISSUED EXP_DATE',
        'production_bom_mast' => 'PROCESS_CODE SLNO ITEM_CODE UM QTYRECD QTYISSUED LASTUPDATE updated_at',
        'order_head' => 'ENTITY_CODE DIV_CODE TCODE VRNO VRDATE ACC_CODE',
        'order_body' => 'ENTITY_CODE DIV_CODE TCODE VRNO VRDATE ITEM_CODE QTYORDER QTYEXECUTE QTYCANCELLED',
        'gr_itemtran_body' => 'DIV_CODE TCODE VRDATE ITEM_CODE QTYRECD VALRECD',
        'prod_catg_mast' => 'PROD_CATG PROD_CATG_NAME',
    ];

    private array $report = [];

    public function handle(): int
    {
        $ok = $this->check();
        $file = dirname(config('ai.database')).'/doctor.txt';
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        file_put_contents($file, implode(PHP_EOL, $this->report).PHP_EOL);
        $this->line('');
        $this->line("This report is saved in $file");

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function say(string $text): void
    {
        $this->report[] = $text;
        $this->line($text);
    }

    private function check(): bool
    {
        $this->say('AI module check, '.Carbon::now('Asia/Kolkata')->format('d M Y H:i'));
        $this->say('PHP '.PHP_VERSION.' | pdo_mysql '.(extension_loaded('pdo_mysql') ? 'yes' : 'NO').' | pdo_sqlite '.(extension_loaded('pdo_sqlite') ? 'yes' : 'NO').' | Python '.config('ai.python'));

        try {
            $erp = DB::connection('erp');
            $version = $erp->selectOne('SELECT VERSION() v')->v;
            $all = array_map(fn ($r) => array_values((array) $r)[0], $erp->select('SHOW DATABASES'));
        } catch (Throwable $e) {
            $this->say('The database could not be opened: '.preg_replace("/for user .*?(\(|$)/", '(', $e->getPrevious()?->getMessage() ?? $e->getMessage()));
            $this->say('Check that MySQL is running, and the DB_ values in .env.');

            return false;
        }
        $now = (string) config('database.connections.erp.database');
        $this->say("MySQL $version | database in .env: $now");

        $best = null;
        $found = [];
        foreach (array_diff($all, ['information_schema', 'mysql', 'performance_schema', 'sys', 'phpmyadmin']) as $db) {
            $columns = [];
            foreach ($erp->select('SELECT table_name t, column_name c FROM information_schema.columns WHERE table_schema = ?', [$db]) as $r) {
                $columns[strtolower($r->t)][strtoupper($r->c)] = true;
            }
            $found[$db] = $columns;
            $score = count(array_intersect_key($columns, self::NEEDED));
            $this->say(sprintf('Database %s: %d tables, %d of %d needed ERP tables', $db, count($columns), $score, count(self::NEEDED)));
            // Prefer the database already chosen when both are equally good.
            if ($best === null || $score > $best[1] || ($score === $best[1] && $db === $now)) {
                $best = [$db, $score];
            }
        }
        if ($best === null || $best[1] === 0) {
            $this->say('No ERP tables were found on this MySQL server.');
            $this->say('Import these tables: '.implode(', ', array_merge(array_keys(self::NEEDED), array_keys(self::USEFUL))));
            $this->say('and for older years: '.implode(', ', array_merge(...array_map('array_values', array_values(config('ai.year_tables'))))));

            return false;
        }

        [$db] = $best;
        $columns = $found[$db];
        $ready = true;
        $this->say('');
        $this->say("Best database: $db");
        foreach (self::NEEDED + self::USEFUL as $table => $list) {
            $needed = isset(self::NEEDED[$table]);
            $missing = isset($columns[$table]) ? array_diff(array_map('strtoupper', explode(' ', $list)), array_keys($columns[$table])) : null;
            if ($missing === []) {
                continue;
            }
            $ready = $ready && ! $needed;
            $this->say(($needed ? 'MISSING  ' : 'optional ').$table.($missing === null ? ': table not found' : ': columns '.implode(', ', $missing)));
        }

        $sales = false;
        foreach (['current' => config('ai.current_tables')] + config('ai.year_tables') as $year => $t) {
            $label = is_int($year) ? ErpSync::yearLabel($year) : $year;
            if (! isset($columns[strtolower($t['body'])], $columns[strtolower($t['head'])])) {
                $this->say("Sales $label: table not found");
                continue;
            }
            $r = $erp->selectOne("SELECT COUNT(*) n, MIN(VRDATE) a, MAX(VRDATE) b FROM `$db`.`{$t['body']}` WHERE TCODE = ?", [config('ai.sale_tcode')]);
            $sales = $sales || $r->n > 0;
            $this->say("Sales $label: ".number_format($r->n).' lines, '.($r->a ?? '-').' to '.($r->b ?? '-'));
        }
        if (! $sales) {
            $this->say('The sales tables are empty.');
        }
        if (! $ready || ! $sales) {
            $this->say('NOT READY. Import the missing tables, then run this check again.');

            return false;
        }
        if ($db !== $now) {
            if ($this->option('choose') && $this->confirm("Use database \"$db\" for the AI module?", true)) {
                $this->saveName($db);
                $this->say("Saved ERP_DB_DATABASE=$db in .env");
            } else {
                $this->say("NOT READY. Write ERP_DB_DATABASE=$db in .env");

                return false;
            }
        }
        $this->say('Ready. Next: php artisan ai:refresh');

        return true;
    }

    private function saveName(string $db): void
    {
        $file = base_path('.env');
        $text = file_get_contents($file);
        $line = 'ERP_DB_DATABASE="'.addcslashes($db, '"\\$').'"';
        $text = preg_match('/^ERP_DB_DATABASE=.*$/m', $text)
            ? preg_replace_callback('/^ERP_DB_DATABASE=[^\r\n]*/m', fn () => $line, $text)
            : rtrim($text).PHP_EOL.PHP_EOL.$line.PHP_EOL;
        file_put_contents($file, $text);
        $this->callSilently('config:clear');
    }
}
