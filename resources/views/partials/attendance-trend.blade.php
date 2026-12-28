@php
    $minutes = request('metric') === 'minutes';
    $chartParams = request()->only('range','month','from','to','day');
    $colors = ['#114a81','#007d71','#bb5415','#8257b7','#bb3560','#2669cb','#637a1e','#a06c00','#0784a1'];
    $observed = array_values(array_filter($attendanceTrend, fn ($p) => $p['present'] !== null));
    $peak = max([0, ...array_column($observed, 'present')]);
    if ($minutes) {
        $peak = 0;
        foreach ($minuteSeries as $series) $peak = max($peak, max($series['daily']));
    }
    $step = $minutes ? max(30, (int) ceil($peak / 120)*30) : max(1, (int) ceil($peak / 4));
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
    <nav class="report-modes" aria-label="Report metric">
        <a href="{{ request()->url().'?'.http_build_query($chartParams) }}#attendance-report" @if(!$minutes) aria-current="page" @endif>Clock-ins</a>
        <a href="{{ request()->url().'?'.http_build_query($chartParams+['metric'=>'minutes']) }}#attendance-report" @if($minutes) aria-current="page" @endif>Recorded minutes</a>
    </nav>
    @if($minutes && $minuteSeries)
        <div class="minutes-legend" role="group" aria-label="Show or hide employees">
            @foreach($minuteSeries as $n=>$series)
                <button type="button" aria-pressed="true" data-series-toggle="{{ $n }}" title="{{ $series['number'] }}"><i style="background:{{ $colors[$n % count($colors)] }}"></i>{{ $series['name'] }}</button>
            @endforeach
        </div>
    @endif
    <div class="attendance-trend-plot">
        <svg class="attendance-trend-svg attendance-bar-svg" viewBox="0 0 {{ $width }} 230" role="group" aria-labelledby="trend-title trend-description">
            <title id="trend-title">{{ $minutes ? 'Recorded minutes per employee' : 'Attendance by local clock-in date' }}</title>
            <desc id="trend-description">{{ $minutes ? 'Daily recorded minutes by local clock-in date. Gaps indicate no recorded duration.' : 'Daily clock-ins across all teams. Focus or tap a bar for details.' }}</desc>
            @for($tick=0;$tick<=4;$tick++)
                @php $y=196-$tick*44; @endphp
                <line class="trend-grid" x1="58" x2="{{ $width-38 }}" y1="{{ $y }}" y2="{{ $y }}"/>
                <text class="trend-axis" x="40" y="{{ $y+4 }}" text-anchor="end">{{ $tick*$step }}</text>
            @endfor
            @if($minutes)
                @foreach($minuteSeries as $n=>$series)
                    @php
                        $path=''; $dots=[]; $move=true;
                        foreach($attendanceTrend as $k=>$day) {
                            $value=$series['daily'][$day['date']] ?? null;
                            if($value===null || $day['present']===null) { $move=true; continue; }
                            $px=round(58+($k+.5)*$slot,2); $py=round(196-$value/$ceiling*176,2);
                            $path.=($move?'M':'L').$px.' '.$py;
                            $dots[]=[$px,$py]; $move=false;
                        }
                    @endphp
                    <g data-series="{{ $n }}" fill="{{ $colors[$n % count($colors)] }}" pointer-events="none">
                        <path d="{{ $path }}" stroke="{{ $colors[$n % count($colors)] }}" stroke-width="2" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
                        @foreach($dots as [$px,$py])<circle cx="{{ $px }}" cy="{{ $py }}" r="{{ $count>45 ? 1.5 : 3 }}"/>@endforeach
                    </g>
                @endforeach
            @endif
            @foreach($attendanceTrend as $index=>$point)
                @php $x=58+($index+.5)*$slot; $height=($point['present'] ?? 0)/$ceiling*176; $y=196-$height; @endphp
                @if(in_array($index, $labelIndices, true))
                    <text class="trend-axis trend-date-axis" x="{{ $x }}" y="221" text-anchor="middle">{{ $point['label'] }}</text>
                @endif
                @if($minutes && $point['present']!==null)
                    @php
                        $values = array_map(fn ($s) => $s['daily'][$point['date']] ?? null, $minuteSeries);
                    @endphp
                    <g class="minute-day" tabindex="0" role="img" data-trend-point data-x="{{ $x }}" data-y="86"
                       data-label="{{ $point['label'] }}" data-minutes='@json($values)' aria-label="{{ $point['label'] }}">
                        <rect x="{{ $x-$slot/2 }}" y="20" width="{{ $slot }}" height="176" fill="transparent"/>
                    </g>
                @elseif($point['present']!==null)
                    <g class="trend-bar" tabindex="0" role="img" data-trend-point data-x="{{ $x }}" data-y="{{ $y }}" data-label="{{ $point['label'] }}" data-value="{{ $point['present'] }}" data-scheduled="{{ $point['scheduled'] }}"
                       aria-label="{{ $point['label'] }}: {{ $point['present'] }} clock-ins, {{ $point['scheduled'] }} scheduled">
                        <title>{{ $point['label'] }}: {{ $point['present'] }} clock-ins / {{ $point['scheduled'] }} scheduled</title>
                        <rect x="{{ $x-$slot/2 }}" y="20" width="{{ $slot }}" height="176" fill="transparent"/>
                        <rect class="attendance-bar" x="{{ $x-$barWidth/2 }}" y="{{ $y }}" width="{{ $barWidth }}" height="{{ $height }}" rx="3"/>
                        @if($point['present']===0)<line class="bar-zero" x1="{{ $x-$barWidth/2 }}" x2="{{ $x+$barWidth/2 }}" y1="196" y2="196"/>@endif
                    </g>
                @endif
            @endforeach
            @if($minutes ? !$minuteSeries : !$peak)
                <text class="trend-empty-label" x="{{ $width / 2 }}" y="95" text-anchor="middle">{{ $minutes ? 'No recorded minutes' : 'No clock-ins in this period' }}</text>
            @endif
        </svg>
        <div class="trend-tooltip" role="status" hidden><strong></strong><span></span></div>
    </div>
    @if($minutes)
    @elseif(!$scheduledTotal && !$peak)<p class="trend-empty">No scheduled shifts in this period.</p>
    @elseif(!$observed)<p class="trend-empty">Future period — no attendance recorded yet.</p>
    @elseif(!$peak)<p class="trend-empty">No clock-ins yet.</p>@endif
</div>
