@php
    $observed = array_values(array_filter($attendanceTrend, fn ($point) => $point['completed'] !== null));
    $peak = max([0, ...array_column($observed, 'completed')]);
    $step = max(1, (int) ceil($peak / 4));
    $ceiling = $step * 4;
    $points = [];
    $line = '';
    $count = count($attendanceTrend);
    foreach ($attendanceTrend as $index => $point) {
        if ($point['completed'] === null) continue;
        $x = $count === 1 ? 370 : 58 + ($index / ($count - 1)) * 624;
        $y = 254 - ($point['completed'] / $ceiling) * 212;
        $x = round($x, 2); $y = round($y, 2);
        if (!$points) {
            $line = "M $x $y";
        } else {
            $previous = $points[count($points) - 1];
            $mid = round(($previous['x'] + $x) / 2, 2);
            // Horizontal control points keep each curve within its real endpoint values.
            $line .= " C $mid {$previous['y']} $mid $y $x $y";
        }
        $points[] = $point + ['x' => $x, 'y' => $y];
    }
    $area = count($points) > 1
        ? $line.' L '.$points[count($points)-1]['x'].' 254 L '.$points[0]['x'].' 254 Z' : '';
    $scheduledTotal = array_sum(array_column($attendanceTrend, 'scheduled'));
    $labelEvery = max(1, (int) ceil(($count - 1) / 6));
@endphp
<div class="attendance-trend" data-attendance-trend>
    <div class="attendance-trend-caption"><span class="trend-legend-dot"></span>Completed shifts <span>· All teams</span></div>
    <div class="attendance-trend-plot">
        <svg class="attendance-trend-svg" viewBox="0 0 720 302" role="group" aria-labelledby="trend-title trend-description">
            <title id="trend-title">Completed attendance by work date</title>
            <desc id="trend-description">Daily completed shifts across all teams. Future dates are not plotted. Focus or tap a point for its count; full status counts are in Report details.</desc>
            <defs>
                <linearGradient id="attendance-line" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0%" stop-color="#087df5"/><stop offset="100%" stop-color="#ba77ed"/>
                </linearGradient>
                <linearGradient id="attendance-fill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#c594f0" stop-opacity=".32"/><stop offset="100%" stop-color="#75baff" stop-opacity=".10"/>
                </linearGradient>
            </defs>
            @for($tick = 0; $tick <= 4; $tick++)
                @php $tickY = 254 - $tick * 53; @endphp
                <text class="trend-axis" x="40" y="{{ $tickY + 4 }}" text-anchor="end">{{ $tick * $step }}</text>
            @endfor
            @foreach($attendanceTrend as $index => $point)
                @if($index % $labelEvery === 0 || $index === $count - 1)
                    @php $labelX = $count === 1 ? 370 : 58 + ($index / ($count - 1)) * 624; @endphp
                    <line class="trend-grid" x1="{{ $labelX }}" x2="{{ $labelX }}" y1="42" y2="254"/>
                    <text class="trend-axis" x="{{ $labelX }}" y="284" text-anchor="middle">{{ $point['label'] }}</text>
                @endif
            @endforeach
            <line class="trend-baseline" x1="58" x2="682" y1="254" y2="254"/>
            @if($area)<path d="{{ $area }}" fill="url(#attendance-fill)"/>@endif
            @if($line)<path class="trend-line" d="{{ $line }}" fill="none" stroke="url(#attendance-line)" stroke-width="3.5"/>@endif
            @foreach($points as $point)
                <g class="trend-point {{ $loop->last ? 'last' : '' }}" tabindex="0" role="img"
                    aria-label="{{ $point['label'] }}: {{ $point['completed'] }} completed, {{ $point['scheduled'] }} scheduled"
                    data-trend-point data-x="{{ $point['x'] }}" data-y="{{ $point['y'] }}"
                    data-label="{{ $point['label'] }}" data-value="{{ $point['completed'] }}" data-scheduled="{{ $point['scheduled'] }}">
                    <title>{{ $point['label'] }}: {{ $point['completed'] }} completed / {{ $point['scheduled'] }} scheduled</title>
                    <circle class="trend-hit" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="12" fill="transparent"/>
                    <circle class="trend-dot" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="5"/>
                </g>
            @endforeach
        </svg>
        <div class="trend-tooltip" role="status" hidden><strong></strong><span></span></div>
    </div>
    @if(!$scheduledTotal)
        <p class="trend-empty">No scheduled shifts in this period.</p>
    @elseif(!$observed)
        <p class="trend-empty">Future period — no attendance recorded yet.</p>
    @elseif(!$peak)
        <p class="trend-empty">No completed shifts yet. See Report details for open shifts and issues.</p>
    @endif
</div>
