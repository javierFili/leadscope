{!! $bodyText !!}

@if ($brand['team'] !== '')
{!! $brand['team'] !!}
@endif
@if ($brand['email'] !== '' || $brand['phone'] !== '')
{!! implode(' · ', array_filter([$brand['email'], $brand['phone']])) !!}
@endif
@if ($brand['website'] !== '')
{!! preg_replace('#^https?://#i', '', $brand['website']) !!}
@endif

--
{{ $senderCompany }} · Comunicazione commerciale individuale.
Per non ricevere ulteriori comunicazioni: {{ $unsubscribeUrl }}
