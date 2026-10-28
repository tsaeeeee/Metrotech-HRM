<!doctype html>
<html lang="en"><body style="margin:0;background:#f3f6fb;color:#23344e;font-family:Arial,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td style="padding:28px 16px">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:auto;background:#ffffff;border:1px solid #dfe6ef">
<tr><td style="padding:24px;background:#0c2854;color:#ffffff;font-size:20px;font-weight:bold">Metrotech HRM</td></tr>
<tr><td style="padding:24px;line-height:1.7">
<h1 style="margin:0 0 16px;font-size:22px">Your payslip is ready</h1>
<p>Your password-protected payslip for <strong>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m',$period)->format('F Y') }}</strong> is attached.</p>
<p style="color:#64748b">Reference: {{ $reference }}</p>
<p><a href="{{ route('payroll.index',['period'=>$period]) }}" style="display:inline-block;padding:10px 18px;background:#1658b5;color:#ffffff;text-decoration:none;border-radius:6px">Open Payroll</a></p>
<p>Sign in to your HRM account and open this payslip to view its PDF password. The password is not included in this email.</p>
<p style="font-size:12px;color:#64748b">This is an automated message. Please contact HR if you need help. This email and its attachment are confidential and intended only for the recipient.</p>
</td></tr></table></td></tr></table></body></html>
