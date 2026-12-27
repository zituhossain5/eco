<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Your subscription ends on {{ $endsOn }}</title>
</head>
<body style="margin:0;padding:0;background:#eef2f7;font-family:'Segoe UI',Arial,sans-serif;color:#1f2937;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:32px 12px;">
<tr><td align="center">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;">
  <tr><td style="padding:32px;font-size:15px;line-height:1.6;">
    <h1 style="margin:0 0 16px;font-size:22px;color:#111827;">{{ $storeName }}</h1>
    <p style="margin:0 0 16px;">
      @if($daysLeft === 0)
        <strong>Today is the last day of your subscription</strong> ({{ $endsOn }}).
      @else
        Your subscription ends on <strong>{{ $endsOn }}</strong>. That is in <strong>{{ $daysLeft }} {{ $daysLeft === 1 ? 'day' : 'days' }}</strong>.
      @endif
    </p>
    <p style="margin:0 0 16px;">
      @if($lastOpenDay) You then have extra days until {{ $lastOpenDay }}. @endif
      After that the shop closes for customers and {{ $viewOnly ? 'you can look at your dashboard but not change anything' : 'the dashboard only shows the subscription page' }}, until you renew. Nothing is deleted.
    </p>
    <p style="margin:24px 0;"><a href="{{ $link }}" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600;">Renew your subscription</a></p>
    <p style="margin:0;color:#4b5563;font-size:13px;">
      Already paid? Then you can ignore this email.
      @if($support) Questions: {{ implode(', ', $support) }}. @endif
    </p>
  </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
