@php
    $observed = array_values(array_filter($attendanceTrend, fn ($p) => $p['completed'] !== null));
    $peak = max([0, ...array_column($observed, 'completed')]);
    $step = max(1, (int) ceil($peak / 4));
    $ceiling = $step * 4;
    $count = count($attendanceTrend);
    // Fixed coordinate space: every selected day fits the available card width.
    $width = 850;
    $plotWidth = $width - 96;
    $slot = $plotWidth / max(1,$count);
    $barWidth = min(38, $slot * .62);
    $scheduledTotal = array_sum(array_column($attendanceTrend, 'scheduled'));
    // Evenly space at most seven labels, including both ends of the selected range.
    $labelCount = min(7, $count);
    $labelIndices = $labelCount > 1
        ? array_map(fn ($i) => (int) round($i * ($count - 1) / ($labelCount - 1)), range(0, $labelCount - 1))
        : ($labelCount === 1 ? [0] : []);
@endphp
<div class="attendance-trend" data-attendance-trend>
    <div class="attendance-trend-caption"><span class="trend-legend-dot"></span>Completed shifts</div>
    <div class="attendance-trend-plot">
        <svg class="attendance-trend-svg attendance-bar-svg" viewBox="0 0 {{ $width }} 230" role="group" aria-labelledby="trend-title trend-description">
            <title id="trend-title">Completed attendance by work date</title>
            <desc id="trend-description">Daily completed shifts across all teams, shown as bars. Future dates are not plotted. Focus or tap a bar for its count; full status counts are available in Attendance records.</desc>
            @for($tick=0;$tick<=4;$tick++)
                @php $y=196-$tick*44; @endphp
                <line class="trend-grid" x1="58" x2="{{ $width-38 }}" y1="{{ $y }}" y2="{{ $y }}"/>
                <text class="trend-axis" x="40" y="{{ $y+4 }}" text-anchor="end">{{ $tick*$step }}</text>
            @endfor
            @foreach($attendanceTrend as $index=>$point)
                @php $x=58+($index+.5)*$slot; $height=($point['completed'] ?? 0)/$ceiling*176; $y=196-$height; @endphp
                @if(in_array($index, $labelIndices, true))
                    <text class="trend-axis trend-date-axis" x="{{ $x }}" y="216" text-anchor="middle">{{ $point['label'] }}</text>
                @endif
                @if($point['completed']!==null)
                    <g class="trend-bar" tabindex="0" role="img" data-trend-point data-x="{{ $x }}" data-y="{{ $y }}" data-label="{{ $point['label'] }}" data-value="{{ $point['completed'] }}" data-scheduled="{{ $point['scheduled'] }}"
                       aria-label="{{ $point['label'] }}: {{ $point['completed'] }} completed, {{ $point['scheduled'] }} scheduled">
                        <title>{{ $point['label'] }}: {{ $point['completed'] }} completed / {{ $point['scheduled'] }} scheduled</title>
                        <rect x="{{ $x-$slot/2 }}" y="20" width="{{ $slot }}" height="176" fill="transparent"/>
                        <rect class="attendance-bar" x="{{ $x-$barWidth/2 }}" y="{{ $y }}" width="{{ $barWidth }}" height="{{ $height }}" rx="3"/>
                        @if($point['completed']===0)<line class="bar-zero" x1="{{ $x-$barWidth/2 }}" x2="{{ $x+$barWidth/2 }}" y1="196" y2="196"/>@endif
                    </g>
                @endif
            @endforeach
            @if(!$peak)
                <text class="trend-empty-label" x="{{ $width / 2 }}" y="104" text-anchor="middle">No completed shifts in this period</text>
                <text class="trend-empty-hint" x="{{ $width / 2 }}" y="124" text-anchor="middle">Results will appear when attendance is recorded</text>
            @endif
        </svg>
        <div class="trend-tooltip" role="status" hidden><strong></strong><span></span></div>
    </div>
    @if(!$scheduledTotal)<p class="trend-empty">No scheduled shifts in this period.</p>
    @elseif(!$observed)<p class="trend-empty">Future period — no attendance recorded yet.</p>
    @elseif(!$peak)<p class="trend-empty">No completed shifts yet.</p>@endif
</div>
