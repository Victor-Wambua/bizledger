@extends('layouts.app')
@section('title','Approvals')
@section('content')
<div class="page-h"><div class="grow"><h1>Approvals</h1><p>Requests that need a second person: bookkeeper matches (accountant or owner), reopening a closed month (owner), corrections over KES {{ number_format($threshold/100,0) }} (owner). Every decision needs a reason and is audited.</p></div></div>
<div class="card"><h2 class="dbl">Waiting <span class="chip {{ $pending->count() ? 'warn' : 'ok' }}" data-testid="pending-count">{{ $pending->count() }}</span></h2>
@forelse($pending as $a)
 <div class="task" style="align-items:flex-start;flex-wrap:wrap" data-testid="approval-{{ $a->type }}">
  <span class="grow"><b>{{ ['match'=>'Match approval','period_reopen'=>'Reopen a closed month','correction'=>'Large correction'][$a->type] ?? $a->type }}</b><br>{{ $detail($a) }}<br><span class="xs muted">Requested by {{ $a->requester->name }} · {{ $a->created_at->format('j M H:i') }} · “{{ $a->reason }}”</span></span>
  @if($canDecide($a))
   <form method="post" action="{{ route('approvals.decide',[$biz,$a]) }}" class="row">@csrf<input class="sel" name="note" required minlength="8" placeholder="Reason (8+ characters)" aria-label="Decision reason"><button class="btn sm primary" name="decision" value="approve">Approve</button><button class="btn sm" name="decision" value="decline">Reject</button></form>
  @else<span class="chip neutral">Waiting for {{ $a->type==='match' ? 'an accountant or owner' : 'the owner' }}</span>@endif
 </div>
@empty<div class="empty"><h2>Nothing waiting</h2></div>@endforelse</div>
<div class="card" style="margin-top:16px"><h2 class="dbl">Recently decided</h2>
@forelse($decided as $a)<div class="task"><span class="grow">{{ $detail($a) }}<br><span class="xs muted">“{{ $a->decision_note }}”</span></span><span class="chip {{ $a->status==='approved'?'ok':'neutral' }}">{{ ucfirst($a->status) }}</span></div>@empty<p class="muted">No decisions yet.</p>@endforelse</div>
@endsection
