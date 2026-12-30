<?php

namespace App\Services\Ai;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Free assistant for Hindi, English and Hinglish questions.
 *
 * It compares the question with example questions (letter-group matching, a basic language technique),
 * then runs one approved read-only query. It cannot invent a number, and nothing leaves this computer.
 */
class Assistant
{
    public const EXAMPLES = [
        'What should we make now?', 'इस महीने क्या बनाना है?', 'Which materials are short?', 'कौन सा माल खत्म होने वाला है?',
        'Which products are falling?', 'Which parties may stop buying?', 'Kis depot ki sale sabse zyada hai?', 'How accurate is the forecast?',
    ];

    private const INTENTS = [
        'make' => ['what should we make now', 'what to produce this month', 'production plan', 'which product to manufacture first', 'suggested production quantity', 'kya banana hai', 'is mahine kya banaye', 'production me kya banana chahiye', 'इस महीने क्या बनाना है', 'अभी क्या बनाएं', 'उत्पादन योजना'],
        'runout' => ['which products will run out', 'what stock is finishing', 'stock out risk', 'low stock products', 'kaun sa maal khatam hone wala hai', 'kiska stock kam hai', 'stock khatam', 'कौन सा माल खत्म होने वाला है', 'किसका स्टॉक कम है', 'स्टॉक खत्म'],
        'product' => ['forecast of product', 'how much will sell next month', 'demand of', 'details of product', 'stock of', 'next month requirement', 'kitna bikega', 'agle mahine ki demand', 'ka stock kitna hai', 'कितना बिकेगा', 'अगले महीने की मांग', 'का स्टॉक कितना है'],
        'material' => ['which materials are short', 'raw material shortage', 'which herbs to buy', 'packing material needed', 'what to purchase', 'kaun sa raw material kam hai', 'kya kharidna hai', 'jadi buti kitni chahiye', 'कौन सा कच्चा माल कम है', 'क्या खरीदना है', 'कौन सी जड़ी बूटी चाहिए'],
        'product_material' => ['materials needed for product', 'what is needed to make', 'raw material for', 'banane me kya lagega', 'ke liye kya material chahiye', 'बनाने में क्या लगेगा', 'के लिए क्या सामग्री चाहिए'],
        'over' => ['which products have too much stock', 'excess stock', 'overstock', 'zyada stock kiska hai', 'extra maal', 'किसका स्टॉक ज्यादा है', 'ज्यादा स्टॉक'],
        'dead' => ['stock not selling', 'non moving stock', 'dead stock', 'slow moving', 'jo maal nahi bik raha', 'जो माल नहीं बिक रहा', 'बंद स्टॉक'],
        'expiry' => ['which stock will expire', 'near expiry stock', 'expired stock', 'kaun sa maal expire hoga', 'expiry', 'कौन सा माल एक्सपायर होगा', 'एक्सपायरी'],
        'top' => ['top selling products', 'best products', 'highest sale product', 'sabse zyada bikne wala product', 'sabse jyada kya bikta hai', 'सबसे ज्यादा बिकने वाला उत्पाद', 'सबसे ज्यादा क्या बिकता है'],
        'falling' => ['which products are falling', 'declining products', 'products with decreasing sale', 'kis product ki sale gir rahi hai', 'sale kam ho rahi hai', 'किस उत्पाद की बिक्री गिर रही है', 'बिक्री कम हो रही है'],
        'growing' => ['which products are growing', 'fastest growing product', 'kis product ki sale badh rahi hai', 'किस उत्पाद की बिक्री बढ़ रही है'],
        'total' => ['what is the total sale', 'sales last month', 'how is business', 'sales of last year', 'kul bikri kitni hai', 'pichhle mahine ki sale', 'कुल बिक्री कितनी है', 'पिछले महीने की बिक्री'],
        'depot' => ['which depot is best', 'depot wise sale', 'depot performance', 'sale of depot', 'kis depot ki sale sabse zyada hai', 'depot ki sale', 'किस डिपो की बिक्री सबसे ज्यादा है', 'डिपो की बिक्री'],
        'risk' => ['which parties may stop buying', 'customers at risk', 'distributors decreasing purchase', 'kaun si party kharidna band kar sakti hai', 'kis party ki kharid kam ho rahi hai', 'कौन सी पार्टी खरीदना बंद कर सकती है', 'किस पार्टी की खरीद कम हो रही है'],
        'inactive' => ['which parties stopped buying', 'inactive parties', 'inactive distributors', 'kis party ne kharidna band kar diya', 'किस पार्टी ने खरीदना बंद कर दिया'],
        'top_party' => ['top parties', 'biggest customers', 'best distributors', 'sabse badi party', 'सबसे बड़ी पार्टी', 'बड़े ग्राहक'],
        'suggest' => ['what can we sell to party', 'which products to suggest to party', 'party ko kya beche', 'पार्टी को क्या बेचें'],
        'scheme' => ['which scheme worked', 'scheme result', 'effect of scheme', 'which scheme gave benefit', 'scheme ka fayda', 'कौन सी स्कीम सफल रही', 'स्कीम का फायदा'],
        'unusual' => ['anything unusual', 'unusual sales', 'sudden change in sales', 'kuch ajeeb hai kya', 'achanak badlav', 'कुछ असामान्य है क्या', 'अचानक बदलाव'],
        'accuracy' => ['how accurate is the forecast', 'can i trust the forecast', 'ai accuracy', 'forecast kitna sahi hai', 'पूर्वानुमान कितना सही है'],
        'returns' => ['how much was returned', 'goods return', 'which product returned most', 'kitna maal wapas aaya', 'कितना माल वापस आया'],
        'orders' => ['pending orders', 'orders not completed', 'unfilled orders', 'kaun se order baki hai', 'कौन से ऑर्डर बाकी हैं'],
    ];

