<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Assets Master
        if (!Schema::hasTable('maintenance_assets')) {
            Schema::create('maintenance_assets', function (Blueprint $table) {
                $table->id();
                $table->string('asset_code')->unique();
                $table->string('name');
                $table->string('section');
                $table->decimal('total_capacity', 12, 2)->nullable();
                $table->string('capacity_unit')->nullable();
                $table->string('status')->default('operational');
                $table->timestamps();
            });
        }

        // Work Orders (WOM)
        if (!Schema::hasTable('maintenance_work_orders')) {
            Schema::create('maintenance_work_orders', function (Blueprint $table) {
                $table->id();
                $table->string('wo_number')->unique();
                $table->foreignId('asset_id')->constrained('maintenance_assets')->onDelete('cascade');
                $table->enum('type', ['corrective', 'preventive', 'breakdown', 'amc_service']);
                $table->enum('priority', ['low', 'medium', 'high', 'critical'])->default('medium');
                $table->enum('status', ['draft', 'permit_pending', 'approved', 'in_progress', 'completed', 'closed'])->default('draft');
                $table->text('problem_description');
                $table->text('mom_summary')->nullable();
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('reported_by')->nullable();
                $table->unsignedBigInteger('assigned_technician_id')->nullable();
                $table->dateTime('downtime_start')->nullable();
                $table->dateTime('downtime_end')->nullable();
                $table->timestamps();
            });
        }

        // Daily Fuel & Coal Logs
        if (!Schema::hasTable('maintenance_daily_fuel_logs')) {
            Schema::create('maintenance_daily_fuel_logs', function (Blueprint $table) {
                $table->id();
                $table->date('log_date');
                $table->enum('fuel_type', ['coal', 'petrol', 'diesel', 'biomass']);
                $table->decimal('opening_stock', 12, 2);
                $table->decimal('received', 12, 2)->default(0);
                $table->decimal('consumed', 12, 2);
                $table->decimal('closing_stock', 12, 2);
                $table->unsignedBigInteger('logged_by')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }

        // ECU / AHU Shift Logs
        if (!Schema::hasTable('maintenance_ecu_ahu_logs')) {
            Schema::create('maintenance_ecu_ahu_logs', function (Blueprint $table) {
                $table->id();
                $table->date('log_date');
                $table->enum('shift', ['morning', 'evening', 'night']);
                $table->foreignId('asset_id')->constrained('maintenance_assets')->onDelete('cascade');
                $table->string('area_section');
                $table->decimal('temperature', 5, 2);
                $table->decimal('humidity', 5, 2);
                $table->decimal('filter_dp', 8, 2);
                $table->string('operational_status')->default('normal');
                $table->unsignedBigInteger('incharge_id')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }

        // AMCs
        if (!Schema::hasTable('maintenance_amcs')) {
            Schema::create('maintenance_amcs', function (Blueprint $table) {
                $table->id();
                $table->string('contract_number')->unique();
                $table->string('vendor_name');
                $table->foreignId('asset_id')->constrained('maintenance_assets')->onDelete('cascade');
                $table->date('start_date');
                $table->date('end_date');
                $table->decimal('cost', 12, 2);
                $table->string('visit_frequency');
                $table->string('status')->default('active');
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_amcs');
        Schema::dropIfExists('maintenance_ecu_ahu_logs');
        Schema::dropIfExists('maintenance_daily_fuel_logs');
        Schema::dropIfExists('maintenance_work_orders');
        Schema::dropIfExists('maintenance_assets');
    }
};
