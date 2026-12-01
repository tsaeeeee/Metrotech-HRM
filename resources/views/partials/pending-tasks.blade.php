<section class="pending-task-card" aria-labelledby="my-tasks-title" data-pending-tasks="{{ $pendingTasks['total'] }}">
    <a class="pending-task-summary" href="{{ route($pendingTasks['route']) }}">
        <span class="pending-task-icon" aria-hidden="true">@include('partials.icon', ['name'=>'shield'])</span>
        <span class="pending-task-heading"><strong id="my-tasks-title">My Tasks</strong><span>{{ $pendingTasks['total'] ? 'Pending action' : 'You’re all caught up' }}</span></span>
        <strong class="pending-task-total">{{ number_format($pendingTasks['total']) }}</strong>
    </a>
    <div class="pending-task-links">
        @foreach(['leave'=>'Leave', 'timesheet'=>'Timesheets', 'payroll'=>'Payroll','attendance'=>'Attendance'] as $kind=>$label)
            @if(($pendingTasks['counts'][$kind] ?? 0) > 0)
                <a class="pending-task-category" href="{{ route($pendingTasks['route'], ['kind'=>$kind]) }}"><span>{{ $label }}</span><strong>{{ $pendingTasks['counts'][$kind] }}</strong></a>
            @endif
        @endforeach
        <a class="pending-task-open" href="{{ route($pendingTasks['route']) }}">View tasks @include('partials.icon', ['name'=>'arrow-right'])</a>
    </div>
</section>
