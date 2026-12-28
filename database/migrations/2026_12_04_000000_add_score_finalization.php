<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scores', function (Blueprint $table) {
            $table->timestamp('finalized_at')->nullable();
        });

        // Preserve earlier judge locks without changing scores or their last saved times.
        DB::table('scores')->where('is_locked', true)->whereNull('deleted_at')
            ->update(['finalized_at' => DB::raw('COALESCE(locked_at, updated_at, created_at, CURRENT_TIMESTAMP)')]);

        Schema::table('events', function (Blueprint $table) {
            // Offline submissions from before a reset must not refill a cleared sheet.
            $table->unsignedInteger('score_revision')->default(0);
        });
    }

    public function down(): void
    {
        DB::table('scores')->whereNotNull('finalized_at')
            ->update(['is_locked' => true, 'locked_at' => DB::raw('finalized_at')]);
        Schema::table('scores', fn (Blueprint $table) => $table->dropColumn('finalized_at'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('score_revision'));
    }
};
