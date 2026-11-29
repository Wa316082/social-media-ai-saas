<!doctype html>
<html lang="en">
<body style="font-family:Arial,sans-serif;line-height:1.6;color:#18212e">
<h2>You're invited to {{ config('app.name') }}</h2>
<p>Hello {{ $staffName }},</p>
<p>Your Super Admin invited you to the platform staff dashboard. Set your password and verify your email using the link below. The link expires after 48 hours.</p>
<p><a href="{{ $invitationUrl }}">Accept staff invitation</a></p>
<p>If you weren't expecting this invitation, ignore this email.</p>
</body>
</html>
