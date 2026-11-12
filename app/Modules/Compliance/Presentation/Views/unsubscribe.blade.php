<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Cancellazione iscrizione</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #F8FAFC; color: #111827; display: grid; place-items: center; min-height: 100vh; margin: 0; padding: 16px; }
        .card { background: #fff; border: 1px solid #E2E8F0; border-radius: 12px; padding: 32px; max-width: 440px; width: 100%; box-shadow: 0 4px 12px rgba(15,23,42,.06); }
        h1 { font-size: 20px; margin: 0 0 8px; } p { color: #475569; line-height: 1.5; }
        button { background: #2563EB; color: #fff; border: 0; border-radius: 8px; padding: 10px 16px; font-size: 15px; cursor: pointer; }
        .ok { color: #15803D; font-weight: 600; }
    </style>
</head>
<body>
<div class="card">
    @if ($done)
        <h1>Richiesta registrata</h1>
        <p class="ok">L'indirizzo {{ $email }} non riceverà più comunicazioni commerciali da parte nostra.</p>
        <p>Your address has been removed from our commercial communications.</p>
    @else
        <h1>Non desideri più ricevere le nostre email?</h1>
        <p>Conferma per non ricevere più comunicazioni commerciali all'indirizzo <strong>{{ $email }}</strong>.</p>
        <form method="POST" action="{{ $action }}">
            @csrf
            <button type="submit">Conferma cancellazione</button>
        </form>
    @endif
</div>
</body>
</html>
