<?php

namespace Database\Seeders;

use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Seeder;

class BrowserTestSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('e2e', 'testing'), 403, 'Browser fixtures are only available in isolated test environments.');
        $event = Event::create(['name' => 'Browser Test Event', 'date' => '2026-12-04', 'status' => 'ongoing']);
        foreach (['Stage presence', 'Technique'] as $name) {
            Criteria::create(['event_id' => $event->id, 'name' => $name, 'weight' => 50, 'max_points' => 50]);
        }
        foreach (['Alex Rivera', 'Sam Chen'] as $index => $name) {
            Contestant::create(['event_id' => $event->id, 'name' => $name, 'number' => $index + 1]);
        }
        foreach ([1, 2] as $number) {
            User::create(['name' => 'Test Judge '.$number, 'email' => 'judge'.$number.'@example.test', 'password' => 'browser-test-only',
                'role' => 'judge', 'event_id' => $event->id, 'is_active' => true, 'agreement_accepted' => true,
                'login_code' => 'E2E00'.$number]);
        }
        $other = Event::create(['name' => 'Selection Test', 'date' => '2026-11-01']);
        foreach (range(1, 10) as $number) {
            Contestant::create(['event_id' => $other->id, 'name' => 'Entry '.$number, 'number' => $number]);
        }

        $admin = User::create(['name' => 'Test Admin', 'email' => 'admin@example.test', 'password' => 'browser-test-only',
            'role' => 'admin', 'is_active' => true, 'agreement_accepted' => true]);
        $admin->forceFill(['password_changed' => true])->save();

        User::create(['name' => 'Test Superadmin', 'email' => 'superadmin@example.test',
            'password' => 'browser-test-only', 'role' => 'superadmin', 'is_active' => true]);
        foreach ([1, 2] as $number) {
            User::create(['name' => 'Unassigned Judge '.$number, 'email' => 'unassigned'.$number.'@example.test',
                'password' => 'browser-test-only', 'role' => 'judge']);
        }
    }
}
