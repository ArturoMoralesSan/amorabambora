<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
</head>
<body style="margin:0;background:#fdfbf6;font-family:Arial,Helvetica,sans-serif;color:#3c3442;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td align="center" style="padding:28px 14px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;overflow:hidden;">
                <tr><td style="background:#4e3c57;padding:20px 28px;color:#fdfbf6;font-size:20px;font-weight:bold;">{{ config('app.name') }}</td></tr>
                <tr><td style="height:5px;line-height:5px;font-size:0;background:#eacb7d;">&nbsp;</td></tr>
                <tr><td style="padding:28px;font-size:15px;line-height:1.6;">@yield('content')</td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
