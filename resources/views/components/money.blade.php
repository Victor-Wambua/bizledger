@props(['v', 'signed' => false])
<span class="money {{ $signed ? ($v < 0 ? 'neg' : ($v > 0 ? 'pos' : '')) : '' }}">{{ \App\Support\Money::fmt($v, $biz->currency ?? 'KES') }}</span>
