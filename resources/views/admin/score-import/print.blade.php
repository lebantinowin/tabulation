<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Judge score sheet</title>
<style>
    @page { margin: 0; }
    body { margin: 0; font: 9pt/1.15 "DejaVu Sans", sans-serif; color: #16262c; }
    .page { position: relative; width: 840pt; height: 592pt; }
    .page > div { position: absolute; }
    .ink { background: #000; }
    .field { border: .6pt solid #91a2aa; background: #fff; }
    .heading { text-align: center; font-weight: bold; word-wrap: break-word; }
</style>
</head>
<body>
@foreach ($sheets as $sheet)
@foreach ($sheet['pages'] as $page)
<div class="page" style="{{ $loop->last && $loop->parent->last ? '' : 'page-break-after: always;' }}">
    <div style="top: 15pt; left: 29pt; font-size: 9pt; font-weight: bold;">JUDGE SCORE SHEET &nbsp; / &nbsp; {{ $event->usesPoints() ? 'POINTS' : 'WEIGHTED' }}</div>
    <div style="top: 31pt; left: 29pt; width: 485pt; font-size: {{ mb_strlen($event->name) > 53 ? 10 : 14 }}pt; font-weight: bold;">{{ Str::limit($event->name, 114) }}</div>
    <div style="top: 15pt; right: 29pt; width: 275pt; text-align: right;">Page {{ $page['number'] }} of {{ count($sheet['pages']) }} &nbsp; / &nbsp; {{ $sheet['code'] }}</div>
    <div style="top: 33pt; right: 29pt; width: 275pt; text-align: right; font-size: 10pt;"><b>{{ Str::limit($sheet['judgeName'], 76) }}</b></div>
    @foreach($sheet['marks'] as [$x, $y])
        <div class="ink" style="left: {{ $x-7 }}pt; top: {{ $y-7 }}pt; width: 14pt; height: 14pt;"></div>
    @endforeach
    @foreach(str_split($page['bits']) as $bit)
        @if($bit === '1')
            <div class="ink" style="left: {{ $sheet['tagX'] + $loop->index*$sheet['tagPitch'] - 3 }}pt; top: {{ $sheet['tagY']-4 }}pt; width: 6pt; height: 8pt;"></div>
        @endif
    @endforeach
    <div style="top: 110pt; left: 40pt; font-weight: bold;">NO. &nbsp; / &nbsp; CONTESTANT</div>
    @foreach($page['columns'] as $column)
        <div class="heading" style="top: 101pt; left: {{ $sheet['startX'] + $loop->index*$page['width'] + 3 }}pt; width: {{ $page['width'] - 6 }}pt; font-size: {{ mb_strlen($column['name']) > 29 ? 7 : 8 }}pt;">
            {{ Str::limit($column['name'], 53) }}<br>Max {{ $column['max'] }}@if($column['weight'] !== null) &middot; {{ $column['weight'] }}%@endif
        </div>
    @endforeach
    @foreach($page['rows'] as $row)
        @php $y = $sheet['startY'] + $loop->index*$sheet['rowHeight']; @endphp
        <div style="top: {{ $y }}pt; left: 38pt; width: 765pt; border-top: .5pt solid #cdd6da;"></div>
        <div style="top: {{ $y+10 }}pt; left: 40pt; width: 33pt;"><b>#{{ $row['number'] }}</b></div>
        <div style="top: {{ $y+6 }}pt; left: 73pt; width: 156pt; word-wrap: break-word; font-size: {{ mb_strlen($row['name']) > 30 ? 7 : 8 }}pt;">{{ Str::limit($row['name'], 67) }}</div>
        @foreach($page['columns'] as $column)
            @php
                $center = $sheet['startX'] + ($loop->index+.5)*$page['width'];
                $first = $center - (($sheet['digits']+1)*$sheet['pitch'] + $sheet['dotGap'])/2;
            @endphp
            @for($i = 0; $i < $sheet['digits']+2; $i++)
                @php $x = $first + $i*$sheet['pitch'] + ($i >= $sheet['digits'] ? $sheet['dotGap'] : 0); @endphp
                @if($i === $sheet['digits'])
                    <div class="ink" style="left: {{ $x-15.5 }}pt; top: {{ $y+25 }}pt; width: 3pt; height: 3pt;"></div>
                @endif
                <div class="field" style="left: {{ $x-$sheet['boxWidth']/2 }}pt; top: {{ $y+5 }}pt; width: {{ $sheet['boxWidth'] }}pt; height: {{ $sheet['boxHeight'] }}pt;"></div>
            @endfor
        @endforeach
    @endforeach
    <div style="top: 546pt; left: 31pt; font-size: 8pt;">Use dark ink. Write one digit per box, aligned to the decimal point.<br>Leave unused boxes empty. Keep all four black squares visible.</div>
    <div style="top: 556pt; right: 32pt; width: 231pt; border-top: .6pt solid #16262c; padding-top: 3pt; text-align: center;">Judge’s signature</div>
</div>
@endforeach
@endforeach
</body></html>
