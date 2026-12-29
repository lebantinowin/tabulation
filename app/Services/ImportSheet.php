<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Score;
use App\Models\User;

class ImportSheet
{
    /** Keep the printed page identity stable while its scores are being entered. */
    public function layout(Event $event, User $judge): array
    {
        $rows = $event->contestants->map(fn ($c) => [
            'id' => $c->id, 'number' => (string) $c->number, 'name' => $c->name,
        ])->values()->all();
        $columns = $event->criteria->sortBy('id')->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'max' => (int) $c->max_points,
            'weight' => $event->usesPoints() ? null : (float) $c->weight,
        ])->values()->all();
        abort_unless($rows && $columns, 422, 'Add contestants and criteria before printing or importing scores.');

        $revision = (int) $event->score_revision;
        $code = strtoupper(substr(hash('sha256', json_encode([
            'sheet-v1', $event->id, $judge->id, $revision, $rows, $columns,
        ], JSON_THROW_ON_ERROR)), 0, 12));
        $digits = strlen((string) max(array_column($columns, 'max')));
        $pages = [];
        // Geometry in PDF points, also used by the image reader after perspective correction.
        $marks = [[24, 75], [818, 75], [818, 530], [24, 530]];
        $perPage = min(5, (int) floor(570 / (22 * ($digits + 2) + 16)));
        foreach (array_chunk($rows, 11) as $group) {
            foreach (array_chunk($columns, $perPage) as $criteria) {
                $number = count($pages) + 1;
                $tag = substr(hash('sha256', $code.'-'.$number), 0, 10);
                $bits = '11010'.implode('', array_map(
                    fn ($hex) => sprintf('%04b', hexdec($hex)), str_split($tag)
                )).'10011';
                $pages[] = [
                    'number' => $number, 'bits' => $bits, 'rows' => $group, 'columns' => $criteria,
                    'width' => 570 / count($criteria),
                ];
            }
        }

        return compact('rows', 'columns', 'code', 'revision', 'digits', 'marks', 'pages') + [
            'event' => $event->id, 'judge' => $judge->id, 'startX' => 233, 'startY' => 145,
            'rowHeight' => 34, 'boxWidth' => 19, 'boxHeight' => 24, 'pitch' => 22,
            'dotGap' => 6, 'tagX' => 225, 'tagY' => 86, 'tagPitch' => 8,
        ];
    }

    public function review(Event $event, User $judge, bool $lock = false): array
    {
        $sheet = $this->layout($event, $judge);
        $scores = Score::where('judge_id', $judge->id)
            ->whereIn('contestant_id', array_column($sheet['rows'], 'id'))
            ->whereIn('criteria_id', array_column($sheet['columns'], 'id'))
            ->when($lock, fn ($query) => $query->lockForUpdate())->orderBy('id')->get();
        $saved = [];
        foreach ($scores as $score) {
            $key = $score->contestant_id.':'.$score->criteria_id;
            abort_if(isset($saved[$key]), 409, 'Resolve duplicate scores before importing.');
            $saved[$key] = ['value' => $score->score, 'locked' => (bool) $score->finalized_at];
        }
        $sheet['saved'] = $saved;
        $sheet['version'] = hash('sha256', json_encode([$sheet['code'], $saved], JSON_THROW_ON_ERROR));

        return $sheet;
    }
}