    private const STOP = ['the', 'and', 'for', 'demo', 'depot', 'pvt', 'ltd', 'shree', 'with', 'new'];

    private bool $hi = false;

    private function db()
    {
        return DB::connection('ai');
    }

    public function answer(string $question): array
    {
        $text = $this->clean($question);
        $this->hi = (bool) preg_match('/\p{Devanagari}/u', $question)
            || (bool) preg_match('/\b(kya|kaun|kis|kitn\w+|hai|kiska|sabse|mahine|batao|chahiye|ki|ka|ko|ke|wala|wale|maal|raha|rahi)\b/', $text);
        $products = $this->findProducts($text);
        $depots = $this->findDepots($text);
        $party = $this->findParty($text);
        $scores = $this->scores($this->without($text, array_merge($products['words'], $depots['words'], $party['words'])));
        $best = array_key_first($scores);
        $score = $scores[$best] ?? 0;

        // A named product, depot or party tells us what the question is about.
        if ($products['items']) {
            $wantsMaterial = max($scores['product_material'], $scores['material']) > max($scores['product'], .3);
            [$best, $score] = [$wantsMaterial ? 'product_material' : 'product', 1];
        } elseif ($party['code']) {
            [$best, $score] = ['suggest', 1];
        } elseif ($depots['codes']) {
            [$best, $score] = ['depot', 1];
        }

        if ($score < .34) {
            return $this->unsure($question, array_slice(array_keys($scores), 0, 3));
        }
        $reply = $this->{'on'.str_replace('_', '', ucwords($best, '_'))}($products['items'], $depots['codes'], $party['code']);

        return $reply + ['table' => null, 'link' => null, 'understood' => true, 'source' => $this->t('Data up to ', 'डेटा: ').Fmt::month($this->sum('last_month')).$this->t('', ' तक')];
    }

    // ------------------------------------------------------------- understanding

