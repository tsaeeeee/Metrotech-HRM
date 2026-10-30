@extends('mail.layout')

@section('title', 'Metrotech HRM — Email Delivery Test')
@section('heading', 'Your HRM Email Is Connected')
@section('preheader', 'A test notification from Metrotech HRM. No employee or payroll data is included.')

@section('content')
<p style="margin:0 0 18px">Hello,</p>
<p style="margin:0 0 26px;color:#435b7d">This is a test email from <strong>Metrotech HRM</strong>. If you can read this message, the test email has reached your inbox.</p>
<p style="margin:0 0 10px;color:#7487a3;font-size:11px;font-weight:700;letter-spacing:1px">EMAIL DETAILS</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f6f8fc" style="border:1px solid #dfe7f2;border-radius:12px;font-size:13px;line-height:21px">
    <tr><td width="38%" style="padding:12px 16px;color:#6b7f9e;vertical-align:top">Application</td><td style="padding:12px 16px;font-weight:700">Metrotech HRM</td></tr>
    <tr><td style="padding:12px 16px;border-top:1px solid #e5ecf4;color:#6b7f9e;vertical-align:top">Message type</td><td style="padding:12px 16px;border-top:1px solid #e5ecf4;font-weight:700">Email delivery test</td></tr>
</table>
@include('mail.button', ['url' => route('login'), 'label' => 'Access HRM System'])
<p style="margin:0;padding:16px 18px;border-left:4px solid #2d9fea;border-radius:8px;background-color:#edf7ff;color:#435b7d">No employee or payroll data is included. No action is required.</p>
@endsection
