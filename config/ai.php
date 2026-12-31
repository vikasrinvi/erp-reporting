<?php

/*
| Business rules for the AI & Analytics module.
| Every rule that decides "what is a sale" is kept here so that it can be checked and changed.
*/

return [

    // Python program used for the forecasts. If AI_PYTHON is empty, the project's own .venv is used first.
    'python' => env('AI_PYTHON') ?: (collect([base_path('.venv/Scripts/python.exe'), base_path('.venv/bin/python')])->first(fn ($f) => is_file($f)) ?: 'python'),

    // Local results file. It stays on this computer and is ignored by git.
    'database' => storage_path('app/ai/ai.sqlite'),

    // Optional comma separated e-mail list. Empty = every logged-in user can open the module.
    'allowed_emails' => array_filter(array_map('trim', explode(',', strtolower((string) env('AI_ALLOWED_EMAILS', ''))))),

    // First financial year to use. 2019-20 looks incomplete, so we start from 2020-21.
    'first_year' => (int) env('AI_FIRST_YEAR', 2020),

    // Tables for each financial year. A year without an entry uses the current tables.
    // Copies (_ly, 2021, _previous_year) are left out on purpose: they repeat the same sales.
    'year_tables' => [
        2020 => ['body' => 'itemtran_body_20-21', 'head' => 'itemtran_head_20-21'],
        2021 => ['body' => 'itemtran_body_21-22', 'head' => 'itemtran_head_21-22'],
        2022 => ['body' => 'itemtran_body_22-23', 'head' => 'itemtran_head_22-23'],
        2023 => ['body' => 'itemtran_body_23-24', 'head' => 'itemtran_head_23-24'],
        2024 => ['body' => 'itemtran_body_24-25', 'head' => 'itemtran_head_24-25'],
        2025 => ['body' => 'itemtran_body_25-26', 'head' => 'itemtran_head_25-26'],
    ],
    'current_tables' => ['body' => 'itemtran_body', 'head' => 'itemtran_head'],

    // Goods return tables ("gr_"). Shown separately; never subtracted from sales.
    'return_tables' => [
        2024 => 'gr_itemtran_body_24-25',
        2025 => 'gr_itemtran_body_25-26',
    ],
    'return_current' => 'gr_itemtran_body',

    'sale_tcode' => 'S',

    // Parties with DEPOT_FLAG = 1 are internal (depots, group companies).
    // Names starting with these words are real customers even if the flag is set.
    'external_names' => ['AMAZON'],

    // Bills with these FLAG values are treated as cancelled. Their total is shown on Data Check.
    'cancelled_flags' => ['1'],

    // Months that are read again on every refresh, because old bills may still change.
    'refresh_months' => 3,

    // Production planning
    'plan_days' => (int) env('AI_PLAN_DAYS', 60),   // stock should last this many days
    'lead_days' => (int) env('AI_LEAD_DAYS', 15),   // days needed to make a product
];
