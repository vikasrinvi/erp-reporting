<?php

namespace App\Http\Controllers;

use App\Services\Ai\Assistant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AiController extends Controller
{
    private array $summary = [];

    public function __construct()
    {
        $this->middleware(function (Request $request, Closure $next) {
            $allowed = config('ai.allowed_emails');
            abort_if($allowed && ! in_array(strtolower((string) $request->user()?->email), $allowed, true), 403, 'You do not have access to AI & Analytics.');
            if (! $this->ready()) {
                return response()->view('ai.setup');
            }
            $this->summary = $this->db()->table('r_summary')->pluck('value', 'key')->all();
            $meta = $this->db()->table('s_meta')->pluck('value', 'key')->all();
            view()->share(['summary' => $this->summary, 'meta' => $meta]);

            return $next($request);
        });
    }

    private function db()
    {
        return DB::connection('ai');
    }

    private function ready(): bool
    {
        return file_exists(config('database.connections.ai.database'))
            && $this->db()->getSchemaBuilder()->hasTable('r_summary');
    }

    public function index()
    {
        $months = $this->db()->table('r_sales_month')->orderBy('month')->get();
        $actual = $months->where('kind', 'actual')->values();
        $last12 = $actual->slice(-12)->sum('value');
        $prev12 = $actual->count() >= 24 ? $actual->slice(-24, 12)->sum('value') : 0;

        return view('ai.index', [
            'months' => $months,
            'last12' => $last12,
            'growth' => $prev12 > 0 ? $last12 / $prev12 - 1 : null,
            'status' => $this->db()->table('r_plan')->selectRaw('status, COUNT(*) n, SUM(risk_value) risk')->groupBy('status')->get()->keyBy('status'),
            'urgent' => $this->db()->table('r_plan')->whereIn('status', ['Make now', 'Make this month'])->orderBy('priority')->limit(6)->get(),
            'short' => $this->db()->table('r_material')->where('short', '>', 0)->count(),
            'risk' => $this->db()->table('r_party')->where('segment', 'At risk')->orderByDesc('value_at_risk')->limit(6)->get(),
            'riskTotal' => $this->db()->table('r_party')->where('segment', 'At risk')->selectRaw('COUNT(*) n, SUM(value_at_risk) v')->first(),
            'accuracy' => $this->db()->table('r_accuracy')->where('method', 'best_pick')->value('error'),
        ]);
    }

    public function production(Request $request)
    {
        $q = $this->db()->table('r_plan');
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('item', 'like', "%$s%"));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
        }
        if ($request->filled('category')) {
            $q->where('category', $request->input('category'));
        }
        $q->orderBy('priority');
        if ($request->input('export') === 'csv') {
            return $this->csv('production_plan', [
                'priority' => 'Priority', 'item' => 'Item code', 'name' => 'Product', 'category' => 'Category', 'um' => 'Unit', 'stock' => 'Usable stock',
                'need_30' => 'Need next 30 days', 'need_90' => 'Need next 90 days', 'run_out' => 'Runs out on', 'make_qty' => 'Suggested quantity',
                'status' => 'Status', 'confidence' => 'Confidence', 'error' => 'Past error',
            ], $q->get());
        }

        return view('ai.production', [
            'rows' => $q->paginate(25)->withQueryString(),
            'status' => $this->db()->table('r_plan')->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'categories' => $this->db()->table('r_plan')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function materials(Request $request)
    {
        $q = $this->db()->table('r_material');
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('item', 'like', "%$s%"));
        }
        if ($request->boolean('short')) {
            $q->where('short', '>', 0);
        }
        $q->orderByRaw('short > 0 DESC, short / MAX(need, 0.0001) DESC, need DESC');
        if ($request->input('export') === 'csv') {
            return $this->csv('material_need', ['item' => 'Item code', 'name' => 'Material', 'um' => 'Unit', 'need' => 'Needed', 'stock' => 'Usable stock', 'short' => 'Short by', 'products' => 'Used in products', 'unit_check' => 'Check unit (1 = yes)'], $q->get());
        }

        return view('ai.materials', [
            'rows' => $q->paginate(25)->withQueryString(),
            'short' => $this->db()->table('r_material')->where('short', '>', 0)->count(),
            'total' => $this->db()->table('r_material')->count(),
        ]);
    }

    public function product(string $item)
    {
        $p = $this->db()->table('r_plan')->where('item', $item)->first();
        abort_unless($p, 404);

        return view('ai.product', [
            'p' => $p,
            'history' => $this->db()->table('s_sales_item')->where('item', $item)->where('month', '<=', $this->summary['last_month'])
                ->selectRaw('month, SUM(qty) qty')->groupBy('month')->orderBy('month')->get(),
            'forecast' => $this->db()->table('r_forecast')->where('item', $item)->orderBy('month')->get(),
            'depots' => $this->db()->table('r_depot_plan as d')->leftJoin('s_div as n', 'n.code', '=', 'd.div')->where('d.item', $item)
                ->select('d.*', 'n.name')->orderByDesc('share')->get(),
            'materials' => $this->db()->table('r_product_material as l')->join('r_material as m', 'm.item', '=', 'l.material')->where('l.item', $item)
                ->select('m.*', 'l.need as product_need')->orderByDesc('m.short')->get(),
            'orders' => $this->db()->table('s_orders')->where('item', $item)->selectRaw('SUM(ordered) o, SUM(executed) x')->first(),
            'returns' => $this->db()->table('s_returns')->where('item', $item)->where('month', '>', $this->yearAgo())->sum('qty'),
        ]);
    }

    public function sales()
    {
        $plan = fn () => $this->db()->table('r_plan')->whereNotNull('growth')->whereIn('abc', ['A', 'B']);

        return view('ai.sales', [
            'months' => $this->db()->table('r_sales_month')->orderBy('month')->get(),
            'depots' => $this->db()->table('r_depot as d')->leftJoin('s_div as n', 'n.code', '=', 'd.div')->select('d.*', 'n.name')->orderByDesc('last_12m')->get(),
            'categories' => $this->db()->table('r_category')->orderByDesc('last_12m')->get(),
            'top' => $this->db()->table('r_plan')->orderByDesc('value_12m')->limit(10)->get(),
            'falling' => $plan()->where('growth', '<', 0)->orderBy('growth')->limit(10)->get(),
            'growing' => $plan()->where('growth', '>', 0)->orderByDesc('growth')->limit(10)->get(),
            'unusual' => $this->db()->table('r_unusual')->orderByRaw('ABS(score) DESC')->limit(10)->get(),
            'dead' => $this->db()->table('r_dead_stock')->orderBy('last_sale')->limit(15)->get(),
            'deadCount' => $this->db()->table('r_dead_stock')->count(),
            'orders' => $this->db()->table('s_orders')->where('month', '<=', $this->summary['last_month'])->selectRaw('SUM(ordered) o, SUM(executed) x, SUM(cancelled) c')->first(),
        ]);
    }

    public function marketing(Request $request)
    {
        $q = $this->db()->table('r_party');
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('city', 'like', "%$s%"));
        }
        if ($request->filled('segment')) {
            $q->where('segment', $request->input('segment'));
        }
        $q->orderByDesc('value_at_risk')->orderByDesc('last_12m');
        if ($request->input('export') === 'csv') {
            return $this->csv('parties', ['party' => 'Code', 'name' => 'Party', 'city' => 'City', 'state' => 'State', 'segment' => 'Group', 'last_12m' => 'Last 12 months', 'growth' => 'Growth', 'months_since' => 'Months since last bill', 'reason' => 'Reason'], $q->get());
        }
        $rows = $q->paginate(20)->withQueryString();

        return view('ai.marketing', [
            'rows' => $rows,
            'suggest' => $this->db()->table('r_suggest')->whereIn('party', collect($rows->items())->pluck('party'))->orderByDesc('score')->get()->groupBy('party'),
            'segments' => $this->db()->table('r_party')->selectRaw('segment, COUNT(*) n, SUM(last_12m) v')->groupBy('segment')->get()->keyBy('segment'),
            'schemes' => $this->db()->table('r_scheme')->orderByDesc('scheme_value_12m')->limit(12)->get(),
        ]);
    }

    public function accuracy()
    {
        return view('ai.accuracy', [
            'methods' => $this->db()->table('r_accuracy')->get()->keyBy('method'),
            'ahead' => $this->db()->table('r_accuracy_ahead')->orderBy('months_ahead')->get(),
            'months' => $this->db()->table('r_accuracy_month')->orderBy('month')->get(),
            'confidence' => $this->db()->table('r_plan')->selectRaw('confidence, COUNT(*) n, SUM(value_12m) v')->groupBy('confidence')->get()->keyBy('confidence'),
        ]);
    }

    public function check()
    {
        return view('ai.check', [
            'months' => $this->db()->table('s_month_check')->orderByDesc('month')->limit(24)->get(),
            'tables' => $this->db()->table('s_table_check')->get(),
            'log' => $this->db()->table('s_log')->get(),
            'stock' => $this->db()->table('r_plan')->orderByDesc('value_12m')->limit(10)->get(),
            'returns' => $this->db()->table('s_returns')->where('month', '>', $this->yearAgo())->selectRaw('SUM(qty) q, SUM(value) v')->first(),
            'noRecipe' => $this->db()->table('r_plan')->where('has_recipe', 0)->count(),
        ]);
    }

    public function assistant()
    {
        return view('ai.assistant', ['examples' => Assistant::EXAMPLES]);
    }

    public function ask(Request $request, Assistant $assistant)
    {
        $data = $request->validate(['question' => 'required|string|max:300']);

        return response()->json($assistant->answer($data['question']));
    }

    private function yearAgo(): string
    {
        return date('Y-m', strtotime($this->summary['last_month'].'-01 -12 months'));
    }

    private function csv(string $name, array $columns, $rows)
    {
        return response()->streamDownload(function () use ($columns, $rows) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF"); // lets Excel show Hindi correctly
            fputcsv($f, array_values($columns));
            foreach ($rows as $r) {
                fputcsv($f, array_map(function ($c) use ($r) {
                    $v = $r->$c;
                    if (is_float($v)) {
                        return round($v, 3);
                    }
                    // Text beginning with these signs would run as a formula in Excel.
                    return is_string($v) && preg_match('/^[=+\-@\t]/', $v) ? "'".$v : $v;
                }, array_keys($columns)));
            }
            fclose($f);
        }, $name.'_'.date('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
