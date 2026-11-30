@props(['minor', 'currency' => null])
<bdi class="ltr tnum" dir="ltr">{{ \App\Support\Money::format((int) $minor, $currency) }}</bdi>
