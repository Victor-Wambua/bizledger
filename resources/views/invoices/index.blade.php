@extends('layouts.app')
@section('title','Invoices')
@section('content')
<div class="page-h"><div class="grow"><h1>Invoices</h1><p>Outstanding is total minus matched payments. Drafts are not counted as owed.</p></div>
 @if($cur->can('export'))<a class="btn" href="{{ route('export',[$biz,'invoices','csv']) }}">Export CSV</a>@endif
 @if($cur->can('invoices.manage'))<button class="btn primary" type="button" data-dialog="dlg-inv" data-testid="new-invoice">New invoice</button>@endif</div>
<div class="filters">@foreach(['all'=>'All','overdue'=>'Overdue','sent'=>'Sent','part_paid'=>'Part-paid','paid'=>'Paid','draft'=>'Drafts'] as $k=>$l)<a class="pill" style="text-decoration:none;display:inline-flex;align-items:center" aria-pressed="{{ $filter===$k?'true':'false' }}" href="{{ route('invoices.index',[$biz,'status'=>$k]) }}">{{ $l }} ({{ $counts[$k] }})</a>@endforeach</div>
<div class="tbl-wrap tbl-cards"><table><thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th>Status</th><th class="num">Total</th><th class="num">Outstanding</th></tr></thead><tbody>
@forelse($rows as $i)<tr><td class="c-meta"><a href="{{ route('invoices.show',[$biz,$i]) }}">{{ $i->number }}</a></td><td class="c-desc">{{ $i->customer->name }}</td><td class="c-meta">{{ $i->due_date->format('j M Y') }}</td><td class="c-meta"><x-chip :state="$i->displayStatus()"/></td><td class="num hide-m"><x-money :v="$i->total_minor"/></td><td class="num"><x-money :v="$i->outstandingMinor()"/></td></tr>
@empty<tr><td colspan="6"><div class="empty"><h2>No invoices here</h2><p>Create an invoice or change the filter.</p></div></td></tr>@endforelse</tbody></table></div>
@if($cur->can('invoices.manage'))
<dialog id="dlg-inv"><form method="post" action="{{ route('invoices.store',$biz) }}" data-validate>@csrf
 <div class="dh"><h2>New invoice</h2><button type="button" class="icon-btn" data-close-dialog aria-label="Close"><x-icon name="x"/></button></div><div class="db">
  <div class="field"><label for="iv-c">Customer</label><input id="iv-c" name="customer" list="custs" required maxlength="120" autocomplete="off"><datalist id="custs">@foreach($customers as $c)<option value="{{ $c->name }}">@endforeach</datalist></div>
  <div class="grid g2" style="gap:12px"><div class="field"><label for="iv-i">Issue date</label><input id="iv-i" type="date" name="issue_date" value="{{ now()->toDateString() }}" required></div><div class="field"><label for="iv-d">Due date</label><input id="iv-d" type="date" name="due_date" value="{{ now()->addDays(14)->toDateString() }}" required></div></div>
  <div class="field"><label for="iv-t">Description</label><input id="iv-t" name="description" required maxlength="200"></div>
  <div class="field"><label for="iv-a">Amount ({{ $biz->currency }})</label><input id="iv-a" name="amount" inputmode="decimal" autocomplete="off" pattern="[0-9][0-9,]*(\.[0-9]{1,2})?" title="Numbers only, for example 1250 or 1,250.50" required placeholder="0.00"></div>
  <p class="xs muted">Saved as a draft. Mark it sent when you share it.</p></div>
 <div class="df"><button type="button" class="btn" data-close-dialog>Cancel</button><button class="btn primary">Save draft</button></div></form></dialog>
@endif
@endsection
