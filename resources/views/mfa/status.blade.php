@extends('layouts.app')
@section('title','Two-step sign-in')
@section('content')
<div class="auth-wrap" style="max-width:560px">
 <h1 class="dbl" style="margin-bottom:12px">Two-step sign-in</h1>
 @include('partials.flash')
 @if($enrolled)
  <p><span class="chip ok">✓ On</span> {{ $remaining }} recovery codes left.</p>
  <form method="post" action="{{ route('mfa.recovery') }}" class="stack-sm">@csrf<div class="field"><label for="c1">Code to confirm</label><input id="c1" name="code" inputmode="numeric" required></div><button class="btn">Generate new recovery codes</button></form>
  @if(!$privileged)<form method="post" action="{{ route('mfa.disable') }}" class="stack-sm" style="margin-top:16px">@csrf<div class="field"><label for="c2">Code to confirm</label><input id="c2" name="code" inputmode="numeric" required></div><button class="btn danger">Turn off</button></form>
  @else<p class="small muted">Your role requires two-step sign-in, so it cannot be turned off.</p>@endif
 @else
  <p><span class="chip neutral">Off</span> Add a second step to protect your account.</p><a class="btn primary" href="{{ route('mfa.setup') }}">Set up</a>
 @endif
 <p style="margin-top:16px"><a href="{{ route('businesses.index') }}">← Back</a></p>
</div>
@endsection
