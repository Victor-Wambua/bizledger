@extends('layouts.app')
@section('title','Ask BizLedger')
@section('content')
<div class="page-h"><div class="grow"><h1>Ask BizLedger</h1><p>Answers are calculated from your records by fixed rules. No language model is used, and nothing is guessed.</p></div></div>
<div class="qa" style="flex-wrap:wrap;overflow:visible">
 @foreach($suggestions as $s)<form method="post" action="{{ route('assistant.ask',$biz) }}" class="inline-form">@csrf<input type="hidden" name="question" value="{{ $s }}"><button class="btn sm">{{ $s }}</button></form>@endforeach
</div>
<div class="chat">
 @if($answer)
  <div class="bubble u">{{ $question }}</div>
  <div class="bubble a" data-testid="answer">
   <p style="margin:0" data-testid="answer-text">{{ $answer->sentence }}</p>
   @if($answer->supported)
    @if($answer->note)<p class="small muted" style="margin-top:8px">{{ $answer->note }}</p>@endif
    <details class="why" open><summary>How this was worked out</summary>
     @foreach($answer->queries as $q)<pre class="q" data-testid="answer-query">{{ $q }}</pre>@endforeach
     @if($answer->rows)<div class="tbl-wrap"><table class="dense"><thead><tr><th>Date</th><th>Record</th><th class="num">Amount</th></tr></thead><tbody>
      @foreach(array_slice($answer->rows,0,50) as $r)<tr><td>{{ $r['date'] }}</td><td>@if(!empty($r['id']))<a href="{{ route('transactions.show',[$biz,$r['id']]) }}">{{ $r['description'] }}</a>@elseif(!empty($r['invoice_id']))<a href="{{ route('invoices.show',[$biz,$r['invoice_id']]) }}">{{ $r['description'] }}</a>@else{{ $r['description'] }}@endif</td><td class="num"><x-money :v="$r['amount_minor']" :signed="true"/></td></tr>@endforeach</tbody></table></div>
      @if(count($answer->rows)>50)<p class="xs muted">Showing the first 50 of {{ count($answer->rows) }} records.</p>@endif @endif
    </details>
   @endif
  </div>
 @else
  <div class="empty"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg><h2>Ask about your money</h2><p>Pick a question above or type your own.</p></div>
 @endif
</div>
<form method="post" action="{{ route('assistant.ask',$biz) }}" class="row" style="margin-top:16px">@csrf
 <label class="sr" for="q">Your question</label><input class="sel" style="flex:1;min-width:220px" id="q" name="question" maxlength="200" required placeholder="e.g. Who owes me money?" autocomplete="off"><button class="btn primary" data-testid="ask">Ask</button></form>
@endsection
