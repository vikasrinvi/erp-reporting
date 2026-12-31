<?php

namespace App\Services\Ai;

use Carbon\Carbon;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads the ERP (SELECT only) and stores monthly totals in the local file.
 */
class ErpSync
{
    private Connection $erp;
    private Connection $ai;
    private Carbon $today;
    /** @var array<string,bool> */
    private array $tables = [];
    private ?int $currentYear = null;
    private int $firstYear;

    public function __construct(private ?Closure $say = null)
    {
    }

    public static function prepareFile(): void
    {
        $file = config('database.connections.ai.database');
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        if (! file_exists($file)) {
            touch($file);
        }
        DB::purge('ai');
        DB::connection('ai')->unprepared(file_get_contents(base_path('ml/schema.sql')));
    }

    public static function yearOf(Carbon $date): int
    {
        return $date->month >= 4 ? $date->year : $date->year - 1;
    }

    public static function yearLabel(int $year): string
    {
        return sprintf('%02d-%02d', $year % 100, ($year + 1) % 100);
    }

    public function run(bool $full = false, ?Carbon $today = null): void
    {
        self::prepareFile();
        $this->erp = DB::connection('erp');
        $this->ai = DB::connection('ai');
        $this->today = ($today ?? Carbon::now('Asia/Kolkata'))->copy()->startOfDay();
        $this->tables = [];

        foreach ($this->erp->select('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()') as $row) {
            $this->tables[$row->t] = true;
        }

        $notes = $this->findPeriod($today === null);

        // Made-up data, or months from another database, must never be mixed with this data.
        $source = sha1(implode('|', array_map(fn ($k) => config("database.connections.erp.$k"), ['host', 'port', 'database'])));
        $old = $this->ai->table('s_meta')->pluck('value', 'key');
        if (($old['demo'] ?? '0') === '1' || ($old['source'] ?? $source) !== $source) {
            $full = true;
        }
        if ($full) {
            foreach (['s_synced', 's_sales_item', 's_sales_party', 's_party_item', 's_month_check', 's_returns', 's_orders', 's_stock', 's_production', 's_bom', 's_item', 's_party', 's_div'] as $t) {
                $this->ai->table($t)->delete();
            }
        }
        $this->ai->table('s_log')->delete();
        // Until this run is complete, the file is marked as unfinished.
        $this->meta('complete', '0');
        $this->meta('source', $source);
        $this->meta('data_note', implode(' ', $notes));
        foreach ($notes as $n) {
            $this->log('note', $n);
        }

        $this->masters();
        $this->sales();
        $this->step('Returns', fn () => $this->returns());
        $this->step('Orders', fn () => $this->orders());
        $this->step('Stock', fn () => $this->stock());
        $this->step('Recipes', fn () => $this->recipes());
        $this->step('Table dates', fn () => $this->tableDates());

        $this->meta('demo', '0');
        $this->meta('synced_on', $this->today->format('Y-m-d'));
        $this->meta('synced_at', Carbon::now('Asia/Kolkata')->format('d M Y, h:i A'));
        $this->meta('plan_days', (string) config('ai.plan_days'));
        $this->meta('lead_days', (string) config('ai.lead_days'));
        $this->meta('complete', '1');
    }

