<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ $proposal->title }}</title>
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 32px; }
  h1 { font-size: 20px; margin: 0 0 4px; }
  .meta { color: #6b7280; font-size: 10px; margin-bottom: 18px; }
  .amount { margin: 16px 0; padding: 10px 12px; background: #f3f4f6; border-radius: 4px; font-size: 12px; }
  .body img { max-width: 100%; }
</style>
</head>
<body>
  <h1>{{ $proposal->title }}</h1>
  <div class="meta">
    {{ $deal->company->name }} · {{ __('Version') }} {{ $proposal->version }} · {{ $proposal->created_at?->format('Y-m-d') }}@if($sender) · {{ $sender }}@endif
  </div>
  <div class="body">{!! $proposal->body_html !!}</div>
  @if($proposal->amount !== null)
    <div class="amount"><strong>{{ __('Total') }}:</strong> {{ number_format((float) $proposal->amount, 2) }} {{ $proposal->currency }}</div>
  @endif
</body>
</html>
