"""
Data analysis, forecasting and machine learning for the AI module.

Reads the s_ tables (monthly totals) and writes the r_ tables (results) in the same local file.
Nothing is sent anywhere and the ERP is not contacted.
"""
import sqlite3
import sys
import warnings
from calendar import monthrange
from collections import defaultdict
from datetime import date, timedelta

import numpy as np
import pandas as pd
from sklearn.ensemble import HistGradientBoostingClassifier, HistGradientBoostingRegressor
from sklearn.metrics import roc_auc_score

warnings.filterwarnings("ignore")
H = 4                     # months forecast after the last complete month
TEST = 6                  # last months, never used to choose a method
METHODS = ["last_year", "average_3", "last_year_trend", "ai"]


def say(text):
    print("  " + text, flush=True)


def next_month(key, k=1):
    y, m = map(int, key.split("-"))
    m += k - 1
    return f"{y + m // 12}-{m % 12 + 1:02d}"


# ------------------------------------------------------------------ sales forecast

def naive(Q, o, h):
    """Simple formulas. o = index of the last known month, h = months ahead."""
    n = len(Q)
    avg3 = np.nanmean(np.where(np.isnan(Q[:, max(0, o - 2):o + 1]), np.nan, Q[:, max(0, o - 2):o + 1]), axis=1)
    avg3 = np.nan_to_num(avg3)
    s = o + h - 12
    ly = Q[:, s] if s >= 0 else np.full(n, np.nan)
    ly = np.where(np.isnan(ly), avg3, ly)
    trend = ly.copy()
    if o >= 17:
        now, old = Q[:, o - 5:o + 1], Q[:, o - 17:o - 11]
        a, b = np.nansum(now, axis=1), np.nansum(old, axis=1)
        ok = (b > 0) & ~np.isnan(old).any(axis=1)
        trend = ly * np.where(ok, np.clip(a / np.where(b > 0, b, 1), .5, 2), 1)
    return {"last_year": ly, "average_3": avg3, "last_year_trend": trend}


def features(Q, moy, o, h, cat):
    """What the model may know at month o. Everything is relative to the product's own yearly average."""
    n = len(Q)

    def col(i):
        return Q[:, i] if i >= 0 else np.full(n, np.nan)
    base = np.nanmean(Q[:, max(0, o - 11):o + 1], axis=1)
    base = np.where(np.nan_to_num(base) > 0, base, np.nan)
    f = naive(Q, o, h)
    m = moy[0] - 1 + o + h
    X = [col(o) / base, col(o - 1) / base, col(o - 2) / base, col(o - 5) / base,
         col(o + h - 12) / base, col(o + h - 24) / base, col(o + h - 13) / base, col(o + h - 11) / base,
         np.nanmean(Q[:, max(0, o - 2):o + 1], axis=1) / base, np.nanmean(Q[:, max(0, o - 5):o + 1], axis=1) / base,
         f["last_year_trend"] / base, np.nanstd(Q[:, max(0, o - 11):o + 1], axis=1) / base,
         np.nanmean(Q[:, max(0, o - 11):o + 1] == 0, axis=1), np.log1p(base),
         np.full(n, np.sin(2 * np.pi * m / 12)), np.full(n, np.cos(2 * np.pi * m / 12)), np.full(n, m % 12), np.full(n, h), cat]
    return np.column_stack(X), base


def training_rows(Q, moy, cat, weight, o):
    """All past examples whose answer was already known at month o."""
    Xs, ys, ws = [], [], []
    for t in range(max(12, o - 48), o + 1):
        for h in range(1, H + 1):
            if t - h < 12:
                continue
            X, base = features(Q, moy, t - h, h, cat)
            y = Q[:, t] / base
            ok = ~np.isnan(y)
            Xs.append(X[ok]); ys.append(np.clip(y[ok], 0, 8)); ws.append(weight[ok])
    return (np.vstack(Xs), np.concatenate(ys), np.concatenate(ws)) if Xs else None


def fit_ai(Q, moy, cat, weight, o):
    rows = training_rows(Q, moy, cat, weight, o)
    if rows is None or len(rows[1]) < 300:
        return None
    model = HistGradientBoostingRegressor(loss="absolute_error", max_iter=180, learning_rate=.06, max_leaf_nodes=20, min_samples_leaf=40, l2_regularization=1, random_state=0)
    return model.fit(rows[0], rows[1], sample_weight=rows[2])


