<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Earlier installations may already have the column from harden_score_submission.
        if (!Schema::hasColumn('events', 'results_locked')) {
            Schema::table('events', function (Blueprint $table) {
                $table->boolean('results_locked')->default(false);
            });
        }
    }

    public function down(): void
    {
        // Keep existing result locks, including those created before this migration.
    }
};
