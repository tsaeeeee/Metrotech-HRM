@extends('mail.layout')

@section('title', 'Metrotech HRM · '.$heading)
@section('heading', $heading)
@section('preheader', $summary)

@section('content')
<p style="margin:0 0 18px">Hello,</p>
<p style="margin:0 0 22px;color:#435b7d">{{ $summary }}</p>
@include('mail.button', ['url' => route($route,$routeParams ?? []), 'label' => $actionLabel])
<p style="margin:0;padding:16px 18px;border-left:4px solid #2d9fea;border-radius:8px;background-color:#edf7ff;color:#435b7d">Sign in to your HRM account to view the latest details.</p>
<p style="margin:22px 0 0;color:#7487a3;font-size:12px;line-height:20px">Updates made close together are grouped into one email.</p>
@endsection