def predict_all(Q, moy, cat, model, o, h):
    out = naive(Q, o, h)
    if model is None:
        out["ai"] = out["last_year_trend"]
    else:
        X, base = features(Q, moy, o, h, cat)
        out["ai"] = np.where(np.isnan(base), 0, np.clip(model.predict(X), 0, None) * np.nan_to_num(base))
    return {k: np.nan_to_num(np.clip(v, 0, None)) for k, v in out.items()}


def forecast(Q, moy, cat, price):
    n, T = Q.shape
    weight = np.sqrt(np.nan_to_num(np.nanmean(Q[:, -12:], axis=1)) * price) + 1
    enough = T >= 12 + 12 + TEST + 2 * H + 6
    back = 2 * TEST + 2 * H - 1 if enough else 0
    preds = {}
    for o in range(T - 1 - back, T - 1):
        model = fit_ai(Q, moy, cat, weight, o)
        for h in range(1, H + 1):
            if o + h < T:
                preds[(o, h)] = predict_all(Q, moy, cat, model, o, h)
        say(f"Testing the forecast: {o - (T - 2 - back)} of {back}")
    final = fit_ai(Q, moy, cat, weight, T - 1)
    future = [predict_all(Q, moy, cat, final, T - 1, h) for h in range(1, H + 1)]
    if not enough:
        say("Less than 3 years of history: using the 3-month average")
        return future, np.full(n, "average_3", object), np.full(n, np.nan), None, preds

    actual = np.nan_to_num(Q)

    def item_error(targets):
        err = np.zeros((n, len(METHODS)))
        for t in targets:
            for h in range(1, H + 1):
                for j, name in enumerate(METHODS):
                    err[:, j] += np.abs(preds[(t - h, h)][name] - actual[:, t])
        return err
    def choose(err):
        # Start from the method that is best overall. Change it for a product only when another one
        # is clearly better (35%), otherwise the choice follows chance.
        overall = int(np.argmin((err * price[:, None]).sum(0)))
        best = np.argmin(err, axis=1)
        clear = err[np.arange(n), best] < .65 * err[:, overall]
        return np.where(clear, best, overall)
    # Honest test: the method is chosen on older months, then measured on the last 6 months.
    test = range(T - TEST, T)
    older = range(T - 2 * TEST - H + 1, T - TEST - H + 1)
    choice = choose(item_error(older))
    err = item_error(test)
    total = actual[:, T - TEST:].sum(1) * H
    chosen_err = err[np.arange(n), choice]
    value = (total * price).sum()
    summary = {name: float((err[:, j] * price).sum() / value) for j, name in enumerate(METHODS)}
    summary["best_pick"] = float((chosen_err * price).sum() / value)
    by_h = []
    for h in range(1, H + 1):
        a = actual[:, T - TEST:]
        row = {"months_ahead": h}
        P = {name: np.column_stack([preds[(t - h, h)][name] for t in test]) for name in METHODS}
        for name in METHODS:
            row[name] = float((np.abs(P[name] - a) * price[:, None]).sum() / (a * price[:, None]).sum())
        best = np.stack([P[m] for m in METHODS])[choice, np.arange(n)]
        row["best_pick"] = float((np.abs(best - a) * price[:, None]).sum() / (a * price[:, None]).sum())
        row["bias"] = float(((best - a) * price[:, None]).sum() / (a * price[:, None]).sum())
        by_h.append(row)
    monthly = []
    for t in test:
        best = np.stack([preds[(t - 1, 1)][m] for m in METHODS])[choice, np.arange(n)]
        monthly.append((t, float((actual[:, t] * price).sum()), float((best * price).sum())))
    item_waste = np.where(total > 0, chosen_err / np.where(total > 0, total, 1), np.nan)
    # For real use, choose again with the newest months.
    use = choose(err)
    return future, np.array(METHODS, object)[use], item_waste, (summary, by_h, monthly), preds


# ------------------------------------------------------------------ recipes

UNIT = {"KG": ("w", 1), "KGS": ("w", 1), "KGM": ("w", 1), "GM": ("w", .001), "GMS": ("w", .001), "GRM": ("w", .001), "G": ("w", .001), "MG": ("w", 1e-6),
        "LTR": ("v", 1), "LT": ("v", 1), "LTS": ("v", 1), "L": ("v", 1), "ML": ("v", .001), "MLT": ("v", .001)}


