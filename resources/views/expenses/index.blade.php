@extends('layouts.app')
@section('title','Expenses & receipts')
@section('content')
<div class="page-h"><div class="grow"><h1>Expenses &amp; receipts</h1><p>Receipts are stored privately and only visible to members of this business.</p></div>
 @if($cur->can('expenses.manage'))<button class="btn primary" type="button" data-dialog="dlg-exp">Add expense</button>@endif</div>
<div class="tbl-wrap tbl-cards"><table><thead><tr><th>Date</th><th>Vendor</th><th>Category</th><th>Receipt</th><th>Payment</th><th class="num">Amount</th></tr></thead><tbody>
@forelse($rows as $e)<tr><td class="c-meta">{{ $e->expense_date->format('j M Y') }}</td><td class="c-desc">{{ $e->vendor }}@if($e->voided_at) <span class="chip neutral">Void</span>@endif</td><td class="c-meta">{{ $e->category?->name ?? '—' }}</td>
<td class="c-meta">@forelse($e->receipts as $r)<a href="{{ route('receipts.show',[$biz,$r]) }}" target="_blank" rel="noopener">View receipt</a>@empty<span class="chip warn">! No receipt</span>@endforelse</td>
<td class="c-meta hide-m">@if(isset($matched[$e->id]))<x-chip state="matched"/>@else<x-chip state="unmatched"/>@endif</td><td class="num"><x-money :v="$e->amount_minor"/></td></tr>
@empty<tr><td colspan="6"><div class="empty"><h2>No expenses yet</h2><p>Capture a receipt or add an expense.</p></div></td></tr>@endforelse</tbody></table></div>
<div class="pager">{{ $rows->links('partials.pager') }}</div>
@if($cur->can('expenses.manage'))
<dialog id="dlg-exp"><form method="post" action="{{ route('expenses.store',$biz) }}" enctype="multipart/form-data" data-validate>@csrf
 <div class="dh"><h2>Add expense</h2><button type="button" class="icon-btn" data-close-dialog aria-label="Close"><x-icon name="x"/></button></div><div class="db">
  <div class="field"><label for="ex-v">Vendor</label><input id="ex-v" name="vendor" required maxlength="120"></div>
  <div class="grid g2" style="gap:12px"><div class="field"><label for="ex-d">Date</label><input id="ex-d" type="date" name="expense_date" value="{{ now()->toDateString() }}" required></div><div class="field"><label for="ex-a">Amount ({{ $biz->currency }})</label><input id="ex-a" name="amount" inputmode="decimal" autocomplete="off" pattern="[0-9][0-9,]*(\.[0-9]{1,2})?" title="Numbers only, for example 1250 or 1,250.50" required></div></div>
  <div class="field"><label for="ex-c">Category</label><select id="ex-c" name="category_id" required>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
  <div class="field"><label for="ex-r">Receipt (JPEG, PNG or PDF, up to 5 MB)</label><input id="ex-r" type="file" name="receipt" accept="image/jpeg,image/png,application/pdf"></div>
  <div class="field"><label for="ex-n">Notes</label><input id="ex-n" name="notes" maxlength="300"></div></div>
 <div class="df"><button type="button" class="btn" data-close-dialog>Cancel</button><button class="btn primary">Save expense</button></div></form></dialog>
@endif
@endsection
