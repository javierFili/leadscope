@php
    use App\Modules\Outreach\Application\EmailBranding;
    $color = $brand['color'];
    $tel = $brand['phone'] !== '' ? EmailBranding::telHref($brand['phone']) : '';
    // Logo embedded inline (CID) so it shows without remote images; $message exists only when actually sending.
    $logoSrc = $brand['logo_path'] ? (isset($message) ? $message->embed($brand['logo_path']) : $brand['logo_url']) : null;
@endphp
<!DOCTYPE html>
<html lang="it" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subject }}</title>
    <style>
        body { margin:0 !important; padding:0 !important; width:100% !important; }
        .content p { margin:0 0 14px; }
        .content ul, .content ol { margin:0 0 14px; padding-left:22px; }
        .content li { margin:0 0 6px; }
        .content a { color: {{ $color }}; }
        .content blockquote { margin:0 0 14px; padding:8px 14px; border-left:3px solid {{ $brand['accent'] }}; color:#475569; background:#F8FAFC; }
        @media only screen and (max-width:620px) {
            .container { width:100% !important; }
            .px { padding-left:22px !important; padding-right:22px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#F1F5F9;">
    {{-- Preheader: hidden preview text in the inbox list --}}
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($bodyHtml))), 110) }}</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F1F5F9;">
        <tr>
            <td align="center" style="padding:28px 12px;">
                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;background-color:#FFFFFF;border-radius:10px;overflow:hidden;border:1px solid #E2E8F0;">
                    {{-- Brand bar --}}
                    <tr><td style="height:5px;line-height:5px;font-size:0;background-color:{{ $brand['accent'] }};">&nbsp;</td></tr>

                    {{-- Header --}}
                    <tr>
                        <td class="px" style="padding:24px 40px 18px;border-bottom:1px solid #EEF2F6;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    @if ($logoSrc)
                                        <td style="padding-right:12px;vertical-align:middle;"><img src="{{ $logoSrc }}" alt="{{ $brand['company'] }}" width="44" height="44" style="display:block;width:44px;height:44px;border:0;outline:none;text-decoration:none;"></td>
                                    @endif
                                    <td style="vertical-align:middle;font-family:Arial,Helvetica,sans-serif;font-size:22px;font-weight:bold;letter-spacing:-0.3px;color:{{ $color }};">{{ $brand['company'] }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Body --}}
                    <tr>
                        <td class="px content" style="padding:30px 40px 8px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.65;color:#1F2937;">
                            {!! $bodyHtml !!}
                        </td>
                    </tr>

                    {{-- Fixed contact footer --}}
                    @if ($brand['team'] !== '' || $brand['email'] !== '' || $brand['phone'] !== '')
                        <tr>
                            <td class="px" style="padding:10px 40px 30px;">
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-left:3px solid {{ $brand['accent'] }};">
                                    <tr>
                                        <td style="padding:2px 0 2px 14px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#334155;">
                                            @if ($brand['team'] !== '')
                                                <strong style="color:#0F172A;font-size:15px;">{{ $brand['team'] }}</strong><br>
                                            @endif
                                            @if ($brand['email'] !== '')
                                                <a href="mailto:{{ $brand['email'] }}" style="color:{{ $color }};text-decoration:none;">{{ $brand['email'] }}</a>
                                            @endif
                                            @if ($brand['email'] !== '' && $brand['phone'] !== '')
                                                <span style="color:#94A3B8;">&nbsp;·&nbsp;</span>
                                            @endif
                                            @if ($brand['phone'] !== '')
                                                <a href="tel:{{ $tel }}" style="color:#334155;text-decoration:none;">{{ $brand['phone'] }}</a>
                                            @endif
                                            @if ($brand['website'] !== '')
                                                <br><a href="{{ EmailBranding::websiteHref($brand['website']) }}" style="color:{{ $color }};text-decoration:none;">{{ preg_replace('#^https?://#i', '', $brand['website']) }}</a>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif
                </table>

                {{-- Legal footer --}}
                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;">
                    <tr>
                        <td class="px" style="padding:18px 40px 0;font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:1.6;color:#64748B;text-align:center;">
                            {{ $senderCompany }} · Questa è una comunicazione commerciale individuale.<br>
                            Se non desideri ricevere ulteriori comunicazioni puoi <a href="{{ $unsubscribeUrl }}" style="color:#64748B;text-decoration:underline;">annullare l'iscrizione con un clic</a>.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