def convert(a, b):
    """Factor from unit a to unit b, or None when it cannot be converted safely."""
    a, b = str(a or "").strip().upper(), str(b or "").strip().upper()
    if a == b or not a or not b:
        return 1.0
    if a in UNIT and b in UNIT and UNIT[a][0] == UNIT[b][0]:
        return UNIT[a][1] / UNIT[b][1]
    return None


def load_recipes(bom, um):
    best = {}
    for code, g in bom.groupby("process"):
        outs, ins = g[g.out_qty > 0], g[(g.in_qty > 0) & (g.out_qty <= 0)]
        if outs.empty or ins.empty:
            continue
        for r in outs.itertuples():
            f = convert(r.um, um.get(r.item))
            stamp = (str(g.updated.max()), code)
            if r.item not in best or stamp > best[r.item][0]:
                best[r.item] = (stamp, r.out_qty * (f or 1), [(i.item, i.in_qty, i.um) for i in ins.itertuples()], f is None)
    return best


def explode(plan, recipes, stock, um):
    """Materials needed for the plan. Ready semi-finished stock is used first."""
    left, need, link, unit_problem = dict(stock), defaultdict(float), defaultdict(float), set()

    def walk(product, item, qty, path):
        _, out, inputs, bad = recipes[item]
        if bad:
            unit_problem.add(item)
        for code, q, u in inputs:
            f = convert(u, um.get(code))
            if f is None:
                unit_problem.add(code)
            want = qty * q / out * (f or 1)
            if code in recipes and code not in path and len(path) < 8:
                use = min(max(left.get(code, 0), 0), want)
                left[code] = left.get(code, 0) - use
                if want - use > 1e-9:
                    walk(product, code, want - use, path | {code})
            else:
                need[code] += want
                link[(product, code)] += want
    for item, qty in plan:
        if qty > 0 and item in recipes:
            walk(item, item, qty, {item})
    return need, link, unit_problem


# ------------------------------------------------------------------ parties

def party_features(V, o):
    n = len(V)
    w = V[:, max(0, o - 11):o + 1]
    m12, m6, m3 = w.mean(1), V[:, max(0, o - 5):o + 1].mean(1), V[:, max(0, o - 2):o + 1].mean(1)
    last = np.array([next((k for k in range(12) if o - k >= 0 and V[i, o - k] > 0), 12) for i in range(n)])
    base = np.where(m12 > 0, m12, 1)
    ly = V[:, o - 11:o - 8].mean(1) if o >= 11 else np.full(n, np.nan)
    ly6 = V[:, o - 17:o - 11].mean(1) if o >= 17 else np.full(n, np.nan)
    return np.column_stack([last, (w > 0).sum(1), m3 / base, m6 / base, V[:, o] / base, V[:, o - 1] / base, ly / base, ly6 / base, np.log1p(m12), w.std(1) / base]), m6, m3, last


def party_model(V):
    """Chance that a party's next 3 months fall below half of its last 6-month average."""
    T = V.shape[1]

    def sample(o):
        X, m6, m3, _ = party_features(V, o)
        ok = m6 > 0
        return X[ok], (V[ok, o + 1:o + 4].mean(1) < .5 * m6[ok]).astype(int), (-m3 / np.where(m6 > 0, m6, 1))[ok]
    new = lambda: HistGradientBoostingClassifier(max_iter=120, learning_rate=.06, max_leaf_nodes=12, min_samples_leaf=30, l2_regularization=1, random_state=0)
    if T < 30:
        return None, None, None
    tests = [T - 6, T - 5, T - 4]
    train = [sample(o) for o in range(12, tests[0] - 2)]
    X, y = np.vstack([a[0] for a in train]), np.concatenate([a[1] for a in train])
    te = [sample(o) for o in tests]
    Xt, yt, rule = np.vstack([a[0] for a in te]), np.concatenate([a[1] for a in te]), np.concatenate([a[2] for a in te])
    if len(set(y)) < 2 or len(set(yt)) < 2:
        return None, None, None
    auc_ai, auc_rule = roc_auc_score(yt, new().fit(X, y).predict_proba(Xt)[:, 1]), roc_auc_score(yt, rule)
    every = [sample(o) for o in range(12, T - 3)]
    model = new().fit(np.vstack([a[0] for a in every]), np.concatenate([a[1] for a in every]))
    return model, float(auc_ai), float(auc_rule)


