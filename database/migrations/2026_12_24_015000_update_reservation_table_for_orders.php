<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UpdateReservationTableForOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('reservation', function (Blueprint $table) {
            if (!Schema::hasColumn('reservation', 'order_id')) {
                $table->unsignedBigInteger('order_id')->nullable()->after('id');
            }
            if (!Schema::hasColumn('reservation', 'employee_price')) {
                $table->decimal('employee_price', 10, 2)->nullable()->after('package_price');
            }
            if (!Schema::hasColumn('reservation', 'office_rate')) {
                $table->string('office_rate')->nullable()->after('office_name');
            }
            if (!Schema::hasColumn('reservation', 'country_id')) {
                $table->unsignedBigInteger('country_id')->nullable()->after('office_rate');
            }
            if (Schema::hasColumn('reservation', 'employees_count')) {
                $table->dropColumn('employees_count');
            }
            if (Schema::hasColumn('reservation', 'image')) {
                $table->dropColumn('image');
            }
        });

        // Allow derived/optional columns to be nullable when an order has no matching event or optional fields are omitted
        DB::statement("ALTER TABLE `reservation`
            MODIFY `employee_name` VARCHAR(255) NULL DEFAULT NULL,
            MODIFY `office_name` VARCHAR(255) NULL DEFAULT NULL,
            MODIFY `event_name` VARCHAR(255) NULL DEFAULT NULL,
            MODIFY `event_date` DATE NULL DEFAULT NULL,
            MODIFY `event_address` VARCHAR(255) NULL DEFAULT NULL,
            MODIFY `events_count` VARCHAR(200) NULL DEFAULT NULL,
            MODIFY `package_price` VARCHAR(200) NULL DEFAULT NULL,
            MODIFY `mobile` VARCHAR(100) NULL DEFAULT NULL
        ");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('reservation', function (Blueprint $table) {
            if (Schema::hasColumn('reservation', 'order_id')) {
                $table->dropColumn('order_id');
            }
            if (Schema::hasColumn('reservation', 'employee_price')) {
                $table->dropColumn('employee_price');
            }
            if (Schema::hasColumn('reservation', 'office_rate')) {
                $table->dropColumn('office_rate');
            }
            if (Schema::hasColumn('reservation', 'country_id')) {
                $table->dropColumn('country_id');
            }
            if (!Schema::hasColumn('reservation', 'employees_count')) {
                $table->string('employees_count', 200)->nullable();
            }
            if (!Schema::hasColumn('reservation', 'image')) {
                $table->string('image', 255)->nullable();
            }
        });
    }
}
