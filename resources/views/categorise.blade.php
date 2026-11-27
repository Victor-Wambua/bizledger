@extends('layouts.app')
@section('title','Categorise')
@section('content')
<div class="page-h"><div class="grow"><h1>Categorise</h1><p><span data-testid="uncat-count">{{ $total }}</span> to go. Each choice teaches a rule and is recorded in the audit log.</p></div>
 @if($cur->can('transactions.categorise'))<form method="post" action="{{ route('categorise.rules',$biz) }}">@csrf<button class="btn sm">Apply my rules to all</button></form>@endif</div>
@if(!$t)
 <div class="card"><div class="empty"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg><h2>All caught up</h2><p>Every transaction has a category.</p></div></div>
@else
<div class="stack"><div class="cardq" data-swipe>
 <div class="row small muted"><span>{{ $t->posted_on->format('j M Y') }}</span><span>·</span><span>{{ $t->account->name }}</span></div>
 <h2 style="margin:8px 0">{{ $t->description }}</h2>
 <div class="amt"><x-money :v="$t->amount_minor" :signed="true"/></div>
 @if($sug && $sug['category'])<p class="small" style="margin-top:8px">Suggestion: <b>{{ $sug['category']->name }}</b> <span class="muted">(rule “{{ $sug['rule']->pattern }}”, {{ $sug['rule']->source }})</span></p>@endif
 @if($cur->can('transactions.categorise'))
 <div class="catgrid">
  @foreach($top as $i=>$c)
   <form method="post" action="{{ route('transactions.categorise',[$biz,$t]) }}">@csrf<input type="hidden" name="category_id" value="{{ $c->id }}"><input type="hidden" name="learn" value="1"><button class="btn" style="width:100%" data-key="{{ $i+1 }}" @if($sug && $sug['category']?->id==$c->id) data-accept @endif><kbd>{{ $i+1 }}</kbd> {{ $c->name }}</button></form>
  @endforeach
 </div>
 <form method="post" action="{{ route('transactions.categorise',[$biz,$t]) }}" class="row" style="margin-top:12px">@csrf<input type="hidden" name="learn" value="1">
  <label class="sr" for="more">More categories</label><select id="more" name="category_id" class="sel" style="flex:1">@foreach($cats as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select><button class="btn">Save</button></form>
 @if($sug && $sug['category'])<form method="post" action="{{ route('transactions.categorise',[$biz,$t]) }}" style="margin-top:12px">@csrf<input type="hidden" name="category_id" value="{{ $sug['category']->id }}"><input type="hidden" name="learn" value="1"><button class="btn primary" style="width:100%" data-accept data-key="enter">Accept “{{ $sug['category']->name }}”</button></form>@endif
 @else<p class="small muted" style="margin-top:12px">Your role can view but not change categories.</p>@endif
 <div class="swipehint"><span>← swipe to skip</span><span>swipe to accept →</span></div>
 <p style="margin-top:8px"><a class="btn sm ghost" data-skip data-key="s" href="{{ route('categorise',[$biz,'skip'=>$skip+1]) }}">Skip (S)</a></p>
</div></div>
@endif
@endsection
