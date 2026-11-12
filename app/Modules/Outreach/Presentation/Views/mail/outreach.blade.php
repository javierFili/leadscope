<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#1F2937;">
    <div style="max-width:640px;margin:0 auto;">
        {!! $bodyHtml !!}
        <hr style="border:0;border-top:1px solid #E2E8F0;margin:28px 0 12px;">
        <p style="font-size:11px;color:#64748B;line-height:1.5;margin:0;">
            {{ $senderCompany }} · Questa è una comunicazione commerciale individuale.
            Se non desideri ricevere ulteriori comunicazioni puoi <a href="{{ $unsubscribeUrl }}" style="color:#64748B;">annullare l'iscrizione con un clic</a>.
        </p>
    </div>
</body>
</html>
