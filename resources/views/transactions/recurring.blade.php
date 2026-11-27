@extends('layouts.app')
@section('title','Recurring payments')
@section('content')
<div class="page-h"><div class="grow"><h1>Recurring payments</h1><p>Detected from your history: at least 3 similar payments at a regular weekly, fortnightly or monthly interval. These are suggestions, not commitments.</p></div></div>
<div class="tbl-wrap"><table><thead><tr><th>Payee / pattern</th><th>Direction</th><th>Cadence</th><th class="num">Typical amount</th><th class="num">Seen</th><th>Last</th><th>Next expected</th></tr></thead><tbody>
@forelse($items as $i)<tr><td>{{ $i['label'] }}</td><td>{{ $i['direction'] === 'out' ? 'Money out' : 'Money in' }}</td><td>{{ ucfirst($i['cadence']) }}</td><td class="num"><x-money :v="$i['typical_minor']" :signed="true"/></td><td class="num">{{ $i['count'] }}×</td><td>{{ $i['last_date'] }}</td><td>{{ $i['next_expected'] }}</td></tr>
@empty<tr><td colspan="7"><div class="empty"><h2>No recurring payments found yet</h2><p>Import at least three months of history.</p></div></td></tr>@endforelse
</tbody></table></div>
@endsection
