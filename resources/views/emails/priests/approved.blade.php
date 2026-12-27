@php
    // Table layout and inline styles, because email apps ignore most modern CSS. Same look as the
    // website's emails (website repo: resources/views/emails/layout.blade.php).
    // The logo travels inside the email; if the file is missing, the band shows the name as text.
    $logoPath = resource_path('images/email/logo-white.png');
    $logoSrc = ! is_file($logoPath) ? null : (isset($message) && $message instanceof \Illuminate\Mail\Message
        ? $message->embed($logoPath)
        : 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>Your priest profile is live on Pooja Go</title>
    <style>
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        @media only screen and (max-width: 620px) {
            .pg-shell { width: 100% !important; }
            .pg-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .pg-h1 { font-size: 23px !important; line-height: 30px !important; }
            .pg-stack td { display: block !important; width: auto !important; }
            .pg-stack .pg-label { padding-bottom: 0 !important; }
            .pg-stack .pg-value { padding-left: 18px !important; padding-top: 2px !important; border-top: 0 !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f5ede0; font-family:Arial, Helvetica, sans-serif; color:#3b2a22;">
    <div style="display:none; font-size:1px; color:#f5ede0; line-height:1px; max-height:0; max-width:0; opacity:0; overflow:hidden;">Devotees can now find you and book you. Here is your page to share.</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f5ede0;">
        <tr>
            <td align="center" style="padding:28px 12px;">
                <table role="presentation" class="pg-shell" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px;">
                    <tr>
                        <td align="center" bgcolor="#6a160e" style="background-color:#6a160e; background-image:linear-gradient(100deg, #2e0704 0%, #6a160e 50%, #2e0704 100%); border-radius:14px 14px 0 0; padding:22px 24px 18px;">
                            <a href="{{ $home }}" target="_blank" style="text-decoration:none;">
                                @if ($logoSrc)
                                    <img src="{{ $logoSrc }}" width="190" height="64" alt="Pooja Go" style="display:block; width:190px; max-width:190px; height:auto; border:0; color:#f8e3ad; font-family:Georgia, 'Times New Roman', serif; font-size:26px;">
                                @else
                                    <span style="font-family:Georgia, 'Times New Roman', serif; font-size:28px; line-height:34px; color:#f8e3ad;">Pooja Go</span>
                                @endif
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td height="3" bgcolor="#c8962e" style="height:3px; line-height:3px; font-size:3px; background-color:#c8962e; background-image:linear-gradient(90deg, #c8962e, #f8e3ad, #c8962e);">&nbsp;</td>
                    </tr>
                    <tr>
                        <td bgcolor="#ffffff" style="background-color:#ffffff; border-radius:0 0 14px 14px; box-shadow:0 6px 24px rgba(74,13,8,0.08);">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td class="pg-pad" align="center" style="padding:32px 36px 22px; text-align:center;">
                                        <span style="display:inline-block; background-color:#e6f4ea; color:#1e6b37; font-size:12px; line-height:16px; font-weight:bold; letter-spacing:0.06em; text-transform:uppercase; padding:6px 14px; border-radius:999px;">Profile approved</span>
                                        <h1 class="pg-h1" style="margin:14px 0 0; font-family:Georgia, 'Times New Roman', serif; font-size:27px; line-height:35px; font-weight:normal; color:#4a0d08;">Namaste, {{ $name }}</h1>
                                        <p style="margin:12px 0 0; font-size:15px; line-height:24px; color:#5c4a3f;">Congratulations! Your priest profile is approved and is now live on Pooja Go. Devotees can find you and book you.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="pg-pad" align="center" style="padding:0 36px 10px;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td align="center" bgcolor="#6a160e" style="border-radius:999px; background-color:#6a160e;">
                                                    <a href="{{ $pageUrl }}" target="_blank" style="display:inline-block; padding:15px 36px; font-size:15px; line-height:20px; font-weight:bold; color:#ffffff; text-decoration:none; border-radius:999px;">See your page</a>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="pg-pad" align="center" style="padding:0 36px 24px; font-size:14px; line-height:22px; color:#5c4a3f; text-align:center;">
                                        <a href="{{ $pageUrl }}" target="_blank" style="color:#6a160e; font-weight:bold; word-break:break-all;">{{ preg_replace('#^https?://#', '', $pageUrl) }}</a><br>
                                        Share this link with your devotees on WhatsApp, or print it on your visiting card.
                                    </td>
                                </tr>
                                @if ($details)
                                    <tr>
                                        <td class="pg-pad" style="padding:0 36px 22px;">
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #efe1c6; border-radius:12px; background-color:#fffaf1;">
                                                <tr>
                                                    <td colspan="2" style="padding:14px 18px 6px; font-family:Georgia, 'Times New Roman', serif; font-size:17px; line-height:22px; color:#6a160e;">What devotees see</td>
                                                </tr>
                                                @foreach ($details as $label => $value)
                                                    <tr class="pg-stack">
                                                        <td class="pg-label" width="34%" valign="top" style="padding:9px 10px 9px 18px; font-size:13px; line-height:20px; color:#7a6658; border-top:1px solid #f3e7d0;">{{ $label }}</td>
                                                        <td class="pg-value" valign="top" style="padding:9px 18px 9px 10px; font-size:14px; line-height:20px; color:#3b2a22; font-weight:bold; border-top:1px solid #f3e7d0;">{!! nl2br(e($value)) !!}</td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        </td>
                                    </tr>
                                @endif
                                <tr>
                                    <td class="pg-pad" style="padding:0 36px 18px; font-size:15px; line-height:24px;">Please check these details. If something is wrong or you want to change it, just reply to this email or call us.</td>
                                </tr>
                                <tr>
                                    <td class="pg-pad" style="padding:8px 36px 30px; font-size:15px; line-height:24px;">With blessings,<br><strong style="color:#6a160e;">Team Pooja Go</strong></td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" class="pg-pad" style="padding:24px 32px 8px; font-size:13px; line-height:21px; color:#6f5c4f;">
                            Need help? Write to <a href="mailto:{{ $support['email'] }}" style="color:#6a160e; font-weight:bold; text-decoration:none;">{{ $support['email'] }}</a>
                            or call <a href="tel:{{ preg_replace('/[^0-9+]/', '', $support['phone']) }}" style="color:#6a160e; font-weight:bold; text-decoration:none;">{{ $support['phone'] }}</a>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" class="pg-pad" style="padding:6px 32px 4px; font-size:11px; line-height:17px; color:#7a6658;">
                            You are receiving this email because you registered as a priest with Pooja Go.<br>&copy; {{ now()->year }} Pooja Go. All rights reserved.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