def similar(M):
    B = (M > 0).astype(float)
    norm = np.sqrt((B ** 2).sum(0)) + 1e-9
    S = (B.T @ B) / norm / norm[:, None]
    np.fill_diagonal(S, 0)
    return B @ S / (B.sum(1)[:, None] + 1e-9), B


def suggestions(pi, last):
    """Products bought by similar parties. The method is tested on the last 3 months."""
    parties, prods = np.array(sorted(pi.party.unique())), np.array(sorted(pi["prod"].unique()))
    if len(parties) < 5 or len(prods) < 5:
        return None
    pidx, qidx = {p: i for i, p in enumerate(parties)}, {p: i for i, p in enumerate(prods)}

    def matrix(d):
        M = np.zeros((len(parties), len(prods)))
        np.add.at(M, (d.party.map(pidx).to_numpy(), d["prod"].map(qidx).to_numpy()), d.value.to_numpy())
        return np.clip(M, 0, None)
    cut = next_month(last, -3)
    before, after = matrix(pi[pi.month <= cut]), matrix(pi[pi.month > cut])
    score, B = similar(before)
    popular = np.tile(B.sum(0), (len(parties), 1))
    new = (after > 0) & (B == 0)

    def hit(sc):
        rows = np.nonzero(new.any(1) & (B.sum(1) > 0))[0]
        top = np.argsort(-np.where(B[rows] > 0, -1, sc[rows]), axis=1)[:, :3]
        return float(np.mean([new[r, t].mean() for r, t in zip(rows, top)])) if len(rows) else None
    h_ai, h_pop = hit(score), hit(popular)
    full = matrix(pi)
    score, B = similar(full)
    if h_ai is not None and h_pop > h_ai:
        score = np.tile(B.mean(0), (len(parties), 1))
    return parties, prods, np.where(B > 0, -1, score), full, h_ai, h_pop


# ------------------------------------------------------------------ main