    /**
     * Finds which years this database holds and on which day it ends.
     * A local copy can be older than today; the forecast must then start from its last day.
     */
    private function findPeriod(bool $adjust): array
    {
        $latest = function (string $table) {
            $d = isset($this->tables[$table])
                ? $this->erp->selectOne("SELECT MAX(VRDATE) d FROM `$table` WHERE TCODE = ? AND VRDATE <= ?", [config('ai.sale_tcode'), $this->today->format('Y-m-d')])->d
                : null;

            return $d ? Carbon::parse($d, 'Asia/Kolkata')->startOfDay() : null;
        };
        $notes = [];
        $last = $latest(config('ai.current_tables.body'));
        $this->currentYear = $last ? self::yearOf($last) : null;
        foreach (config('ai.year_tables') as $year => $t) {
            if ($year !== $this->currentYear && ($d = $latest($t['body'])) && self::yearOf($d) === $year && (! $last || $d > $last)) {
                $last = $d;
            }
        }
        if (! $last) {
            throw new \RuntimeException('No sales were found in database "'.config('database.connections.erp.database').'". Run: php artisan ai:doctor');
        }
        if ($adjust && $last->diffInDays($this->today) > 10) {
            $notes[] = 'This database has sales only up to '.$last->format('d M Y').'. Everything is calculated as on that day.';
            $this->today = $last;
        }

        // Years must follow each other. A missing year in between would look like zero sales.
        $year = self::yearOf($this->today);
        while ($year - 1 >= config('ai.first_year') && $this->hasYear($year - 1)) {
            $year--;
        }
        $this->firstYear = $year;
        if ($year > config('ai.first_year')) {
            $notes[] = 'Sales tables before '.self::yearLabel($year).' were not found, so history starts from there.';
        }

        return $notes;
    }

    private function yearTables(int $year): ?array
    {
        return $year === $this->currentYear ? config('ai.current_tables') : config("ai.year_tables.$year");
    }

    private function hasYear(int $year): bool
    {
        $t = $this->yearTables($year);

        return $t && isset($this->tables[$t['body']], $this->tables[$t['head']]);
    }

    /** Optional parts: a missing table or column is reported, it does not stop the sync. */
    private function step(string $name, Closure $work): void
    {
        $this->line($name);
        try {
            $this->ai->transaction($work);
        } catch (Throwable $e) {
            $this->log('problem', "$name could not be read: ".mb_substr($e->getMessage(), 0, 300));
        }
    }

    private function masters(): void
    {
        $this->line('Products, parties and depots');
        $this->need(['item_mast', 'prod_mast', 'acc_mast', 'div_mast']);

        $items = $this->erp->select(
            'SELECT i.ITEM_CODE code, MAX(i.ITEM_NAME) name, MAX(i.ITEM_HINDI_NAME) hindi, MAX(i.PROD_CODE) prod_code,
                    MAX(p.PROD_NAME) prod_name, MAX(p.PROD_CATG) catg, MAX(p.MKTG_CATG) mktg, MAX(i.ITEM_NATURE) nature,
                    MAX(i.UM) um, MAX(COALESCE(i.DEFUNCTIONAL_FLAG, 0)) defunct
             FROM item_mast i LEFT JOIN prod_mast p ON p.PROD_CODE = i.PROD_CODE
             GROUP BY i.ITEM_CODE'
        );
        $names = [];
        if (isset($this->tables['prod_catg_mast'])) {
            foreach ($this->erp->select('SELECT PROD_CATG c, MAX(PROD_CATG_NAME) n FROM prod_catg_mast GROUP BY PROD_CATG') as $r) {
                $names[$r->c] = $r->n;
            }
        }
        $this->replace('s_item', array_map(fn ($r) => [
            'code' => trim($r->code), 'name' => trim((string) $r->name), 'hindi' => $r->hindi, 'prod_code' => $r->prod_code,
            'prod_name' => $r->prod_name, 'category' => $names[$r->catg] ?? $r->catg, 'mktg' => $r->mktg,
            'nature' => $r->nature, 'um' => $r->um, 'defunct' => (int) $r->defunct,
        ], $items));

        // Only name and place are read. PAN, phone and bank columns are never requested.
        $parties = $this->erp->select(
            'SELECT a.ACC_CODE code, MAX(a.ACC_NAME) name, MAX(c.CITY_NAME) city, MAX(s.STATE_NAME) state,
                    MAX(COALESCE(a.DEPOT_FLAG, 0)) depot
             FROM acc_mast a
             LEFT JOIN city_mast c ON c.CITY_CODE = a.CITY_CODE
             LEFT JOIN state_mast s ON s.STATE_CODE = a.STATE_CODE
             GROUP BY a.ACC_CODE'
        );
        $this->replace('s_party', array_map(fn ($r) => [
            'code' => trim($r->code), 'name' => trim((string) $r->name), 'city' => $r->city, 'state' => $r->state,
            'internal' => $this->isInternal((int) $r->depot, (string) $r->name) ? 1 : 0,
        ], $parties));

        $divs = $this->erp->select('SELECT DIV_CODE code, MAX(DIV_NAME) name FROM div_mast GROUP BY DIV_CODE');
        $this->replace('s_div', array_map(fn ($r) => ['code' => trim($r->code), 'name' => $r->name], $divs));
    }

