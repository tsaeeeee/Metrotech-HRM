@extends('mail.layout')
@section('title', 'Your Metrotech HRM Access')
@section('heading', 'Your HRM Access Is Ready')
@section('preheader', 'Activate your Metrotech HRM account and choose your password.')
@section('content')
<p>Hello {{ $recipientName }},</p>
<p>HR/Admin has created your Metrotech HRM account. Choose your own password to activate your access.</p>
@include('mail.button', ['url'=>$activationUrl,'label'=>'Activate My Account'])
<p>This personal link expires in 24 hours and can be used once. After activation, sign in using your work email and the password you chose.</p>
<p>Please keep this link private. If it has expired or you did not expect this invitation, contact HR/Admin.</p>
@endsection
