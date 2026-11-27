@extends('layouts.app')
@section('title','Customer statement')
@section('content')
<p class="no-print"><a href="javascript:history.back()">← Back</a></p>
<div class="page-h"><div class="grow"><h1>Statement: {{ $s['customer']->name }}</h1><p>As of {{ $s['as_of'] }} · {{ $biz->name }}</p></div><button class="btn no-print" onclick="window.print()">Print</button></div>
<div class="tbl-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Invoice</th><th class="num">Charged</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead><tbody>
@forelse($s['lines'] as $l)<tr><td>{{ $l['date'] }}</td><td>{{ $l['type'] }}</td><td>{{ $l['ref'] }}</td><td class="num">@if($l['debit'])<x-money :v="$l['debit']"/>@endif</td><td class="num">@if($l['credit'])<x-money :v="$l['credit']"/>@endif</td><td class="num"><x-money :v="$l['balance']"/></td></tr>@empty<tr><td colspan="6" class="muted">No sent invoices for this customer.</td></tr>@endforelse
<tr class="total"><td colspan="5">Balance owed</td><td class="num" data-testid="balance"><x-money :v="$s['balance']"/></td></tr></tbody></table></div>
@endsection
