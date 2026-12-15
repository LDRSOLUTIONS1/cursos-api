<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens') && ! Schema::hasColumn('personal_access_tokens', 'expires_at')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->timestamp('expires_at')->nullable()->index()->after('last_used_at');
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'external_rh_id')) {
                    $table->unsignedBigInteger('external_rh_id')->nullable()->index()->after('id');
                }

                if (! Schema::hasColumn('users', 'category_id')) {
                    $table->unsignedBigInteger('category_id')->nullable()->index()->after('url');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'external_rh_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('external_rh_id');
            });
        }
    }
};
