<?php

namespace Tests\Feature;

use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentScoringTest extends TestCase
{
    use DatabaseMigrations;

    public function test_simultaneous_mysql_submissions_update_one_score_cell(): void
    {
        $connection = config('database.default');
        $config = config('database.connections.'.$connection);
        if (! in_array($config['driver'], ['mysql', 'mariadb'])) {
            $this->markTestSkipped('Row locking is exercised against MySQL/MariaDB in the database test matrix.');
        }
        $event = Event::create(['name' => 'Concurrent show', 'date' => '2026-12-04']);
        $judge = User::factory()->create(['role' => 'judge', 'event_id' => $event->id, 'is_active' => true]);
        $contestant = Contestant::create(['name' => 'Contestant', 'number' => 1, 'event_id' => $event->id]);
        $criteria = Criteria::create(['name' => 'Criterion', 'event_id' => $event->id]);
        $env = ['APP_ENV' => 'testing', 'DB_URL' => '', 'DB_CONNECTION' => $connection,
            'DB_HOST' => $config['host'], 'DB_PORT' => (string) $config['port'], 'DB_DATABASE' => $config['database'],
            'DB_USERNAME' => $config['username'], 'DB_PASSWORD' => $config['password'] ?? '', 'CACHE_STORE' => 'array'];
        $workers = [];
        for ($i = 1; $i <= 10; $i++) {
            $process = new Process([PHP_BINARY, base_path('tests/Fixtures/submit-score.php'), (string) $judge->id,
                (string) $contestant->id, (string) $criteria->id, (string) $i], base_path(), $env);
            $process->setTimeout(30)->start();
            $workers[] = $process;
        }
        $ids = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $ids[] = trim($worker->getOutput());
        }
        $this->assertCount(1, array_unique($ids));
        $this->assertDatabaseCount('scores', 1);
        $this->assertEquals($ids[0], Score::sole()->id);
    }
}
