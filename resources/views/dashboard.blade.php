@extends('layouts.app')

@section('content')
<header class="page-header">
    <h1>{{ $title }}</h1>
</header>

@if ($overview)
    <div class="overview-grid">
        @foreach ($overview as $item)
            <a class="overview-card" href="{{ $item['url'] }}">
                <span>{{ $item['title'] }}</span>
                <strong>{{ number_format($item['count']) }}</strong>
                <span class="card-link">View records →</span>
            </a>
        @endforeach
    </div>
    <section class="panel next-panel">
        <div class="panel-heading"><h2>Next modules</h2></div>
        <div class="next-panel-inner">Employee directory, shift assignments, and timesheet processing are in development.</div>
    </section>
@elseif ($role === \App\Support\Roles::TEAM_LEAD)
    <section class="panel next-panel">
        <div class="panel-heading"><h2>Team operations</h2></div>
        <div class="next-panel-inner">
            <a href="{{ route('worksites.index') }}" class="button button-outline">View Worksites</a>
            <span>Team scheduling and attendance review are in development.</span>
        </div>
    </section>
@else
    <section class="panel next-panel">
        <div class="panel-heading"><h2>Employee portal</h2></div>
        <div class="next-panel-inner">Attendance and schedules will appear here after the next development phase.</div>
    </section>
@endif
@endsection
