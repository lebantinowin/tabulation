@extends('layouts.app')
@section('title', 'Import scores')
@section('content')
<div id="score-import" data-submit="{{ route('score-import.store', [$event, $judge]) }}"
     data-return="{{ route('events.show', $event) }}#event-progress-{{ $event->id }}" data-csrf="{{ csrf_token() }}">
    <script type="application/json" id="import-data">{!! json_encode($sheet, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_THROW_ON_ERROR) !!}</script>
    <a class="import-back" href="{{ route('events.show', $event) }}"><i class="fas fa-arrow-left"></i> Judging progress</a>
    <div class="page-header">
        <div><h1>Import scores</h1><p class="text-muted">{{ $event->name }}</p></div>
        <x-scoring-summary :event="$event" />
    </div>

    <section class="sheet-panel">
        <div class="import-context">
            <div>
                <label for="sheet-judge">Judge</label>
                <select id="sheet-judge">
                    @foreach($judges as $person)
                        <option value="{{ route('score-import.show', [$event, $person]) }}" @selected($person->is($judge))>{{ $person->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <strong>{{ count($sheet['rows']) }} {{ Str::plural('contestant', count($sheet['rows'])) }} &middot; {{ count($sheet['columns']) }} {{ count($sheet['columns']) === 1 ? 'criterion' : 'criteria' }}</strong>
                <p>Sheet code <b>{{ $sheet['code'] }}</b></p>
            </div>
            <a class="btn btn-primary" target="_blank" rel="noopener" href="{{ route('score-import.print', [$event, $judge]) }}"><i class="fas fa-print"></i> Print score sheet</a>
        </div>
        <div class="import-options">
            <section>
                <h2><i class="fas fa-file-excel"></i> Spreadsheet</h2>
                <p>Enter the raw scores for each contestant. Keep the column headings and leave missing scores blank.</p>
                <div class="sheet-controls">
                    <button type="button" class="btn" data-format="xlsx"><i class="fas fa-download"></i> Excel template</button>
                    <button type="button" class="btn" data-format="csv"><i class="fas fa-download"></i> CSV template</button>
                </div>
                <input id="sheet-files" type="file" accept=".xlsx,.xls,.xlsm,.xlsb,.ods,.csv,.tsv" multiple hidden>
                <button type="button" class="btn btn-primary" data-upload="sheet-files"><i class="fas fa-file-upload"></i> Choose spreadsheets</button>
                <small>CSV, TSV, Excel or OpenDocument</small>
            </section>
            <section>
                <h2><i class="fas fa-camera"></i> Handwritten sheet</h2>
                <p>Use the printed sheet for this judge. Write one digit per box in dark ink. Keep the decimal point in place.</p>
                <div class="digit-example" aria-label="Example for a score of 8.50">
                    @for ($i = 1; $i < $sheet['digits']; $i++)<span></span>@endfor<span>8</span>.<span>5</span><span>0</span>
                    <small>Example</small>
                </div>
                <input id="sheet-photos" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden>
                <button type="button" class="btn btn-primary" data-upload="sheet-photos"><i class="fas fa-camera"></i> Choose photos</button>
                <small>JPG, PNG or WebP &middot; One full page per photo, all four corners visible</small>
            </section>
        </div>
        <div class="import-help"><i class="fas fa-shield-alt"></i> Files stay on this device. Review the values before saving them to {{ $judge->name }}’s sheet.</div>
    </section>
    <p id="import-message" role="status" hidden></p>
    <section id="sheet-review" class="sheet-panel" hidden>
        <div class="review-heading">
            <div><h2>Review scores</h2><p id="review-label"></p></div>
            <button type="button" class="btn" id="clear-import">Clear preview</button>
        </div>
        <div class="review-scroll">
            <table>
                <thead><tr><th>Contestant</th><th>Criterion</th><th>Source</th><th>Saved</th><th>Score</th><th>Review</th></tr></thead>
                <tbody id="review-rows"></tbody>
            </table>
        </div>
        <div class="review-footer">
            <div>
                <strong id="review-count" role="status"></strong>
                <label id="replace-label" hidden><input type="checkbox" id="replace-drafts"> Replace the changed draft scores</label>
                <label><input type="checkbox" id="verify-import"> I checked the scores against {{ $judge->name }}’s sheet.</label>
            </div>
            <div class="sheet-controls">
                <button type="button" id="save-import" class="btn" disabled>Save drafts</button>
                <button type="button" id="review-complete" class="btn btn-primary" disabled>Review for finalization</button>
            </div>
        </div>
    </section>
    <section id="complete-review" class="sheet-panel" hidden>
        <div class="review-heading">
            <div>
                <h2>Complete sheet &middot; {{ $judge->name }}</h2>
                <p>Check all {{ count($sheet['rows']) * count($sheet['columns']) }} scores, including earlier drafts. Nothing will be locked until you confirm.</p>
            </div>
            <button type="button" id="edit-preview" class="btn">Back to edits</button>
        </div>
        <div class="review-scroll">
            <table>
                <thead><tr><th>Contestant</th>
                    @foreach($sheet['columns'] as $column)
                        <th>{{ $column['name'] }}<br>Max {{ $column['max'] }}</th>
                    @endforeach
                </tr></thead>
                <tbody id="complete-scores"></tbody>
            </table>
        </div>
        <div class="review-footer">
            <label><input type="checkbox" id="confirm-complete"> I reviewed the entire sheet for {{ $judge->name }} and authorize locking it.</label>
            <button type="button" id="finalize-import" class="btn btn-primary" disabled><i class="fas fa-lock"></i> Save and finalize</button>
        </div>
    </section>
</div>
@endsection