    private function isInternal(int $flag, string $name): bool
    {
        if ($flag !== 1) {
            return false;
        }
        foreach (config('ai.external_names') as $start) {
            if (str_starts_with(strtoupper(trim($name)), strtoupper($start))) {
                return false;
            }
        }

        return true;
    }

    private function sales(): void
    {
        $internal = array_flip($this->ai->table('s_party')->where('internal', 1)->pluck('code')->all());
        $done = array_flip($this->ai->table('s_synced')->pluck('month')->all());
        $again = $this->today->copy()->startOfMonth()->subMonths(config('ai.refresh_months'))->format('Y-m');
        $partyItemFrom = $this->today->copy()->startOfMonth()->subMonths(12)->format('Y-m');

        $month = Carbon::create($this->firstYear, 4, 1, 0, 0, 0, 'Asia/Kolkata');
        while ($month <= $this->today) {
            $key = $month->format('Y-m');
            if (! isset($done[$key]) || $key >= $again) {
                $this->line("Sales $key");
                $this->ai->transaction(fn () => $this->salesMonth($month, $internal, $key >= $partyItemFrom));
            }
            $month = $month->copy()->addMonth();
        }
        $this->ai->table('s_party_item')->where('month', '<', $partyItemFrom)->delete();
    }

    private function salesMonth(Carbon $month, array $internal, bool $partyItems): void
    {
        $key = $month->format('Y-m');
        $year = self::yearOf($month);
        $t = $this->yearTables($year) ?? config('ai.current_tables');
        $this->need([$t['body'], $t['head']]);
        $from = $month->format('Y-m-d');
        $to = $month->copy()->addMonth()->format('Y-m-d');
        $sale = config('ai.sale_tcode');
        $cancelled = array_map('strval', config('ai.cancelled_flags'));

        // One row per bill first. A bill number can repeat in another depot, or twice in the same one,
        // and joining it directly would count its products twice.
        $heads = "SELECT ENTITY_CODE, DIV_CODE, VRNO, MAX(ACC_CODE) ACC_CODE, MAX(COALESCE(FLAG, '')) FLAG
                  FROM `{$t['head']}` WHERE TCODE = ? AND VRDATE >= ? AND VRDATE < ?
                  GROUP BY ENTITY_CODE, DIV_CODE, VRNO";

        $rows = $this->erp->select(
            "SELECT b.ENTITY_CODE e, b.DIV_CODE d, h.ACC_CODE a, h.FLAG f, b.ITEM_CODE i,
                    SUM(COALESCE(b.QTYISSUED, 0)) q, SUM(COALESCE(b.VALISSUED, 0)) v,
                    SUM(CASE WHEN COALESCE(b.SCHEME_NO, '') <> '' THEN COALESCE(b.VALISSUED, 0) ELSE 0 END) s
             FROM `{$t['body']}` b
             LEFT JOIN ($heads) h ON h.ENTITY_CODE = b.ENTITY_CODE AND h.DIV_CODE = b.DIV_CODE AND h.VRNO = b.VRNO
             WHERE b.TCODE = ? AND b.VRDATE >= ? AND b.VRDATE < ?
             GROUP BY b.ENTITY_CODE, b.DIV_CODE, h.ACC_CODE, h.FLAG, b.ITEM_CODE",
            [$sale, $from, $to, $sale, $from, $to]
        );

        $item = $pi = [];
        $check = ['sale_value' => 0, 'internal_value' => 0, 'cancelled_value' => 0, 'unmatched_value' => 0];
        foreach ($rows as $r) {
            $party = trim((string) $r->a);
            if ($party === '') {
                $check['unmatched_value'] += $r->v;
                continue;
            }
            if (in_array((string) $r->f, $cancelled, true)) {
                $check['cancelled_value'] += $r->v;
                continue;
            }
            if (isset($internal[$party])) {
                $check['internal_value'] += $r->v;
                continue;
            }
            $check['sale_value'] += $r->v;
            $code = trim($r->i);
            $k = "$r->e|$r->d|$code";
            $item[$k] ??= ['month' => $key, 'entity' => $r->e, 'div' => $r->d, 'item' => $code, 'qty' => 0, 'value' => 0, 'scheme_value' => 0];
            $item[$k]['qty'] += $r->q;
            $item[$k]['value'] += $r->v;
            $item[$k]['scheme_value'] += $r->s;
            if ($partyItems) {
                $k = "$party|$code";
                $pi[$k] ??= ['month' => $key, 'party' => $party, 'item' => $code, 'qty' => 0, 'value' => 0];
                $pi[$k]['qty'] += $r->q;
                $pi[$k]['value'] += $r->v;
            }
        }

        $party = [];
        $headValue = 0;
        $bills = $this->erp->select(
            "SELECT ENTITY_CODE e, DIV_CODE d, ACC_CODE a, COALESCE(FLAG, '') f, COUNT(DISTINCT VRNO) n, SUM(COALESCE(VALISSUED, 0)) v
             FROM `{$t['head']}` WHERE TCODE = ? AND VRDATE >= ? AND VRDATE < ?
             GROUP BY ENTITY_CODE, DIV_CODE, ACC_CODE, COALESCE(FLAG, '')",
            [$sale, $from, $to]
        );
        foreach ($bills as $r) {
            $code = trim((string) $r->a);
            if ($code === '' || isset($internal[$code]) || in_array((string) $r->f, $cancelled, true)) {
                continue;
            }
            $headValue += $r->v;
            $party[] = ['month' => $key, 'entity' => $r->e, 'div' => $r->d, 'party' => $code, 'value' => $r->v, 'bills' => $r->n];
        }

        // Material used and goods received. T = production process, Q = quantity received/issued.
        $production = $this->erp->select(
            "SELECT ENTITY_CODE entity, TCODE tcode, ITEM_CODE item, SUM(COALESCE(QTYISSUED, 0)) issued, SUM(COALESCE(QTYRECD, 0)) received
             FROM `{$t['body']}` WHERE TCODE IN ('T', 'Q') AND VRDATE >= ? AND VRDATE < ?
             GROUP BY ENTITY_CODE, TCODE, ITEM_CODE",
            [$from, $to]
        );

        foreach (['s_sales_item', 's_sales_party', 's_party_item', 's_month_check', 's_production'] as $table) {
            $this->ai->table($table)->where('month', $key)->delete();
        }
        $this->insert('s_sales_item', array_values($item));
        $this->insert('s_party_item', array_values($pi));
        $this->insert('s_sales_party', $party);
        $this->insert('s_month_check', [['month' => $key, 'head_value' => $headValue] + $check]);
        $this->insert('s_production', array_map(fn ($r) => ['month' => $key, 'entity' => $r->entity, 'tcode' => $r->tcode, 'item' => trim($r->item), 'issued' => $r->issued, 'received' => $r->received], $production));
        $this->ai->table('s_synced')->updateOrInsert(['month' => $key], ['at' => now()->toDateTimeString()]);
    }

