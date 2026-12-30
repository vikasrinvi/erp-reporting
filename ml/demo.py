"""Creates made-up ERP totals so that the module can be tried without company data."""
import sqlite3
import sys
from datetime import date

import numpy as np

path = sys.argv[1]
rng = np.random.default_rng(7)
today = date.today()
db = sqlite3.connect(path)
for (t,) in db.execute("SELECT name FROM sqlite_master WHERE type='table' AND (name LIKE 's\\_%' ESCAPE '\\' OR name LIKE 'r\\_%' ESCAPE '\\')").fetchall():
    db.execute(f"DELETE FROM {t}")

months = []
y, m = 2020, 4
while (y, m) <= (today.year, today.month):
    months.append((y, m))
    y, m = (y + 1, 1) if m == 12 else (y, m + 1)
keys = [f"{a}-{b:02d}" for a, b in months]
n = len(months)
moy = np.array([b for _, b in months])

cats = {"Churna": 60, "Vati": 90, "Asava": 120, "Taila": 110, "Avaleha": 180, "Bhasma": 220}
winter = np.array([1.5, 1.2, .9, .75, .7, .75, .85, .95, 1.1, 1.3, 1.5, 1.6])
summer = np.array([.7, .8, 1.1, 1.35, 1.4, 1.3, 1.1, 1, .95, .9, .8, .7])
flat = np.ones(12)
season = {"Churna": flat, "Vati": flat, "Asava": summer, "Taila": winter, "Avaleha": winter, "Bhasma": flat}
divs = ["D1", "D2", "D3", "D4", "D5", "D6", "D7", "D8"]
share = np.array([.27, .23, .13, .1, .08, .07, .07, .05])

items, qty, price = [], [], []
for i in range(120):
    cat = list(cats)[i % 6]
    code = f"FG{i + 1:04d}"
    items.append((code, f"Demo {cat} {i // 6 + 1:02d}", f"डेमो {i + 1}", f"P{i // 2 + 1:03d}", f"Demo {cat} {i // 12 + 1:02d}", cat, "DEMO", "FG", "NOS", 0))
    base = np.exp(rng.normal(6.6, 1))
    growth = rng.normal(.05, .13)
    s = season[cat][moy - 1] ** rng.uniform(.6, 1.2)
    start = 0 if rng.random() > .12 else rng.integers(20, n - 10)
    noise = np.exp(rng.normal(0, .13, n))
    q = base * (1 + growth) ** (np.arange(n) / 12) * s * noise
    if rng.random() < .2:
        q *= rng.random(n) > .35
    for b in rng.integers(6, n, 5):  # schemes pull sales forward
        q[b] *= 1.5
    q[:start] = 0
    q[-1] *= min(1, today.day / 30)
    qty.append(np.round(q))
    price.append(cats[cat] * rng.uniform(.6, 1.6))
Q, price = np.array(qty), np.array(price)
db.executemany("INSERT INTO s_item VALUES (?,?,?,?,?,?,?,?,?,?)", items)

raw = [(f"RM{i + 1:04d}", f"Demo Herb {i + 1:02d}", "KG") for i in range(45)] + [(f"PM{i + 1:04d}", f"Demo Pack {i + 1:02d}", "NOS") for i in range(12)]
semi = [(f"SF{i + 1:04d}", f"Demo Mix {i + 1:02d}", "KG") for i in range(30)]
db.executemany("INSERT INTO s_item VALUES (?,?,'','','','',?,?,?,0)", [(c, nm, "", "SF" if c[0] == "S" else "RM", um) for c, nm, um in raw + semi])
db.executemany("INSERT INTO s_div VALUES (?,?)", [(d, f"DEMO {w} DEPOT") for d, w in zip(divs, "NORTH SOUTH EAST WEST RIVER HILL LAKE FORT".split())])

np_ = 240
FIRST = "Amber Banyan Cedar Dahlia Ember Falcon Garnet Harbor Indigo Jasmine Kestrel Lotus Maple Nectar Olive Pearl Quartz Raven Saffron Topaz Umber Violet Willow Zephyr".split()
LAST = "Medicals Stores Agency Traders Pharma Enterprises Brothers Distributors Herbals Mart".split()
size = np.exp(rng.normal(0, 1, np_))
home = rng.choice(8, np_, p=share)
taste = rng.random((np_, 120)) < np.clip(rng.beta(2, 4, np_)[:, None] * rng.uniform(.4, 1.8, 120), 0, .95)
group = rng.integers(0, 6, np_)
taste &= ~((np.arange(120) % 6 == group[:, None]) & (rng.random((np_, 120)) < .8))
active = np.ones((np_, n))
for p in range(np_):
    r = rng.random()
    if r < .2:
        a = rng.integers(10, n)
        active[p, :a] = 0
    if rng.random() < .4:  # slows down before stopping
        a = rng.integers(20, n + 6)
        for k in range(a, min(n, a + 4)):
            active[p, k] = .6 - .15 * (k - a)
        active[p, min(n, a + 4):] = 0 if rng.random() < .7 else .25
