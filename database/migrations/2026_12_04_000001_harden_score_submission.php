<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('scores')->select('judge_id', 'contestant_id', 'criteria_id')
            ->groupBy('judge_id', 'contestant_id', 'criteria_id')->havingRaw('COUNT(*) > 1')->exists();

        if ($duplicates) {
            throw new RuntimeException('Duplicate score rows exist. Back up and reconcile them before migrating; no scores have been deleted.');
        }

        Schema::table('scores', function (Blueprint $table) {
            $table->decimal('score', 10, 2)->change();
            $table->unique(['judge_id', 'contestant_id', 'criteria_id'], 'scores_judge_contestant_criteria_unique');
        });
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('results_locked')->default(false);
        });
    }

    public function down(): void
    {
        // Keep the wider numeric column so rollback cannot truncate existing scores.
        // InnoDB may reuse the composite index for the judge foreign key.
        Schema::table('scores', fn (Blueprint $table) => $table->index('judge_id', 'scores_judge_id_rollback_index'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('results_locked'));
        Schema::table('scores', fn (Blueprint $table) => $table->dropUnique('scores_judge_contestant_criteria_unique'));
    }
};
