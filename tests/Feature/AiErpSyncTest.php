<?php

namespace Tests\Feature;

use App\Services\Ai\ErpSync;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Checks the sales rules on a small made-up ERP.
 *
 * It needs an empty MySQL database whose name ends in "_test". It is skipped without one:
 *   AI_TEST_DB=erp_ai_test AI_TEST_USER=... AI_TEST_PASSWORD=... php artisan test --filter=AiErpSync
 */
class AiErpSyncTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $name = (string) env('AI_TEST_DB');
        if (! str_ends_with($name, '_test')) {
            $this->markTestSkipped('Set AI_TEST_DB to a database whose name ends in _test.');
        }
        $this->file = sys_get_temp_dir().'/ai_test_'.uniqid().'.sqlite';
        config([
            'database.connections.ai.database' => $this->file,
            'database.connections.erp.host' => env('AI_TEST_HOST', '127.0.0.1'), 'database.connections.erp.port' => env('AI_TEST_PORT', '3306'),
            'database.connections.erp.database' => $name, 'database.connections.erp.username' => env('AI_TEST_USER', 'root'), 'database.connections.erp.password' => env('AI_TEST_PASSWORD', ''),
            'ai.first_year' => 2025,
        ]);
        config(['database.connections.erp_write' => array_merge(config('database.connections.erp'), ['options' => []])]);
        $this->fixture();
    }

    protected function tearDown(): void
    {
        if (isset($this->file)) {
            DB::purge('ai');
            @unlink($this->file);
        }
        parent::tearDown();
    }

    private function fixture(): void
    {
        $db = DB::connection('erp_write');
        $body = 'ENTITY_CODE varchar(2), DIV_CODE varchar(5), TCODE varchar(1), VRNO varchar(11), SLNO decimal(3,0), VRDATE date, ITEM_CODE varchar(9), QTYISSUED decimal(12,3), VALISSUED decimal(14,2), QTYRECD decimal(12,3), VALRECD decimal(14,2), SCHEME_NO varchar(11)';
        $head = 'ENTITY_CODE varchar(2), DIV_CODE varchar(5), TCODE varchar(1), VRNO varchar(11), VRDATE date, ACC_CODE varchar(6), VALISSUED decimal(14,2), FLAG varchar(1)';
        $tables = [
            'item_mast' => 'ITEM_CODE varchar(9), ITEM_NAME varchar(50), ITEM_HINDI_NAME varchar(200), PROD_CODE varchar(6), ITEM_NATURE varchar(3), UM varchar(10), DEFUNCTIONAL_FLAG tinyint',
            'prod_mast' => 'PROD_CODE varchar(6), PROD_NAME varchar(50), PROD_CATG varchar(5), MKTG_CATG varchar(10)',
            'prod_catg_mast' => 'PROD_CATG varchar(5), PROD_CATG_NAME varchar(50)',
            'acc_mast' => 'ACC_CODE varchar(6), ACC_NAME varchar(100), CITY_CODE varchar(6), STATE_CODE varchar(2), DEPOT_FLAG decimal(10,0)',
            'city_mast' => 'CITY_CODE varchar(6), CITY_NAME varchar(50)', 'state_mast' => 'STATE_CODE varchar(10), STATE_NAME varchar(50)',
            'div_mast' => 'DIV_CODE varchar(5), DIV_NAME varchar(50)',
            'itemtran_body' => $body, 'itemtran_body_25-26' => $body, 'gr_itemtran_body' => $body, 'itemtran_head' => $head, 'itemtran_head_25-26' => $head,
            'order_head' => $head, 'order_body' => 'ENTITY_CODE varchar(2), DIV_CODE varchar(5), TCODE varchar(1), VRNO varchar(15), VRDATE date, ITEM_CODE varchar(9), QTYORDER decimal(12,3), QTYEXECUTE decimal(12,3), QTYCANCELLED decimal(12,3)',
            'itembal_mast' => 'ENTITY_CODE varchar(2), DIV_CODE varchar(5), ACC_YEAR varchar(10), ITEM_CODE varchar(9), YROPQTY decimal(12,3), RQTYRECD decimal(12,3), RQTYISSUED decimal(12,3), EXP_DATE date',
            'production_bom_mast' => 'PROCESS_CODE varchar(9), SLNO decimal(3,0), ITEM_CODE varchar(9), UM varchar(3), QTYRECD decimal(12,5), QTYISSUED decimal(12,5), updated_at datetime, LASTUPDATE date',
        ];
        foreach ($tables as $t => $c) {
            $db->statement("DROP TABLE IF EXISTS `$t`");
            $db->statement("CREATE TABLE `$t` ($c)");
        }
        $db->table('item_mast')->insert(['ITEM_CODE' => 'F1', 'ITEM_NAME' => 'Product 1', 'PROD_CODE' => 'P1', 'UM' => 'NOS']);
        $db->table('prod_mast')->insert(['PROD_CODE' => 'P1', 'PROD_NAME' => 'Product', 'PROD_CATG' => 'C']);
        $db->table('prod_catg_mast')->insert(['PROD_CATG' => 'C', 'PROD_CATG_NAME' => 'Churna']);
        $db->table('div_mast')->insert([['DIV_CODE' => 'JH', 'DIV_NAME' => 'JHANSI'], ['DIV_CODE' => 'AG', 'DIV_NAME' => 'AGRA DEPOT']]);
        $db->table('acc_mast')->insert([
            ['ACC_CODE' => 'C1', 'ACC_NAME' => 'Customer', 'DEPOT_FLAG' => null], ['ACC_CODE' => 'D1', 'ACC_NAME' => 'Own depot', 'DEPOT_FLAG' => 1],
            ['ACC_CODE' => 'A1', 'ACC_NAME' => 'AMAZON.IN (SELLER PORTAL)', 'DEPOT_FLAG' => 1],
        ]);
        $bill = function (string $suffix, string $div, string $no, string $date, ?string $party, float $qty, ?string $flag = null, int $headers = 1) use ($db) {
            for ($i = 0; $i < $headers; $i++) {
                $db->table("itemtran_head$suffix")->insert(['ENTITY_CODE' => 'JH', 'DIV_CODE' => $div, 'TCODE' => 'S', 'VRNO' => $no, 'VRDATE' => $date, 'ACC_CODE' => $party, 'VALISSUED' => $qty * 10, 'FLAG' => $flag]);
            }
            $db->table("itemtran_body$suffix")->insert(['ENTITY_CODE' => 'JH', 'DIV_CODE' => $div, 'TCODE' => 'S', 'VRNO' => $no, 'VRDATE' => $date, 'ITEM_CODE' => 'F1', 'QTYISSUED' => $qty, 'VALISSUED' => $qty * 10, 'SCHEME_NO' => $no === 'S3' ? 'X' : null]);
        };
        $bill('', 'JH', 'S1', '2026-11-05', 'C1', 100);
        $bill('', 'AG', 'S1', '2026-11-06', 'C1', 7);           // same number in another depot
        $bill('', 'JH', 'S2', '2026-11-07', 'C1', 20, null, 2); // header saved twice
        $bill('', 'JH', 'S3', '2026-11-30', 'A1', 3);           // Amazon is a customer
        $bill('', 'JH', 'S4', '2026-11-08', 'D1', 1000);        // depot transfer
        $bill('', 'JH', 'S5', '2026-11-09', 'C1', 500, '1');    // cancelled
        $bill('', 'JH', 'S6', '2026-11-10', null, 40);          // no party
        $bill('_25-26', 'JH', 'T1', '2026-02-10', 'C1', 60);
        $bill('', 'JH', 'T1', '2026-02-10', 'C1', 60);          // the same old bill also lies in the current table
        $bill('_25-26', 'JH', 'T2', '2026-07-10', 'C1', 90);    // wrong year in the old table
        $db->table('itemtran_body')->insert(['ENTITY_CODE' => 'BP', 'DIV_CODE' => 'BPJH', 'TCODE' => 'T', 'VRNO' => 'M1', 'VRDATE' => '2026-11-02', 'ITEM_CODE' => 'R1', 'QTYISSUED' => 12]);
        $db->table('gr_itemtran_body')->insert(['DIV_CODE' => 'JH', 'TCODE' => 'G', 'VRNO' => 'G1', 'VRDATE' => '2026-11-12', 'ITEM_CODE' => 'F1', 'QTYRECD' => 5, 'VALRECD' => 50]);
        foreach ([['O1', 'C1', 50, 30, 5], ['O2', 'D1', 900, 0, 0]] as [$no, $party, $o, $x, $c]) {
            $db->table('order_head')->insert(['ENTITY_CODE' => 'JH', 'DIV_CODE' => 'JH', 'TCODE' => 'O', 'VRNO' => $no, 'VRDATE' => '2026-11-01', 'ACC_CODE' => $party]);
            $db->table('order_body')->insert(['ENTITY_CODE' => 'JH', 'DIV_CODE' => 'JH', 'TCODE' => 'O', 'VRNO' => $no, 'VRDATE' => '2026-11-01', 'ITEM_CODE' => 'F1', 'QTYORDER' => $o, 'QTYEXECUTE' => $x, 'QTYCANCELLED' => $c]);
        }
        $db->table('itembal_mast')->insert([
            ['DIV_CODE' => 'JH', 'ACC_YEAR' => '26-27', 'ITEM_CODE' => 'F1', 'YROPQTY' => 100, 'RQTYRECD' => 50, 'RQTYISSUED' => 30, 'EXP_DATE' => '2028-01-01'],
            ['DIV_CODE' => 'JH', 'ACC_YEAR' => '26-27', 'ITEM_CODE' => 'F1', 'YROPQTY' => 10, 'RQTYRECD' => null, 'RQTYISSUED' => null, 'EXP_DATE' => '2026-01-01'],
            ['DIV_CODE' => 'JH', 'ACC_YEAR' => '25-26', 'ITEM_CODE' => 'F1', 'YROPQTY' => 9999, 'RQTYRECD' => 0, 'RQTYISSUED' => 0, 'EXP_DATE' => null],
        ]);
        $db->table('production_bom_mast')->insert([['PROCESS_CODE' => 'X', 'SLNO' => 1, 'ITEM_CODE' => 'F1', 'UM' => 'NOS', 'QTYRECD' => 100, 'QTYISSUED' => 0], ['PROCESS_CODE' => 'X', 'SLNO' => 2, 'ITEM_CODE' => 'R1', 'UM' => 'KG', 'QTYRECD' => 0, 'QTYISSUED' => 9]]);
    }

    public function test_only_real_customer_sales_are_counted_once(): void
    {
        (new ErpSync)->run(false, Carbon::parse('2026-12-31'));
        $ai = DB::connection('ai');

        $this->assertEquals(130, $ai->table('s_sales_item')->where('month', '2026-11')->sum('qty'));
        $check = $ai->table('s_month_check')->where('month', '2026-11')->first();
        $this->assertEquals([1300, 10000, 5000, 400], [$check->sale_value, $check->internal_value, $check->cancelled_value, $check->unmatched_value]);
        $this->assertEquals(60, $ai->table('s_sales_item')->where('month', '2026-02')->sum('qty'), 'An old bill lying in two tables is counted once');
        $this->assertEquals(0, $ai->table('s_sales_item')->where('month', '2026-07')->sum('qty'), 'A wrong date in an old table is not used');
        $this->assertEquals(30, $ai->table('s_sales_item')->where('month', '2026-11')->sum('scheme_value'));

        $stock = $ai->table('s_stock')->where('item', 'F1')->first();
        $this->assertEquals([130, 10], [$stock->qty, $stock->expired]);
        $order = $ai->table('s_orders')->first();
        $this->assertEquals([50, 30, 5], [$order->ordered, $order->executed, $order->cancelled]);
        $this->assertEquals(5, $ai->table('s_returns')->sum('qty'));
        $this->assertEquals(1, $ai->table('s_table_check')->where('tbl', 'itemtran_body_25-26')->value('outside'));
        $this->assertSame('1', $ai->table('s_meta')->where('key', 'complete')->value('value'));

        // Running again must not add the same months a second time.
        (new ErpSync)->run(false, Carbon::parse('2026-12-31'));
        $this->assertEquals(130, DB::connection('ai')->table('s_sales_item')->where('month', '2026-11')->sum('qty'));
    }

    public function test_an_older_copy_with_missing_years_is_calculated_from_its_last_day(): void
    {
        config(['ai.first_year' => 2020]);
        Carbon::setTestNow('2027-02-20');
        (new ErpSync)->run();
        $meta = DB::connection('ai')->table('s_meta')->pluck('value', 'key');
        $this->assertSame('2026-11-30', $meta['synced_on']);
        $this->assertStringContainsString('before 25-26 were not found', $meta['data_note']);
        $this->assertEquals('2025-04', DB::connection('ai')->table('s_synced')->min('month'));

        // Moving to another server must read every month again.
        DB::connection('ai')->table('s_sales_item')->update(['qty' => 1]);
        DB::connection('ai')->table('s_meta')->where('key', 'source')->update(['value' => 'another database']);
        (new ErpSync)->run();
        $this->assertEquals(60, DB::connection('ai')->table('s_sales_item')->where('month', '2026-02')->sum('qty'));
        Carbon::setTestNow();
    }

    public function test_doctor_finds_the_tables(): void
    {
        config(['ai.database' => $this->file]);
        $this->artisan('ai:doctor')->expectsOutputToContain('Ready')->assertExitCode(0);
        DB::connection('erp_write')->statement('DROP TABLE acc_mast');
        $this->artisan('ai:doctor')->expectsOutputToContain('acc_mast')->assertExitCode(1);
    }

    public function test_erp_connection_cannot_write(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::connection('erp')->table('item_mast')->insert(['ITEM_CODE' => 'BAD']);
    }
}