db.executemany("INSERT INTO s_party VALUES (?,?,?,?,0)", [(f"C{p + 1:04d}", f"Demo {FIRST[p % 24]} {LAST[p // 24]}", f"Demo City {p % 40 + 1}", f"Demo State {home[p] % 5 + 1}") for p in range(np_)])

for t, key in enumerate(keys):
    w = taste * (size * active[:, t] * np.exp(rng.normal(0, .35, np_)))[:, None]
    tot = w.sum(0)
    w = np.where(tot > 0, w / np.where(tot > 0, tot, 1), 0) * Q[:, t]
    val = w * price
    rows = []
    for d in range(8):
        g = w[home == d].sum(0)
        rows += [(key, "D", divs[d], items[i][0], float(round(g[i])), float(g[i] * price[i]), float(g[i] * price[i] * (.3 if (i + t) % 7 == 0 else 0))) for i in np.nonzero(g > .5)[0]]
    db.executemany("INSERT INTO s_sales_item VALUES (?,?,?,?,?,?,?)", rows)
    pv = val.sum(1)
    db.executemany("INSERT INTO s_sales_party VALUES (?,?,?,?,?,?)", [(key, "D", divs[home[p]], f"C{p + 1:04d}", float(pv[p]), int(rng.integers(1, 12))) for p in np.nonzero(pv > 1)[0]])
    if t >= n - 13:
        db.executemany("INSERT INTO s_party_item VALUES (?,?,?,?,?)", [(key, f"C{p + 1:04d}", items[i][0], float(w[p, i]), float(val[p, i])) for p, i in zip(*np.nonzero(w > .5))])
        db.executemany("INSERT INTO s_returns VALUES (?,?,?,?,?)", [(key, divs[i % 8], items[i][0], float(Q[i, t] * .02), float(Q[i, t] * .02 * price[i])) for i in range(120)])
        db.executemany("INSERT INTO s_orders VALUES (?,?,?,?,?)", [(key, items[i][0], float(Q[i, t] * 1.06), float(Q[i, t]), float(Q[i, t] * .02)) for i in range(120)])
    v = float(pv.sum())
    db.execute("INSERT INTO s_month_check VALUES (?,?,?,?,?,0)", (key, v, v, v * .8, v * .008))
    db.execute("INSERT INTO s_synced VALUES (?, 'demo')", (key,))
    db.executemany("INSERT INTO s_production VALUES (?,?,?,?,?,?)", [(key, "D", "Q", items[i][0], 0, float(Q[i, t])) for i in range(120)])
    db.executemany("INSERT INTO s_production VALUES (?,?,?,?,?,?)", [(key, "D", "T", c, float(rng.uniform(200, 900)), 0) for c, _, _ in raw])

avg = Q[:, -7:-1].mean(1)
for i in range(120):
    cover = rng.choice([.15, .5, 1.5, 3, 9], p=[.12, .2, .33, .25, .1])
    for d in range(8):
        q = avg[i] * cover * share[d] * rng.uniform(.4, 1.6)
        db.execute("INSERT INTO s_stock VALUES (?,?,?,?,?,?)", ("D", divs[d], items[i][0], round(q), round(q * .02), round(q * (.15 if rng.random() < .1 else 0))))
for i in range(30):
    outs = f"SFP{i + 1:03d}"
    db.execute("INSERT INTO s_bom VALUES (?,1,?,'KG',100,0,'2026-01-01')", (outs, semi[i][0]))
    for k, r in enumerate(rng.choice(45, 5, replace=False)):
        db.execute("INSERT INTO s_bom VALUES (?,?,?,'KG',0,?,'2026-01-01')", (outs, k + 2, raw[r][0], float(round(rng.uniform(10, 30), 2))))
for i in range(112):  # the last products have no recipe on purpose
    code = f"FGP{i + 1:03d}"
    db.execute("INSERT INTO s_bom VALUES (?,1,?,'NOS',1000,0,'2026-01-01')", (code, items[i][0]))
    db.execute("INSERT INTO s_bom VALUES (?,2,?,'KG',0,?,'2026-01-01')", (code, semi[i % 30][0], float(rng.choice([50, 100, 120]))))
    db.execute("INSERT INTO s_bom VALUES (?,3,?,'NOS',0,1010,'2026-01-01')", (code, raw[45 + i % 12][0]))
for c, _, um in raw:
    db.execute("INSERT INTO s_stock VALUES ('D','D1',?,?,0,0)", (c, float(round(rng.uniform(100, 3500) * (1 if um == "KG" else 25)))))
for c, _, _ in semi:
    db.execute("INSERT INTO s_stock VALUES ('D','D1',?,?,0,0)", (c, float(round(rng.uniform(0, 150)))))
db.executemany("INSERT OR REPLACE INTO s_meta VALUES (?,?)", [("demo", "1"), ("complete", "1"), ("synced_on", today.isoformat()), ("synced_at", "made-up data"), ("plan_days", "60"), ("lead_days", "15")])
db.commit()
print("  Made-up data is ready")
