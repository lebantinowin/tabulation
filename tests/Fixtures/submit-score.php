<?php

use App\Models\User;
use App\Services\ScoreService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')) {
    throw new RuntimeException('Concurrent score fixture requires the testing environment.');
}

$judge = User::findOrFail($argv[1]);
Auth::setUser($judge);
$score = app(ScoreService::class)->save($judge, [
    'contestant_id' => (int) $argv[2], 'criteria_id' => (int) $argv[3], 'score' => (int) $argv[4],
]);
echo $score->id;
