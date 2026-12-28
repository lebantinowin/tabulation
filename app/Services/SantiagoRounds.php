<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SantiagoRounds
{
    public const PRELIMS = 'santiago_prelims';
    public const FINAL = 'santiago_final';

    public const CRITERIA = [
        self::PRELIMS => [
            'Casual Wear',
            'Swimsuit',
            'Evening Gown',
            'Preliminary Question and Answer',
            'Beauty, Poise, and Stage Presence',
        ],
        self::FINAL => [
            'Beauty, Poise, and Stage Presence',
            'Final 5 Question and Answer',
        ],
    ];

    public const PLACEMENTS = [
        1 => 'Miss Santiago 2026',
        2 => '1st Runner-Up',
        3 => '2nd Runner-Up',
        4 => '3rd Runner-Up',
        5 => '4th Runner-Up',
    ];

    public static function addCriteria(Event $event): void
    {
        foreach (self::CRITERIA[$event->scoring_preset] as $name) {
            $event->criteria()->create(['name' => $name, 'max_points' => 10, 'weight' => 0]);
        }
    }

    public static function validSetup(Event $event, Collection $criteria, int $contestantCount): bool
    {
        if (! $event->scoring_preset) {
            return true;
        }

        return $event->usesPoints()
            && $criteria->count() === count(self::CRITERIA[$event->scoring_preset])
            && $criteria->every(fn ($criterion) => $criterion->max_points == 10)
            && ($event->scoring_preset === self::FINAL ? $contestantCount === 5 : $contestantCount >= 5);
    }

    // Everyone above the cutoff advances. A tie spanning fifth and sixth needs a decision.
    public static function topFive(array $results): array
    {
        $ranked = collect($results)->whereNotNull('rank');
        $eligible = $ranked->where('rank', '<=', 5);
        $cutoff = $eligible->count() > 5 ? $eligible->last()['rank'] : null;

        return [
            'required' => $eligible->reject(fn ($row) => $row['rank'] === $cutoff)->pluck('contestant.id')->all(),
            'tied' => $eligible->filter(fn ($row) => $row['rank'] === $cutoff)->pluck('contestant.id')->all(),
        ];
    }

    public static function checkFinalists(array $results, array $selected): void
    {
        $selection = self::topFive($results);
        if (count($selected) !== 5 || array_diff($selection['required'], $selected)
            || array_diff($selected, $selection['required'], $selection['tied'])) {
            throw ValidationException::withMessages([
                'contestants' => 'Confirm exactly five finalists. Only a tie at the cutoff can change who advances.',
            ]);
        }
    }

    // Rank decisions apply within one tied group only. They never change a judge's score.
    public static function tieRanks(Collection $ties, array $decisions): array
    {
        $ranks = [];
        foreach ($ties as $first => $group) {
            $available = range($first, $first + $group->count() - 1);
            foreach ($group as $row) {
                $id = $row['contestant']->id;
                $rank = (int) ($decisions[$id] ?? 0);
                if (! in_array($rank, $available, true)) {
                    throw ValidationException::withMessages([
                        'placements' => 'Choose each available placement once for the tied finalists using the official decision.',
                    ]);
                }
                $ranks[$id] = $rank;
                $available = array_diff($available, [$rank]);
            }
        }

        return $ranks;
    }
}
