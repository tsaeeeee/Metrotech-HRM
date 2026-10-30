@extends('mail.layout')

@section('title', 'Your payslip is ready · Metrotech HRM')
@section('heading', 'Your Payslip Is Ready')
@section('preheader', 'Your payslip is attached. Use the PDF password provided in this email to open it.')

@section('content')
<p style="margin:0 0 18px">Hello,</p>
<p style="margin:0 0 26px;color:#435b7d">Your password-protected payslip for <strong>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $period)->format('F Y') }}</strong> is attached.</p>
<p style="margin:0 0 10px;color:#7487a3;font-size:11px;font-weight:700;letter-spacing:1px">PAYSLIP DETAILS</p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f6f8fc" style="border:1px solid #dfe7f2;border-radius:12px;font-size:13px;line-height:21px">
    <tr><td width="38%" style="padding:12px 16px;color:#6b7f9e;vertical-align:top">Payroll period</td><td style="padding:12px 16px;font-weight:700">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $period)->format('F Y') }}</td></tr>
    <tr><td style="padding:12px 16px;border-top:1px solid #e5ecf4;color:#6b7f9e;vertical-align:top">Reference</td><td style="padding:12px 16px;border-top:1px solid #e5ecf4;font-weight:700;word-break:break-word">{{ $reference }}</td></tr>
    <tr><td style="padding:12px 16px;border-top:1px solid #e5ecf4;color:#6b7f9e;vertical-align:top">PDF password</td><td style="padding:12px 16px;border-top:1px solid #e5ecf4;word-break:break-all"><code style="font-family:Consolas,monospace;font-size:13px;color:#172b4d">{{ $pdfPassword }}</code></td></tr>
    <tr><td style="padding:12px 16px;border-top:1px solid #e5ecf4;color:#6b7f9e;vertical-align:top">Attachment</td><td style="padding:12px 16px;border-top:1px solid #e5ecf4;font-weight:700">Password-protected PDF</td></tr>
</table>
@include('mail.button', ['url' => route('payroll.index', ['period' => $period]), 'label' => 'Open Payroll'])
<p style="margin:0;padding:16px 18px;border-left:4px solid #2d9fea;border-radius:8px;background-color:#edf7ff;color:#435b7d">Open the attached PDF and enter the password shown above. Keep this email and your payslip private.</p>
<p style="margin:22px 0 0;color:#7487a3;font-size:12px;line-height:20px">This email and its attachment are confidential and intended only for the recipient.</p>
@endsection
