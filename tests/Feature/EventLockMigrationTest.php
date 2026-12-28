<?php

namespace Tests\Feature;

use App\Services\BulkSelection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EventLockMigrationTest extends TestCase
{
    public function test_legacy_scores_do_not_block_event_locks_and_existing_locks_are_preserved(): void
    {
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::setDefaultConnection('legacy');
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('contestants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->softDeletes();
        });
        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('judge_id');
            $table->unsignedBigInteger('contestant_id');
            $table->unsignedBigInteger('criteria_id');
            $table->softDeletes();
        });
        DB::table('events')->insert(['id' => 1]);
        DB::table('contestants')->insert(['id' => 1, 'event_id' => 1]);
        $cell = ['judge_id' => 1, 'contestant_id' => 1, 'criteria_id' => 1];
        DB::table('scores')->insert($cell);
        DB::table('scores')->insert($cell + ['deleted_at' => now()]);

        $migration = require database_path('migrations/2026_12_04_000000_add_results_locked_to_events_table.php');
        $migration->up();
        $this->assertSame([1], BulkSelection::eligibleIds('contestants', false, null));

        DB::table('events')->where('id', 1)->update(['results_locked' => true]);
        $migration->up();
        $this->assertSame([], BulkSelection::eligibleIds('contestants', false, null));
        $this->assertDatabaseCount('scores', 2);
    }
}
