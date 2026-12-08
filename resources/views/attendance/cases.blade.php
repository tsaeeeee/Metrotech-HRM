@extends('layouts.app')
@section('content')
<link rel="stylesheet" href="{{ asset('assets/workflows.css') }}?v=7">
<header class="page-header page-header-actions">
    <h1>Attendance requests</h1>
    <a class="button button-outline" href="{{ route(auth()->user()->hasRole('employee') ? 'tasks.index' : 'approvals.index', ['tab'=>'attendance']) }}">@include('partials.icon',['name'=>'arrow-left']) Back to Task</a>
</header>
@include('workflows.alerts')
@include('attendance.requests-content')
<script defer src="{{ asset('assets/attendance-requests.js') }}?v=2"></script>
@endsection
