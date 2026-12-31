# AI & Analytics: setup guide

Everything runs on your own computer. The ERP is only read, and no data is sent to any outside service.

## 1. What you need

- PHP 8.1 or newer, with the `pdo_mysql` and `pdo_sqlite` extensions switched on in `php.ini`
- Composer and Node.js (already needed by this project)
- Python 3.10 or newer (free, python.org). On Windows, tick **Add Python to PATH**

## 2. Get the code

```
git fetch
git checkout ai-analytics
composer install
npm install
npm run build
pip install -r ml/requirements.txt
```

On a new computer also run `copy .env.example .env` (Mac: `cp`) and `php artisan key:generate`.
The module uses the `.venv` folder of the project if there is one. If Python is still not found, write its full path in `.env`, for example `AI_PYTHON=C:\Python312\python.exe` (Mac: `AI_PYTHON=python3`).

## 3. Try it with made-up data (safe on a personal laptop)

```
php artisan ai:refresh --demo
php artisan serve
```

Log in and open **AI & Analytics** in the menu. Pages show a yellow "Made-up data" line.

## 4. Use a local copy of the ERP database

Run `php artisan ai:doctor --choose`. It looks at every database on your local MySQL, picks the one with ERP tables and lists what is missing.
Then run `php artisan ai:refresh`. An older copy also works: everything is calculated as on its last sales day.

## 5. Use the real ERP (office PC only)

Put the read-only login in `.env`. Leave a value empty to use the matching `DB_` value.

```
ERP_DB_HOST=server address
ERP_DB_PORT=3306
ERP_DB_DATABASE=erp
ERP_DB_USERNAME=
ERP_DB_PASSWORD=
```

When the address changes, all months are read again, so local and real data are never mixed.
Then, after office hours, run `php artisan ai:refresh`. The first run reads every month since April 2020.
Later runs read only the latest months. On Windows you can double-click `refresh-ai.bat`.
Use `php artisan ai:refresh --full` to read every month again.

The connection is opened as READ ONLY, so it cannot change the ERP. Please still use a SELECT-only login.

## 6. Check before you trust it

Open **Data check** and compare with the ERP's own reports:

1. The sales total of one finished month
2. The stock of a few top products
3. What `FLAG = 1` on a bill means (now treated as cancelled)
4. That the `gr_` tables are customer returns (shown, not subtracted)
5. One recipe: the materials of one product you know well

Rules are in `config/ai.php`. After changing a sales rule, run `--full`.

## 7. How it works

| Step | Where |
|---|---|
| Read monthly totals from the ERP | `app/Services/Ai/ErpSync.php` |
| Local file with totals and results | `storage/app/ai/ai.sqlite` |
| Forecast, production plan, party risk, suggestions | `ml/analyze.py` |
| Hindi/English assistant | `app/Services/Ai/Assistant.php` |
| Screens | `resources/views/ai` |

- **Forecast:** a gradient boosting model is compared with three simple formulas. The method is chosen on older months and measured on the last 6 months.
- **Production:** need for the next 60 days + safety stock − usable stock. Goods already in production are not subtracted.
- **Party risk:** chance that a party's next 3 months fall below half of its 6-month average.
- **Assistant:** matches your question with about 20 known kinds of questions, then runs one fixed query. It cannot invent a number. Questions it could not answer are kept in the local table `a_unanswered`.

## 8. Keep company data safe

- Never upload `.env`, `storage/app/ai` or exported Excel files. Git already ignores the first two.
- For your portfolio, use only `--demo` data and screenshots.
- Set `AI_ALLOWED_EMAILS=you@example.com,manager@example.com` to limit who can open the module. The project has an open registration page, so do this before sharing it on the office network.
