<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reservation_participants')) {
            Schema::table('reservation_participants', function (Blueprint $table) {
                if (!Schema::hasColumn('reservation_participants', 'participant_number')) {
                    $table->unsignedInteger('participant_number')->nullable()->after('reservation_import_id');
                }
                if (!Schema::hasColumn('reservation_participants', 'training_topic')) {
                    $table->string('training_topic')->nullable()->after('position');
                }
                if (!Schema::hasColumn('reservation_participants', 'approval_status')) {
                    $table->string('approval_status', 40)->nullable()->after('grade');
                }
            });
        }

        if (Schema::hasTable('reservation_imports')) {
            Schema::table('reservation_imports', function (Blueprint $table) {
                if (!Schema::hasColumn('reservation_imports', 'sheet_metadata')) {
                    $table->json('sheet_metadata')->nullable()->after('status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('reservation_participants')) {
            Schema::table('reservation_participants', function (Blueprint $table) {
                $cols = array_filter(
                    ['participant_number', 'training_topic', 'approval_status'],
                    fn ($col) => Schema::hasColumn('reservation_participants', $col)
                );
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('reservation_imports') && Schema::hasColumn('reservation_imports', 'sheet_metadata')) {
            Schema::table('reservation_imports', function (Blueprint $table) {
                $table->dropColumn('sheet_metadata');
            });
        }
    }
};