    private function returns(): void
    {
        $this->ai->table('s_returns')->delete();
        $list = config('ai.return_tables');
        if ($this->currentYear) {
            $list[$this->currentYear] = config('ai.return_current');
        }
        foreach ($list as $year => $table) {
            if ($year < $this->firstYear || $year > self::yearOf($this->today)) {
                continue;
            }
            if (! isset($this->tables[$table])) {
                $this->log('note', "Table $table was not found, so returns of ".self::yearLabel($year).' are not shown.');
                continue;
            }
            $rows = $this->erp->select(
                "SELECT DATE_FORMAT(VRDATE, '%Y-%m') month, DIV_CODE d, ITEM_CODE item, SUM(COALESCE(QTYRECD, 0)) qty, SUM(COALESCE(VALRECD, 0)) value
                 FROM `$table` WHERE TCODE = 'G' AND VRDATE >= ? AND VRDATE < ?
                 GROUP BY DATE_FORMAT(VRDATE, '%Y-%m'), DIV_CODE, ITEM_CODE",
                ["$year-04-01", ($year + 1).'-04-01']
            );
            $this->insert('s_returns', array_map(fn ($r) => ['month' => $r->month, 'div' => $r->d, 'item' => trim($r->item), 'qty' => $r->qty, 'value' => $r->value], $rows));
        }
    }

