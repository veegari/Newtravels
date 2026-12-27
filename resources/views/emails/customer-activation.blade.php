<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activate your Umepata account</title>
</head>
<body style="margin:0;padding:32px 16px;background:#f5f6f4;font-family:Arial,sans-serif;color:#17211b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e5e9e5;border-radius:12px;">
        <tr>
            <td style="padding:32px;">
                <a href="{{ rtrim(config('app.url'), '/') }}" style="display:inline-block;text-decoration:none;">
                    <img src="{{ rtrim(config('app.url'), '/') }}/assets/img/umepata-logo.png" alt="Umepata" width="190" style="display:block;width:190px;max-width:100%;height:auto;border:0;">
                </a>
                <h1 style="font-size:22px;margin:28px 0 12px;">Activate your account</h1>
                <p style="line-height:1.6;">Hello {{ $user->first_name }},</p>
                <p style="line-height:1.6;">Welcome to Umepata. Please activate your account using the button below.</p>
                <p style="margin:28px 0;">
                    <a href="{{ $activationUrl }}" style="display:inline-block;padding:13px 22px;background:#083e27;color:#ffffff;text-decoration:none;border-radius:7px;font-weight:700;">Activate account</a>
                </p>
                <p style="line-height:1.6;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $activationUrl }}" style="color:#083e27;overflow-wrap:anywhere;">{{ $activationUrl }}</a></p>
                <p style="font-size:13px;line-height:1.6;color:#66736a;">{{ $ignoreMessage }}</p>
                <hr style="border:0;border-top:1px solid #e5e9e5;margin:28px 0;">
                <p style="font-size:12px;color:#66736a;margin:0;">Umepata · More within reach</p>
            </td>
        </tr>
    </table>
</body>
</html>
