<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Choose your password</title>
</head>
<body style="margin:0;padding:0;background:#eef2f7;font-family:'Segoe UI',Arial,sans-serif;color:#1f2937;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:32px 12px;">
<tr><td align="center">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;">
  <tr><td style="padding:32px;font-size:15px;line-height:1.6;">
    <h1 style="margin:0 0 16px;font-size:22px;color:#111827;">Choose your password</h1>
    <p style="margin:0 0 16px;">You have an account for <strong>{{ $for }}</strong>. Choose your own password to log in.</p>
    <p style="margin:24px 0;"><a href="{{ $link }}" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600;">Choose password</a></p>
    <p style="margin:0 0 16px;">The link works once, for {{ $days }} days. Do not send it to anybody else.</p>
    <p style="margin:0;color:#4b5563;font-size:13px;">
      You did not expect this email? Then you can ignore it.
      @if($support) Questions: {{ implode(', ', $support) }}. @endif
    </p>
  </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
