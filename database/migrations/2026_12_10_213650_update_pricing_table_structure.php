<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UpdatePricingTableStructure extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $columnsToDrop = [
            'send_invitation',
            'confirm_attendance',
            'confirm_apology',
            'reminder_before_invitation',
            'party_employee',
            'attendance_report_after_invitation',
            'send_congratulations_after_invitation',
            'congratulations_messages',
        ];

        $existingToDrop = array_values(array_filter($columnsToDrop, function ($col) {
            return Schema::hasColumn('pricing', $col);
        }));

        if (!empty($existingToDrop)) {
            Schema::table('pricing', function (Blueprint $table) use ($existingToDrop) {
                $table->dropColumn($existingToDrop);
            });
        }

        // Ensure existing rows have valid JSON in `price` and integer `users_count` before altering column types
        DB::table('pricing')->select('id', 'price', 'users_count')->get()->each(function ($row) {
            $updates = [];
            if ($row->price !== null) {
                $decoded = json_decode($row->price, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                    $updates['price'] = json_encode([]);
                }
            } else {
                $updates['price'] = json_encode([]);
            }

            if (!is_numeric($row->users_count)) {
                $updates['users_count'] = 0;
            } else {
                $updates['users_count'] = (int) $row->users_count;
            }

            if (!empty($updates)) {
                DB::table('pricing')->where('id', $row->id)->update($updates);
            }
        });

        Schema::table('pricing', function (Blueprint $table) {
            $table->integer('users_count')->change();
            $table->json('price')->change();
            if (!Schema::hasColumn('pricing', 'description')) {
                $table->json('description')->nullable()->after('price');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('pricing', function (Blueprint $table) {
            if (Schema::hasColumn('pricing', 'description')) {
                $table->dropColumn('description');
            }
            $table->string('price')->nullable()->change();
            $table->string('users_count')->nullable()->change();
        });
    }
}