    private function orders(): void
    {
        $this->ai->table('s_orders')->delete();
        $this->need(['order_body', 'order_head']);
        $internal = array_flip($this->ai->table('s_party')->where('internal', 1)->pluck('code')->all());
        $from = self::yearOf($this->today).'-04-01';
        $rows = $this->erp->select(
            "SELECT DATE_FORMAT(b.VRDATE, '%Y-%m') month, h.ACC_CODE a, b.ITEM_CODE item, SUM(COALESCE(b.QTYORDER, 0)) o,
                    SUM(COALESCE(b.QTYEXECUTE, 0)) x, SUM(COALESCE(b.QTYCANCELLED, 0)) c
             FROM order_body b
             JOIN (SELECT ENTITY_CODE, DIV_CODE, VRNO, MAX(ACC_CODE) ACC_CODE FROM order_head
                   WHERE TCODE = 'O' AND VRDATE >= ? GROUP BY ENTITY_CODE, DIV_CODE, VRNO) h
               ON h.ENTITY_CODE = b.ENTITY_CODE AND h.DIV_CODE = b.DIV_CODE AND h.VRNO = b.VRNO
             WHERE b.TCODE = 'O' AND b.VRDATE >= ? AND b.VRDATE <= ?
             GROUP BY DATE_FORMAT(b.VRDATE, '%Y-%m'), h.ACC_CODE, b.ITEM_CODE",
            [$from, $from, $this->today->format('Y-m-d')]
        );
        $sum = [];
        foreach ($rows as $r) {
            if (isset($internal[trim((string) $r->a)])) {
                continue;
            }
            $k = $r->month.'|'.trim($r->item);
            $sum[$k] ??= ['month' => $r->month, 'item' => trim($r->item), 'ordered' => 0, 'executed' => 0, 'cancelled' => 0];
            $sum[$k]['ordered'] += $r->o;
            $sum[$k]['executed'] += $r->x;
            $sum[$k]['cancelled'] += $r->c;
        }
        $this->insert('s_orders', array_values($sum));
    }