    private function clean(string $s): string
    {
        $s = mb_strtolower($s);

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $s)));
    }

    private function grams(string $s): array
    {
        $out = [];
        foreach (explode(' ', $s) as $w) {
            $w = " $w ";
            $n = mb_strlen($w);
            for ($i = 0; $i <= $n - 3; $i++) {
                $g = mb_substr($w, $i, 3);
                $out[$g] = ($out[$g] ?? 0) + 1;
            }
        }

        return $out;
    }

    private function scores(string $text): array
    {
        $docs = $df = [];
        foreach (self::INTENTS as $intent => $list) {
            foreach ($list as $e) {
                $g = $this->grams($this->clean($e));
                $docs[] = [$intent, $g];
                foreach ($g as $k => $_) {
                    $df[$k] = ($df[$k] ?? 0) + 1;
                }
            }
        }
        $n = count($docs);
        $weigh = function (array $g) use ($df, $n) {
            foreach ($g as $k => $c) {
                $g[$k] = $c * log(1 + $n / ($df[$k] ?? .5));
            }

            return $g;
        };
        $len = fn ($v) => sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));
        $q = $weigh($this->grams($text));
        $ql = $len($q);
        $out = array_fill_keys(array_keys(self::INTENTS), 0.0);
        foreach ($docs as [$intent, $g]) {
            $d = $weigh($g);
            $dot = 0;
            foreach ($q as $k => $v) {
                $dot += $v * ($d[$k] ?? 0);
            }
            $out[$intent] = max($out[$intent], $ql > 0 ? $dot / $ql / $len($d) : 0);
        }
        arsort($out);

        return $out;
    }

    private function without(string $text, array $words): string
    {
        return implode(' ', array_diff(explode(' ', $text), $words));
    }

    /** Matches the words of the question with a list of names. Rare words count more. */
    private function matchNames(string $text, Collection $rows, callable $name): array
    {
        static $common = null;
        $common ??= array_flip(array_merge(self::STOP, explode(' ', $this->clean(implode(' ', array_merge(...array_values(self::INTENTS)))))));
        $words = array_values(array_filter(explode(' ', $text), fn ($w) => ! isset($common[$w]) && (mb_strlen($w) >= 3 || is_numeric($w))));
        if (! $words) {
            return [[], []];
        }
        $tokens = $df = [];
        foreach ($rows as $k => $r) {
            $tokens[$k] = array_unique(explode(' ', $this->clean($name($r))));
            foreach ($tokens[$k] as $t) {
                $df[$t] = ($df[$t] ?? 0) + 1;
            }
        }
        $n = max(1, count($rows));
        $hit = [];   // question word => tokens it may stand for (one spelling mistake is allowed)
        foreach ($words as $w) {
            foreach ($df as $t => $_) {
                $t = (string) $t;
                $max = max(mb_strlen($w), mb_strlen($t));
                if ($w === $t || ($max >= 6 && ! is_numeric($w) && preg_match('/^[a-z]+$/', $w.$t) && levenshtein($w, $t) <= ($max >= 9 ? 2 : 1))) {
                    $hit[$w][] = $t;
                }
            }
        }
        $score = [];
        foreach ($tokens as $k => $ts) {
            $s = 0;
            $wordHit = false;
            foreach ($hit as $w => $cands) {
                if (array_intersect($cands, array_map('strval', $ts))) {
                    $t = array_values(array_intersect($cands, array_map('strval', $ts)))[0];
                    $s += log(1 + $n / $df[$t]);
                    $wordHit = $wordHit || ! is_numeric($w);
                }
            }
            if ($s > 0 && $wordHit) {
                $score[$k] = $s;
            }
        }
        if (! $score) {
            return [[], []];
        }
        $top = max($score);

        return [array_keys(array_filter($score, fn ($s) => $s >= $top - 1e-9)), array_map('strval', array_keys($hit))];
    }

    private function findProducts(string $text): array
    {
        $rows = $this->db()->table('r_plan as p')->leftJoin('s_item as i', 'i.code', '=', 'p.item')->orderByDesc('value_12m')->get(['p.item', 'p.name', 'i.hindi', 'i.prod_name', 'p.category']);
        [$keys, $words] = $this->matchNames($text, $rows, fn ($r) => "$r->item $r->name $r->hindi $r->prod_name");
        // A word shared by a large part of the list (for example "churna") does not name a product.
        if (count($keys) > max(12, count($rows) * .1)) {
            return ['items' => [], 'words' => []];
        }

        return ['items' => array_map(fn ($k) => $rows[$k]->item, array_slice($keys, 0, 8)), 'words' => $words];
    }

    private function findDepots(string $text): array
    {
        $rows = $this->db()->table('s_div as d')->join('r_depot as r', 'r.div', '=', 'd.code')->get(['d.code', 'd.name']);
        [$keys, $words] = $this->matchNames($text, $rows, fn ($r) => $r->name);

        return count($keys) === count($rows) && count($rows) > 1 ? ['codes' => [], 'words' => []] : ['codes' => array_map(fn ($k) => $rows[$k]->code, $keys), 'words' => $words];
    }

    private function findParty(string $text): array
    {
        $rows = $this->db()->table('r_party')->orderByDesc('last_12m')->get(['party', 'name']);
        [$keys, $words] = $this->matchNames($text, $rows, fn ($r) => "$r->party $r->name");

        return count($keys) === 1 ? ['code' => $rows[$keys[0]]->party, 'words' => $words] : ['code' => null, 'words' => []];
    }

    private function unsure(string $question, array $intents): array
    {
        $this->db()->statement('CREATE TABLE IF NOT EXISTS a_unanswered (at TEXT, question TEXT)');
        $this->db()->table('a_unanswered')->insert(['at' => now()->toDateTimeString(), 'question' => $question]);

        return [
            'understood' => false,
            'text' => $this->t("I don't have an answer for that. I can answer set questions about production, stock, sales and parties. Did you mean one of these?", 'मेरे पास इसका उत्तर नहीं है। मैं उत्पादन, स्टॉक, बिक्री और पार्टियों के तय सवालों के उत्तर दे सकता हूँ। क्या आप इनमें से कुछ पूछ रहे हैं?'),
            'suggest' => array_map(fn ($i) => $this->hi ? collect(self::INTENTS[$i])->first(fn ($e) => preg_match('/\p{Devanagari}/u', $e)) : ucfirst(self::INTENTS[$i][0]), $intents),
            'table' => null, 'link' => null, 'source' => null,
        ];
    }

    // ------------------------------------------------------------- answers

    private function t(string $en, string $hi): string
    {
        return $this->hi ? $hi : $en;
    }

    private function sum(string $key): ?string
    {
        return $this->db()->table('r_summary')->where('key', $key)->value('value');
    }

    private function table(array $head, iterable $rows): array
    {
        return ['head' => $head, 'rows' => collect($rows)->values()->all()];
    }

    private function onMake(): array
    {
        $q = fn () => $this->db()->table('r_plan')->whereIn('status', ['Make now', 'Make this month'])->where('make_qty', '>', 0);
        $rows = $q()->orderBy('priority')->limit(8)->get();
        $now = $q()->where('status', 'Make now')->count();
        $all = $q()->count();
        if (! $all) {
            return ['text' => $this->t('No product needs urgent production by this plan.', 'इस योजना के अनुसार किसी उत्पाद को तुरंत बनाने की जरूरत नहीं है।'), 'link' => route('ai.production')];
        }

        return [
            'text' => $this->t("$all products need production; $now of them now. Start with {$rows[0]->name}.", "$all उत्पाद बनाने हैं, जिनमें से $now अभी। शुरुआत {$rows[0]->name} से करें।"),
            'table' => $this->table([$this->t('Product', 'उत्पाद'), $this->t('Stock', 'स्टॉक'), $this->t('Runs out', 'कब खत्म'), $this->t('Make', 'बनाएं')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->stock), Fmt::date($r->run_out), Fmt::num($r->make_qty)." $r->um"])),
            'link' => route('ai.production'),
        ];
    }

    private function onRunout(): array
    {
        $rows = $this->db()->table('r_plan')->whereNotNull('run_out')->orderBy('days_left')->orderByDesc('risk_value')->limit(8)->get();
        $n = $this->db()->table('r_plan')->whereNotNull('run_out')->where('days_left', '<=', 30)->count();

        return [
            'text' => $this->t("$n products may run out in the next 30 days.", "अगले 30 दिनों में $n उत्पाद खत्म हो सकते हैं।"),
            'table' => $this->table([$this->t('Product', 'उत्पाद'), $this->t('Stock', 'स्टॉक'), $this->t('30-day need', '30 दिन की जरूरत'), $this->t('Runs out', 'कब खत्म')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->stock), Fmt::num($r->need_30), Fmt::date($r->run_out)])),
            'link' => route('ai.production'),
        ];
    }

    private function onProduct(array $items): array
    {
        if (! $items) {
            return ['text' => $this->t('Please add the product name, for example: "stock of Chyawanprash".', 'कृपया उत्पाद का नाम भी लिखें, जैसे: "च्यवनप्राश का स्टॉक"।')];
        }
        $rows = $this->db()->table('r_plan')->whereIn('item', $items)->orderBy('priority')->get();
        $r = $rows[0];
        $text = $rows->count() === 1
            ? $this->t("$r->name: ".Fmt::num($r->need_30)." $r->um expected to sell in the next 30 days. Usable stock is ".Fmt::num($r->stock).($r->run_out ? ', enough until about '.Fmt::date($r->run_out) : '').'. Suggested production: '.Fmt::num($r->make_qty).'.',
                "$r->name: अगले 30 दिनों में लगभग ".Fmt::num($r->need_30)." $r->um बिकने का अनुमान है। उपलब्ध स्टॉक ".Fmt::num($r->stock).' है'.($r->run_out ? ', जो लगभग '.Fmt::date($r->run_out).' तक चलेगा' : '').'। सुझाया गया उत्पादन: '.Fmt::num($r->make_qty).'।')
            : $this->t($rows->count().' products match that name.', 'इस नाम के '.$rows->count().' उत्पाद मिले।');

        return [
            'text' => $text,
            'table' => $this->table([$this->t('Product', 'उत्पाद'), $this->t('Stock', 'स्टॉक'), $this->t('30-day need', '30 दिन की जरूरत'), $this->t('90-day need', '90 दिन की जरूरत'), $this->t('Make', 'बनाएं')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->stock), Fmt::num($r->need_30), Fmt::num($r->need_90), Fmt::num($r->make_qty)])),
            'link' => route('ai.product', $r->item),
        ];
    }

    private function onMaterial(): array
    {
        $q = fn () => $this->db()->table('r_material')->where('short', '>', 0);
        $n = $q()->count();
        $rows = $q()->orderByRaw('short / MAX(need, 0.0001) DESC, need DESC')->limit(8)->get();

        return [
            'text' => $n ? $this->t("$n materials are short for the suggested production.", "सुझाए गए उत्पादन के लिए $n सामग्री कम हैं।") : $this->t('No material shortage was found for the suggested production.', 'सुझाए गए उत्पादन के लिए किसी सामग्री की कमी नहीं मिली।'),
            'table' => $n ? $this->table([$this->t('Material', 'सामग्री'), $this->t('Needed', 'जरूरत'), $this->t('Stock', 'स्टॉक'), $this->t('Short by', 'कमी')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->need, 1)." $r->um", Fmt::num($r->stock, 1), Fmt::num($r->short, 1)])) : null,
            'link' => route('ai.materials'),
        ];
    }

    private function onProductMaterial(array $items): array
    {
        if (! $items) {
            return $this->onMaterial();
        }
        $name = $this->db()->table('r_plan')->where('item', $items[0])->value('name');
        $rows = $this->db()->table('r_product_material as l')->join('r_material as m', 'm.item', '=', 'l.material')->where('l.item', $items[0])->orderByDesc('m.short')->limit(12)->get(['m.name', 'm.um', 'l.need', 'm.stock', 'm.short']);
        if ($rows->isEmpty()) {
            return ['text' => $this->t("No material need for $name. It is either not in the plan or has no recipe in the ERP.", "$name के लिए सामग्री नहीं मिली। यह योजना में नहीं है या ERP में इसकी रेसिपी नहीं है।"), 'link' => route('ai.product', $items[0])];
        }

        return [
            'text' => $this->t("Materials for the suggested quantity of $name:", "$name की सुझाई गई मात्रा के लिए सामग्री:"),
            'table' => $this->table([$this->t('Material', 'सामग्री'), $this->t('Needed', 'जरूरत'), $this->t('Total stock', 'कुल स्टॉक'), $this->t('Overall', 'स्थिति')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->need, 1)." $r->um", Fmt::num($r->stock, 1), $r->short > 0 ? $this->t('Short', 'कम') : $this->t('OK', 'ठीक')])),
            'link' => route('ai.product', $items[0]),
        ];
    }

    private function onOver(): array
    {
        $q = fn () => $this->db()->table('r_plan')->where('status', 'Too much stock');
        $rows = $q()->orderByRaw('stock * price DESC')->limit(8)->get();
        $value = $q()->selectRaw('SUM(MAX(0, stock - need_90) * price) v')->value('v');

        return [
            'text' => $this->t($q()->count().' products have more than 6 months of stock. Stock beyond 90 days is worth about '.Fmt::money($value).' at sale value.', $q()->count().' उत्पादों का स्टॉक 6 महीने से ज्यादा का है। 90 दिन से अधिक का स्टॉक बिक्री मूल्य पर लगभग '.Fmt::money($value).' का है।'),
            'table' => $this->table([$this->t('Product', 'उत्पाद'), $this->t('Stock', 'स्टॉक'), $this->t('90-day need', '90 दिन की जरूरत')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->stock), Fmt::num($r->need_90)])),
            'link' => route('ai.production', ['status' => 'Too much stock']),
        ];
    }

    private function onDead(): array
    {
        $rows = $this->db()->table('r_dead_stock')->orderByDesc('stock')->limit(8)->get();
        $n = $this->db()->table('r_dead_stock')->count();

        return [
            'text' => $this->t("$n products have stock but no sale in the last 12 months.", "$n उत्पादों का स्टॉक है, लेकिन 12 महीने से बिक्री नहीं हुई।"),
            'table' => $n ? $this->table([$this->t('Product', 'उत्पाद'), $this->t('Stock', 'स्टॉक'), $this->t('Last sale', 'आखिरी बिक्री')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->stock)." $r->um", Fmt::month($r->last_sale)])) : null,
            'link' => route('ai.sales'),
        ];
    }

    private function onExpiry(): array
    {
        $rows = $this->db()->table('r_plan')->whereRaw('near_expiry + expired > 0')->orderByRaw('(near_expiry + expired) * price DESC')->limit(8)->get();

        return [
            'text' => $rows->isEmpty() ? $this->t('No expired or near-expiry stock was found.', 'एक्सपायर या जल्द एक्सपायर होने वाला स्टॉक नहीं मिला।') : $this->t('Largest expired or near-expiry stock (next 90 days):', 'एक्सपायर या अगले 90 दिनों में एक्सपायर होने वाला सबसे ज्यादा स्टॉक:'),
            'table' => $rows->isEmpty() ? null : $this->table([$this->t('Product', 'उत्पाद'), $this->t('Expired', 'एक्सपायर'), $this->t('Within 90 days', '90 दिन में')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->expired), Fmt::num($r->near_expiry)])),
        ];
    }

    private function productSales(string $en, string $hi, $rows): array
    {
        return [
            'text' => $this->t($en, $hi),
            'table' => $this->table([$this->t('Product', 'उत्पाद'), $this->t('Last 12 months', 'पिछले 12 महीने'), $this->t('Last 3 months vs last year', 'पिछले 3 महीने बनाम पिछला साल')], $rows->map(fn ($r) => [$r->name, Fmt::money($r->value_12m), Fmt::pct($r->growth, true)])),
            'link' => route('ai.sales'),
        ];
    }

    private function onTop(): array
    {
        return $this->productSales('Top products by sale value in the last 12 months:', 'पिछले 12 महीनों में सबसे ज्यादा बिकने वाले उत्पाद:', $this->db()->table('r_plan')->orderByDesc('value_12m')->limit(8)->get());
    }

    private function onFalling(): array
    {
        return $this->productSales('Important products with the largest fall:', 'मुख्य उत्पाद जिनकी बिक्री सबसे ज्यादा गिरी:', $this->db()->table('r_plan')->whereIn('abc', ['A', 'B'])->where('growth', '<', 0)->orderBy('growth')->limit(8)->get());
    }

    private function onGrowing(): array
    {
        return $this->productSales('Important products growing the fastest:', 'मुख्य उत्पाद जिनकी बिक्री सबसे तेजी से बढ़ी:', $this->db()->table('r_plan')->whereIn('abc', ['A', 'B'])->where('growth', '>', 0)->orderByDesc('growth')->limit(8)->get());
    }

    private function onTotal(): array
    {
        $m = $this->db()->table('r_sales_month')->where('kind', 'actual')->orderByDesc('month')->limit(24)->get();
        $year = $m->take(12)->sum('value');
        $before = $m->count() === 24 ? $m->slice(12)->sum('value') : 0;
        $g = $before > 0 ? $year / $before - 1 : null;
        $last = $m[0];
        $same = $m[12] ?? null;
        $gm = $same && $same->value > 0 ? $last->value / $same->value - 1 : null;

        return [
            'text' => $this->t(Fmt::month($last->month).' sale was '.Fmt::money($last->value).' ('.Fmt::pct($gm, true).' vs last year). The last 12 months total '.Fmt::money($year).' ('.Fmt::pct($g, true).').',
                Fmt::month($last->month).' की बिक्री '.Fmt::money($last->value).' रही (पिछले साल से '.Fmt::pct($gm, true).')। पिछले 12 महीनों की कुल बिक्री '.Fmt::money($year).' है ('.Fmt::pct($g, true).')।'),
            'table' => $this->table([$this->t('Month', 'महीना'), $this->t('Sale', 'बिक्री')], $m->take(6)->map(fn ($r) => [Fmt::month($r->month), Fmt::money($r->value)])),
            'link' => route('ai.sales'),
        ];
    }

    private function onDepot(array $items, array $depots): array
    {
        $rows = $this->db()->table('r_depot as d')->leftJoin('s_div as n', 'n.code', '=', 'd.div')->when($depots, fn ($q) => $q->whereIn('d.div', $depots))->orderByDesc('last_12m')->limit(10)->get(['d.*', 'n.name']);
        $a = $rows[0];
        $name = $a->name ?? $a->div;

        return [
            'text' => $depots
                ? $this->t("$name: ".Fmt::money($rows->sum('last_12m')).' in the last 12 months.', "$name: पिछले 12 महीनों में ".Fmt::money($rows->sum('last_12m')).'।')
                : $this->t("$name has the highest sale: ".Fmt::money($a->last_12m).' in 12 months.', "सबसे ज्यादा बिक्री $name की है: 12 महीनों में ".Fmt::money($a->last_12m).'।'),
            'table' => $this->table([$this->t('Depot', 'डिपो'), $this->t('Last 12 months', 'पिछले 12 महीने'), $this->t('Last 3 months vs last year', 'पिछले 3 महीने बनाम पिछला साल')], $rows->map(fn ($r) => [$r->name ?? $r->div, Fmt::money($r->last_12m), Fmt::pct($r->growth, true)])),
            'link' => route('ai.sales'),
        ];
    }

    private function parties(string $en, string $hi, $rows, string $segment = ''): array
    {
        return [
            'text' => $this->t($en, $hi),
            'table' => $rows->isEmpty() ? null : $this->table([$this->t('Party', 'पार्टी'), $this->t('Last 12 months', 'पिछले 12 महीने'), $this->t('Reason', 'कारण')], $rows->map(fn ($r) => [$r->name, Fmt::money($r->last_12m), $r->reason])),
            'link' => route('ai.marketing', array_filter(['segment' => $segment])),
        ];
    }

    private function onRisk(): array
    {
        $q = fn () => $this->db()->table('r_party')->where('segment', 'At risk');
        $n = $q()->count();
        $v = Fmt::money($q()->sum('value_at_risk'));

        return $this->parties("$n active parties may cut their buying. They normally buy about $v in 3 months.", "$n चालू पार्टियाँ खरीद कम कर सकती हैं। वे सामान्यतः 3 महीनों में लगभग $v की खरीद करती हैं।", $q()->orderByDesc('value_at_risk')->limit(8)->get(), 'At risk');
    }

    private function onInactive(): array
    {
        $q = fn () => $this->db()->table('r_party')->where('segment', 'Inactive');

        return $this->parties($q()->count().' parties have not bought for 6 months or more.', $q()->count().' पार्टियों ने 6 महीने या उससे ज्यादा समय से खरीद नहीं की।', $q()->orderByRaw('last_12m + before_12m DESC')->limit(8)->get(), 'Inactive');
    }

    private function onTopParty(): array
    {
        return $this->parties('Largest parties in the last 12 months:', 'पिछले 12 महीनों की सबसे बड़ी पार्टियाँ:', $this->db()->table('r_party')->orderByDesc('last_12m')->limit(8)->get());
    }

    private function onSuggest(array $items, array $depots, ?string $party): array
    {
        if (! $party) {
            return ['text' => $this->t('Please add the full party name. Suggestions for every party are on the Marketing page.', 'कृपया पार्टी का पूरा नाम लिखें। सभी पार्टियों के सुझाव मार्केटिंग पेज पर हैं।'), 'link' => route('ai.marketing')];
        }
        $p = $this->db()->table('r_party')->where('party', $party)->first();
        $rows = $this->db()->table('r_suggest')->where('party', $party)->orderByDesc('score')->get();

        return [
            'text' => $this->t("$p->name ($p->segment): ".Fmt::money($p->last_12m)." in 12 months. $p->reason.".($rows->isEmpty() ? '' : ' Similar parties also buy:'), "$p->name: 12 महीनों में ".Fmt::money($p->last_12m).'।'.($rows->isEmpty() ? '' : ' ऐसी ही पार्टियाँ ये भी खरीदती हैं:')),
            'table' => $rows->isEmpty() ? null : $this->table([$this->t('Product', 'उत्पाद'), $this->t('Parties buying it', 'खरीदने वाली पार्टियाँ')], $rows->map(fn ($r) => [$r->name, $r->buyers])),
            'link' => route('ai.marketing', ['search' => $p->name]),
        ];
    }

    private function onScheme(): array
    {
        $rows = $this->db()->table('r_scheme')->orderByDesc('scheme_value_12m')->limit(8)->get();

        return [
            'text' => $rows->isEmpty() ? $this->t('There are not enough scheme months to compare.', 'तुलना के लिए पर्याप्त स्कीम वाले महीने नहीं हैं।') : $this->t('Sales in scheme months against the 3 months before. This shows a link, not proof that the scheme caused it.', 'स्कीम वाले महीनों की बिक्री, उससे पहले के 3 महीनों की तुलना में। यह संबंध दिखाता है, पक्का कारण नहीं।'),
            'table' => $rows->isEmpty() ? null : $this->table([$this->t('Product', 'उत्पाद'), $this->t('Scheme month', 'स्कीम वाला महीना'), $this->t('Month after', 'अगला महीना')], $rows->map(fn ($r) => [$r->name, Fmt::pct($r->during, true), Fmt::pct($r->after, true)])),
            'link' => route('ai.marketing').'#schemes',
        ];
    }

    private function onUnusual(): array
    {
        $rows = $this->db()->table('r_unusual')->orderByRaw('ABS(score) DESC')->limit(8)->get();

        return [
            'text' => $rows->isEmpty() ? $this->t('No unusual product sale was found last month.', 'पिछले महीने कोई असामान्य बिक्री नहीं मिली।') : $this->t('Sales far from what was expected last month. Please check the reason:', 'पिछले महीने जिनकी बिक्री अनुमान से बहुत अलग रही। कृपया कारण देखें:'),
            'table' => $rows->isEmpty() ? null : $this->table([$this->t('Product', 'उत्पाद'), $this->t('Actual', 'वास्तविक'), $this->t('Expected', 'अनुमान')], $rows->map(fn ($r) => [$r->name, Fmt::money($r->actual), Fmt::money($r->expected)])),
            'link' => route('ai.sales'),
        ];
    }

    private function onAccuracy(): array
    {
        $a = $this->db()->table('r_accuracy')->pluck('error', 'method');
        if ($a->isEmpty()) {
            return ['text' => $this->t('There is not enough history to test the forecast.', 'पूर्वानुमान जांचने के लिए पर्याप्त पुराना डेटा नहीं है।')];
        }

        return [
            'text' => $this->t('On the last 6 months, which were hidden during the choice, the forecast error was '.Fmt::pct($a['best_pick'], false, 1).'. Using last year\'s same month would give '.Fmt::pct($a['last_year'], false, 1).'.', 'पिछले 6 महीनों की जांच में पूर्वानुमान की गलती '.Fmt::pct($a['best_pick'], false, 1).' रही। पिछले साल के उसी महीने को मानने पर गलती '.Fmt::pct($a['last_year'], false, 1).' होती।'),
            'link' => route('ai.accuracy'),
        ];
    }

    private function onReturns(): array
    {
        $rows = $this->db()->table('s_returns as r')->leftJoin('s_item as i', 'i.code', '=', 'r.item')->selectRaw('COALESCE(i.name, r.item) name, SUM(r.qty) q')->groupBy('r.item')->orderByDesc('q')->limit(8)->get();

        return [
            'text' => $rows->isEmpty() ? $this->t('No return data was read.', 'वापसी का डेटा नहीं मिला।') : $this->t('Largest quantities in the "gr" tables. Please confirm that these are customer returns.', '"gr" टेबल में सबसे ज्यादा मात्रा। कृपया पक्का करें कि ये ग्राहक वापसी ही हैं।'),
            'table' => $rows->isEmpty() ? null : $this->table([$this->t('Product', 'उत्पाद'), $this->t('Quantity', 'मात्रा')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->q)])),
        ];
    }

    private function onOrders(): array
    {
        $rows = $this->db()->table('s_orders as o')->leftJoin('s_item as i', 'i.code', '=', 'o.item')->selectRaw('COALESCE(i.name, o.item) name, SUM(MAX(0, ordered - executed - cancelled)) q, SUM(ordered) o')->groupBy('o.item')->having('q', '>', 0)->orderByDesc('q')->limit(8)->get();

        return [
            'text' => $rows->isEmpty() ? $this->t('No unfilled order quantity was found this year.', 'इस साल कोई बाकी ऑर्डर नहीं मिला।') : $this->t('Largest order quantities not yet supplied this financial year:', 'इस वित्तीय वर्ष में सबसे ज्यादा बाकी ऑर्डर:'),
            'table' => $rows->isEmpty() ? null : $this->table([$this->t('Product', 'उत्पाद'), $this->t('Ordered', 'ऑर्डर'), $this->t('Not supplied', 'बाकी')], $rows->map(fn ($r) => [$r->name, Fmt::num($r->o), Fmt::num($r->q)])),
        ];
    }
}
