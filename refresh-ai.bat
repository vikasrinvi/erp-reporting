@echo off
rem Double-click to read the ERP (read only) and calculate everything again.
cd /d "%~dp0"
php artisan ai:refresh
pause