    private function stock(): void
    {
        $this->need(['itembal_mast']);
        $label = self::yearLabel(self::yearOf($this->today));
        $years = array_map(fn ($r) => (string) $r->y, $this->erp->select('SELECT DISTINCT ACC_YEAR y FROM itembal_mast'));
        if (! in_array($label, $years, true)) {
            // Adding several years together would multiply the stock, so stop instead of guessing.
            $this->ai->table('s_stock')->delete();
            throw new \RuntimeException("no stock found for year $label. Years in the table: ".implode(', ', $years));
        }
        $bal = '(COALESCE(YROPQTY, 0) + COALESCE(RQTYRECD, 0) - COALESCE(RQTYISSUED, 0))';
        $today = $this->today->format('Y-m-d');
        $soon = $this->today->copy()->addDays(90)->format('Y-m-d');
        $rows = $this->erp->select(
            "SELECT ENTITY_CODE entity, DIV_CODE d, ITEM_CODE item, SUM($bal) qty,
                    SUM(CASE WHEN EXP_DATE > '2000-01-01' AND EXP_DATE < ? AND $bal > 0 THEN $bal ELSE 0 END) expired,
                    SUM(CASE WHEN EXP_DATE >= ? AND EXP_DATE < ? AND $bal > 0 THEN $bal ELSE 0 END) near_expiry
             FROM itembal_mast WHERE ACC_YEAR = ? GROUP BY ENTITY_CODE, DIV_CODE, ITEM_CODE",
            [$today, $today, $soon, $label]
        );
        $this->replace('s_stock', array_map(fn ($r) => ['entity' => $r->entity, 'div' => $r->d, 'item' => trim($r->item), 'qty' => $r->qty, 'expired' => $r->expired, 'near_expiry' => $r->near_expiry], $rows));
        $negative = $this->ai->table('s_stock')->where('qty', '<', 0)->count();
        if ($negative) {
            $this->log('note', "$negative stock balances are below zero in the ERP. They are counted as zero in the plan.");
        }
    }

    private function recipes(): void
    {
        $this->need(['production_bom_mast']);
        $rows = $this->erp->select(
            'SELECT PROCESS_CODE process, SLNO seq, ITEM_CODE item, UM um, COALESCE(QTYRECD, 0) out_qty, COALESCE(QTYISSUED, 0) in_qty,
                    COALESCE(updated_at, LASTUPDATE) updated FROM production_bom_mast'
        );
        $this->replace('s_bom', array_map(fn ($r) => ['process' => trim((string) $r->process), 'seq' => (int) $r->seq, 'item' => trim((string) $r->item), 'um' => $r->um, 'out_qty' => $r->out_qty, 'in_qty' => $r->in_qty, 'updated' => (string) $r->updated], $rows));
    }

    /** Counts rows whose date is outside the year of their table. They are not used. */
    private function tableDates(): void
    {
        $this->ai->table('s_table_check')->delete();
        $list = [];
        $now = self::yearOf($this->today);
        for ($y = $this->firstYear; $y <= $now; $y++) {
            $list[$y] = ($this->yearTables($y) ?? config('ai.current_tables'))['body'];
        }
        foreach ($list as $year => $table) {
            $r = $this->erp->selectOne(
                "SELECT SUM(VRDATE >= ? AND VRDATE < ?) in_year, SUM(VRDATE IS NULL OR VRDATE < ? OR VRDATE >= ?) outside FROM `$table`",
                ["$year-04-01", ($year + 1).'-04-01', "$year-04-01", ($year + 1).'-04-01']
            );
            $this->insert('s_table_check', [['tbl' => $table, 'year' => self::yearLabel($year), 'in_year' => (int) $r->in_year, 'outside' => (int) $r->outside]]);
        }
    }

    private function need(array $tables): void
    {
        foreach ($tables as $t) {
            if (! isset($this->tables[$t])) {
                throw new \RuntimeException("ERP table `$t` was not found. Check ERP_DB_DATABASE in .env and the table names in config/ai.php.");
            }
        }
    }

    private function replace(string $table, array $rows): void
    {
        $this->ai->transaction(function () use ($table, $rows) {
            $this->ai->table($table)->delete();
            $this->insert($table, $rows);
        });
    }

    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 80) as $chunk) {
            $this->ai->table($table)->insert($chunk);
        }
    }

    private function meta(string $key, string $value): void
    {
        $this->ai->table('s_meta')->updateOrInsert(['key' => $key], ['value' => $value]);
    }

    private function log(string $level, string $message): void
    {
        $this->ai->table('s_log')->insert(['at' => now()->toDateTimeString(), 'level' => $level, 'message' => $message]);
        $this->line(strtoupper($level).': '.$message);
    }

    private function line(string $text): void
    {
        if ($this->say) {
            ($this->say)($text);
        }
    }
}