def main(path):
    db = sqlite3.connect(path)
    read = lambda q: pd.read_sql_query(q, db)
    meta = dict(db.execute("SELECT key, value FROM s_meta").fetchall())
    if meta.get("complete") != "1":
        sys.exit("The ERP data is not complete. Run the refresh again.")
    today = date.fromisoformat(meta["synced_on"])
    this_month = today.strftime("%Y-%m")
    items = read("SELECT * FROM s_item").set_index("code")
    parties = read("SELECT * FROM s_party").set_index("code")
    sales = read("SELECT month, item, div, SUM(qty) qty, SUM(value) value, SUM(scheme_value) scheme FROM s_sales_item GROUP BY month, item, div")
    if sales.empty:
        sys.exit("No sales were found. Open Data Check and compare the sale rule in config/ai.php.")
    out, notes = {}, []

    first = sales.month.min()
    months = [first]
    while next_month(months[-1]) < this_month:
        months.append(next_month(months[-1]))
    T, last = len(months), months[-1]
    done = sales[sales.month <= last]
    say(f"{T} complete months, {first} to {last}")

    def grid(d, key, val, columns=months):
        return d.pivot_table(index=key, columns="month", values=val, aggfunc="sum", fill_value=0).reindex(columns=columns, fill_value=0)
    q_all, v_all = grid(done, "item", "qty"), grid(done, "item", "value")
    recent = months[-12:]
    live = q_all.index[(q_all[recent].sum(axis=1) > 0)]
    q, v = q_all.loc[live], v_all.loc[live]
    Q = q.to_numpy(float).clip(min=0)
    for i in range(len(Q)):  # months before the first sale are unknown, not zero
        Q[i, :np.argmax(Q[i] > 0)] = np.nan
    s_q, s_v = q[recent].sum(axis=1).to_numpy(), v[recent].sum(axis=1).to_numpy()
    price = np.where(s_q > 0, s_v / np.where(s_q > 0, s_q, 1), 0).clip(min=0)
    info = items.reindex(live)
    cat = pd.factorize(info.category.fillna("-"))[0].astype(float)
    moy = [int(m[-2:]) for m in months]

    future, method, error, tested, preds = forecast(Q, moy, cat, price)
    F = np.stack([np.stack([f[m] for m in METHODS])[[METHODS.index(x) for x in method], np.arange(len(live))] for f in future], axis=1)
    hist = np.nan_to_num(Q)
    n = len(live)

    # usual size of a one-month miss, used for safety stock and for the forecast range
    if preds:
        miss = np.stack([np.stack([preds[(t - 1, 1)][m] for m in METHODS])[[METHODS.index(x) for x in method], np.arange(n)] - hist[:, t] for t in range(T - 2 * TEST, T)], axis=1)
        sd = np.sqrt((miss ** 2).mean(1))
    else:
        miss, sd = None, hist[:, -12:].std(1)

    # ---- stock and production plan
    say("Production plan")
    st = read("SELECT item, div, SUM(MAX(qty,0)) qty, SUM(MIN(MAX(expired,0),MAX(qty,0))) expired, SUM(near_expiry) near FROM s_stock GROUP BY item, div")
    has_stock = not st.empty
    if not has_stock:
        notes.append("Stock was not available, so run-out dates and quantities to make are not reliable.")
    st["usable"] = st.qty - st.expired
    by_item = st.groupby("item")[["qty", "expired", "near", "usable"]].sum()
    stock = by_item.reindex(live).fillna(0)
    plan_days, lead = int(meta.get("plan_days", 60)), int(meta.get("lead_days", 15))

    fkeys = [next_month(last, h) for h in range(1, H + 1)]
    span = []
    for h, k in enumerate(fkeys):
        y, m = map(int, k.split("-"))
        dim = monthrange(y, m)[1]
        span += [(date(y, m, d + 1), h, dim) for d in range(dim)]
    span = [s for s in span if s[0] > today]
    daily = np.column_stack([F[:, h] / dim for _, h, dim in span])
    cum = daily.cumsum(1)
    need = lambda days: cum[:, min(days, cum.shape[1]) - 1]
    usable = stock.usable.to_numpy()
    avg_day = daily.mean(1)
    days_left = np.where(cum[:, -1] > usable, (cum <= usable[:, None]).sum(1), np.where(avg_day > 0, cum.shape[1] + (usable - cum[:, -1]) / np.where(avg_day > 0, avg_day, 1), 9999))
    safety = np.minimum(1.28 * sd * np.sqrt(lead / 30 + 1), need(plan_days))
    make = np.ceil(np.maximum(0, need(plan_days) + safety - usable))
    make[(need(90) < 1)] = 0
    status = np.select([need(90) < 1, days_left <= lead, days_left <= lead + 30, days_left > 180], ["No demand expected", "Make now", "Make this month", "Too much stock"], "Enough stock")
    zero = (hist[:, -12:] == 0).mean(1)
    known = (~np.isnan(Q)).sum(1)
    confidence = np.where((known < 18) | (zero > .4) | (np.nan_to_num(error, nan=1) > .5), "Low", np.where(np.nan_to_num(error, nan=1) > .25, "Medium", "High"))

    growth_base = hist[:, -15:-12].sum(1) if T >= 15 else np.zeros(n)
    growth = np.where(growth_base > 0, hist[:, -3:].sum(1) / np.where(growth_base > 0, growth_base, 1) - 1, np.nan)
    order = np.argsort(-s_v)
    share = np.empty(n)
    share[order] = s_v[order].cumsum() / max(s_v.sum(), 1)
    before = share - s_v / max(s_v.sum(), 1)
    abc = np.where(before < .8, "A", np.where(before < .95, "B", "C"))
    cv = hist[:, -12:].std(1) / np.maximum(hist[:, -12:].mean(1), 1e-9)
    xyz = np.where(cv < .3, "X", np.where(cv < .7, "Y", "Z"))

    um = items.um.to_dict()
    recipes = load_recipes(read("SELECT * FROM s_bom"), um)
    if not recipes:
        notes.append("No recipes could be read, so material needs are not shown.")
    rank = {"Make now": 0, "Make this month": 1, "Enough stock": 2, "Too much stock": 3, "No demand expected": 4}
    plan = pd.DataFrame({
        "item": live, "name": info["name"].fillna(pd.Series(live, index=live)).to_numpy(), "category": info.category.fillna("-").to_numpy(), "um": info.um.fillna("").to_numpy(),
        "prod": info.prod_code.fillna("").to_numpy(), "stock": usable, "expired": stock.expired.to_numpy(), "near_expiry": stock.near.to_numpy(),
        "need_30": need(30), "need_90": need(90), "days_left": np.minimum(days_left, 9999).round(), "make_qty": make, "safety": safety, "status": status,
        "method": method, "error": error, "confidence": confidence, "abc": abc, "xyz": xyz, "price": price, "value_12m": s_v, "qty_12m": s_q, "growth": growth,
        "has_recipe": [int(c in recipes) for c in live], "risk_value": daily[:, :30].mean(1) * price,
    })
    plan["run_out"] = [(today + timedelta(days=int(d))).isoformat() if d < 366 else None for d in plan.days_left]
    plan["sort"] = plan.status.map(rank)
    plan = plan.sort_values(["sort", "risk_value"], ascending=[True, False]).reset_index(drop=True)
    plan["priority"] = np.arange(1, len(plan) + 1)
    if not has_stock:
        plan[["make_qty"]] = 0
        plan["status"], plan["run_out"] = "Stock not available", None
    out["r_plan"] = plan.drop(columns="sort")

    fc = []
    for i, code in enumerate(live):
        for h, k in enumerate(fkeys):
            fc.append((code, k, F[i, h], max(0, F[i, h] - 1.28 * sd[i] * np.sqrt(1 + .15 * h)), F[i, h] + 1.28 * sd[i] * np.sqrt(1 + .15 * h), F[i, h] * price[i]))
    out["r_forecast"] = pd.DataFrame(fc, columns=["item", "month", "qty", "low", "high", "value"])

    # depot split: recent share of each depot against the stock lying there
    d6 = done[done.month.isin(months[-6:])].groupby(["item", "div"]).qty.sum().clip(lower=0).reset_index()
    d6 = d6[d6.item.isin(live)]
    d6["share"] = d6.qty / d6.groupby("item").qty.transform("sum").replace(0, np.nan)
    d6 = d6.merge(plan[["item", "need_30"]], on="item").merge(st[["item", "div", "usable"]], on=["item", "div"], how="left").fillna({"usable": 0, "share": 0})
    d6["need_30"] *= d6.share
    d6["gap"] = d6.usable - d6.need_30
    out["r_depot_plan"] = d6[["item", "div", "share", "need_30", "usable", "gap"]].rename(columns={"usable": "stock"})

    mat_stock = by_item.usable.to_dict() if has_stock else {}
    needm, link, bad = explode(list(zip(plan.item, plan.make_qty)), recipes, mat_stock, um)
    used_by = defaultdict(set)
    for (p, c) in link:
        used_by[c].add(p)
    mats = pd.DataFrame([(c, items["name"].get(c) or c, um.get(c, ""), k, max(mat_stock.get(c, 0), 0), max(0, k - max(mat_stock.get(c, 0), 0)), len(used_by[c]), int(c in bad)) for c, k in needm.items()],
                        columns=["item", "name", "um", "need", "stock", "short", "products", "unit_check"])
    out["r_material"] = mats.sort_values(["short", "need"], ascending=False)
    out["r_product_material"] = pd.DataFrame([(p, c, k) for (p, c), k in link.items()], columns=["item", "material", "need"])
    if bad:
        notes.append(f"{len(bad)} materials use different units in the recipe and in stock. They are marked 'check unit'.")

    # products with stock but no sale in 12 months
    sold_ever = set(q_all.index)
    dead = by_item[(by_item.usable > 0) & ~by_item.index.isin(live) & by_item.index.isin(sold_ever)].reset_index()
    old = done[done.item.isin(dead.item) & (done.qty > 0)].groupby("item").month.max()
    dead["name"], dead["um"], dead["last_sale"] = dead.item.map(items["name"]), dead.item.map(items.um), dead.item.map(old)
    out["r_dead_stock"] = dead[["item", "name", "um", "usable", "last_sale"]].rename(columns={"usable": "stock"})

    # ---- accuracy
    if tested:
        summary, by_h, monthly = tested
        out["r_accuracy"] = pd.DataFrame([(k, x, int((method == k).sum()) if k in METHODS else n) for k, x in summary.items()], columns=["method", "error", "products"])
        out["r_accuracy_ahead"] = pd.DataFrame(by_h)
        out["r_accuracy_month"] = pd.DataFrame([(months[t], a, b) for t, a, b in monthly], columns=["month", "actual", "forecast"])
        say("Forecast error, last 6 months: " + ", ".join(f"{k} {x:.1%}" for k, x in summary.items()))
    else:
        out["r_accuracy"] = pd.DataFrame(columns=["method", "error", "products"])
        out["r_accuracy_ahead"] = pd.DataFrame(columns=["months_ahead"] + METHODS + ["best_pick", "bias"])
        out["r_accuracy_month"] = pd.DataFrame(columns=["month", "actual", "forecast"])

    # ---- sales analysis
    say("Sales analysis")
    total = done.groupby("month")[["value", "qty", "scheme"]].sum().reindex(months, fill_value=0).reset_index()
    total["kind"] = "actual"
    fut = out["r_forecast"].groupby("month").value.sum().reset_index().assign(kind="forecast", qty=0, scheme=0)
    out["r_sales_month"] = pd.concat([total, fut], ignore_index=True)

    def growth_table(d, key):
        g = grid(d, key, "value")
        r = pd.DataFrame({"last_12m": g[recent].sum(axis=1), "last_3m": g[months[-3:]].sum(axis=1)})
        r["same_3m"] = g[months[-15:-12]].sum(axis=1) if T >= 15 else 0
        r["before_12m"] = g[months[-24:-12]].sum(axis=1) if T >= 24 else 0
        r["growth"] = np.where(r.same_3m > 0, r.last_3m / r.same_3m.where(r.same_3m > 0, 1) - 1, np.nan)
        return r.reset_index()
    out["r_depot"] = growth_table(done, "div").sort_values("last_12m", ascending=False)
    done = done.assign(category=done.item.map(items.category).fillna("-"))
    out["r_category"] = growth_table(done, "category").sort_values("last_12m", ascending=False)

    unusual = []
    if miss is not None:
        z = -miss[:, -1] / np.maximum(np.sqrt((miss[:, :-1] ** 2).mean(1)), 1e-9)
        got = hist[:, -1]
        exp = got + miss[:, -1]
        for i in np.nonzero((np.abs(z) > 2.5) & (np.abs(miss[:, -1]) * price > .0005 * s_v.sum() / 12))[0]:
            unusual.append((last, "product", live[i], info["name"].iloc[i] or live[i], got[i] * price[i], exp[i] * price[i], z[i]))
    out["r_unusual"] = pd.DataFrame(unusual, columns=["month", "kind", "code", "name", "actual", "expected", "score"]).sort_values("score", key=abs, ascending=False)

    # ---- parties
    say("Parties and marketing")
    sp = read("SELECT month, party, SUM(value) value, SUM(bills) bills FROM s_sales_party GROUP BY month, party")
    sp = sp[sp.month <= last]
    P = grid(sp, "party", "value")
    V = P.to_numpy(float).clip(min=0)
    model, auc_ai, auc_rule = party_model(V)
    X, m6, m3, gap = party_features(V, T - 1)
    ratio = np.where(m6 > 0, m3 / np.where(m6 > 0, m6, 1), 0)
    chance = np.where(m6 > 0, model.predict_proba(X)[:, 1], np.nan) if model is not None else np.full(len(V), np.nan)
    use_ai = model is not None and auc_ai >= auc_rule
    y12, p12 = V[:, -12:].sum(1), V[:, -24:-12].sum(1) if T >= 24 else np.zeros(len(V))
    first_buy = np.array([np.argmax(r > 0) for r in V])
    same3 = V[:, -15:-12].sum(1) if T >= 15 else np.zeros(len(V))
    grow = np.where(same3 > 0, V[:, -3:].sum(1) / np.where(same3 > 0, same3, 1) - 1, np.nan)
    risky = (chance >= .5) if use_ai else (ratio < .5)
    risky |= (np.nan_to_num(grow) < -.5) & (ratio < .85)
    high = y12 >= (np.quantile(y12[y12 > 0], .8) if (y12 > 0).any() else 0)
    segment = np.select([gap >= 6, risky, first_buy >= T - 6, high, np.nan_to_num(grow) > .15], ["Inactive", "At risk", "New", "High value", "Growing"], "Regular")
    reason = []
    for i in range(len(V)):
        if gap[i] >= 12:
            reason.append("No purchase in the last 12 months")
        elif gap[i] > 0:
            reason.append(f"No purchase for {gap[i]} month{'s' if gap[i] > 1 else ''}")
        elif ratio[i] < .85:
            reason.append(f"Last 3 months are {1 - ratio[i]:.0%} below its 6-month average")
        elif np.nan_to_num(grow[i]) < -.15:
            reason.append(f"Last 3 months are {-grow[i]:.0%} below last year")
        else:
            reason.append("Buying as usual" if not risky[i] else "Pattern looks like parties that slowed down earlier")
    main_div = read(f"SELECT party, div, SUM(value) v FROM s_sales_party WHERE month > '{months[max(0, T - 25)]}' GROUP BY party, div").sort_values("v").drop_duplicates("party", keep="last").set_index("party")["div"]
    pt = pd.DataFrame({"party": P.index, "last_12m": y12, "before_12m": p12, "growth": grow, "months_since": gap, "risk": chance, "segment": segment, "reason": reason, "monthly": m6})
    pt["name"], pt["city"], pt["state"], pt["div"] = [pt.party.map(s) for s in (parties["name"], parties.city, parties.state, main_div)]
    pt["name"] = pt["name"].fillna(pt.party)
    pt["value_at_risk"] = np.where(segment == "At risk", m6 * 3, 0)
    out["r_party"] = pt[(pt.last_12m > 0) | (pt.before_12m > 0)].sort_values("last_12m", ascending=False)

    pi = read("SELECT month, party, item, value FROM s_party_item")
    pi = pi[(pi.month <= last) & (pi.value > 0)]
    pi["prod"] = pi.item.map(items.prod_code).replace("", np.nan).fillna(pi.item)
    names = {**items["name"].to_dict(), **items[items.prod_code.fillna("") != ""].drop_duplicates("prod_code").set_index("prod_code").prod_name.to_dict()}
    sug = suggestions(pi, last) if len(pi) else None
    rows, h_ai, h_pop = [], None, None
    if sug:
        ps, prods, score, full, h_ai, h_pop = sug
        can_sell = set(plan[(plan.stock > plan.need_30 * .5) | (plan.has_recipe == 1)].item.map(items.prod_code).fillna("")) | set(plan.item)
        ok = np.array([p in can_sell for p in prods])
        typical = np.array([np.median(c[c > 0]) if (c > 0).any() else 0 for c in full.T])
        buyers = (full > 0).sum(0)
        active = set(pt[pt.months_since < 3].party)
        for i, p in enumerate(ps):
            if p in active:
                for j in np.argsort(-np.where(ok, score[i], -1))[:3]:
                    if score[i, j] > 0:
                        rows.append((p, prods[j], names.get(prods[j], prods[j]), float(score[i, j]), int(buyers[j]), float(typical[j])))
    out["r_suggest"] = pd.DataFrame(rows, columns=["party", "prod", "name", "score", "buyers", "typical_value"])

    # ---- schemes: how sales move in and after a month with a scheme
    sch = done.groupby(["item", "month"])[["value", "scheme"]].sum()
    sv, ss = [sch[c].unstack(fill_value=0).reindex(index=live, columns=months, fill_value=0).to_numpy(float) for c in ("value", "scheme")]
    rows = []
    for i, code in enumerate(live):
        on = np.nonzero((ss[i] > .1 * np.maximum(sv[i], 1)) & (sv[i] > 0))[0]
        on = [t for t in on if 3 <= t < T - 1 and sv[i, t - 3:t].mean() > 0]
        if len(on) >= 2:
            rows.append((code, info["name"].iloc[i], len(on), float(np.median([sv[i, t] / sv[i, t - 3:t].mean() - 1 for t in on])), float(np.median([sv[i, t + 1] / sv[i, t - 3:t].mean() - 1 for t in on])), float(ss[i, -12:].sum())))
    out["r_scheme"] = pd.DataFrame(rows, columns=["item", "name", "months", "during", "after", "scheme_value_12m"]).sort_values("scheme_value_12m", ascending=False)

    out["r_summary"] = pd.DataFrame([(k, str(x)) for k, x in {
        "last_month": last, "first_month": first, "months": T, "products": n, "this_month": this_month,
        "auc_ai": auc_ai, "auc_rule": auc_rule, "risk_by": "ai" if use_ai else "rule", "hit_ai": h_ai, "hit_popular": h_pop,
        "recipes": len(recipes), "has_stock": int(has_stock), "calculated_for": today.isoformat(), "notes": "\n".join(notes), "demo": meta.get("demo", "0"),
    }.items() if x is not None], columns=["key", "value"])

    with db:
        for name, d in out.items():
            d.to_sql(name, db, if_exists="replace", index=False)
    say(f"Saved: {n} products, {len(out['r_party'])} parties, {len(mats)} materials")


if __name__ == "__main__":
    main(sys.argv[1])
