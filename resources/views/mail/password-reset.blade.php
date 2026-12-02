@extends('mail.layout')
@section('title', 'Reset your HRM password')
@section('heading', 'Reset Your Password')
@section('preheader', 'HR/Admin requested a password reset for your Metrotech HRM account.')
@section('content')
<p>Hello {{ $recipientName }},</p>
<p>HR/Admin requested a password reset for your Metrotech HRM account. Use the button below to choose a new password.</p>
@include('mail.button', ['url'=>$resetUrl,'label'=>'Set New Password'])
<p>This link expires in 60 minutes and can be used once. Your current password remains unchanged until you complete the reset.</p>
<p>If you did not expect this request, contact HR/Admin. Please keep this link private.</p>
@endsection
