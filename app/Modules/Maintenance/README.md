# Baidyanath Plant Maintenance & Operations Module (With Blade Views)

## Drop-in Instructions:

1. Copy the `MaintenanceModule` folder into your project's `app/Modules/` directory (or keep it in the root).
2. Copy the contents of `resources/views/maintenance` into your Laravel project's `resources/views/maintenance` directory.
3. Move `2026_11_04_000001_create_maintenance_module_tables.php` to your `database/migrations/` directory.
4. Include `MaintenanceModule/routes/web.php` in your project's `routes/web.php`:
   ```php
   require __DIR__.'/../MaintenanceModule/routes/web.php';
   ```
5. Run migrations:
   ```bash
   php artisan migrate
   ```

## Included Blade Views:
- **`resources/views/maintenance/work_orders.blade.php`** — WOM Report view.
- **`resources/views/maintenance/fuel_logs.blade.php`** — Coal/Petrol Daily Register view.
- **`resources/views/maintenance/ecu_ahu_logs.blade.php`** — ECU/AHU Shift Register view.
