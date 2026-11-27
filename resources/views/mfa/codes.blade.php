@extends('layouts.app')
@section('title','Recovery codes')
@section('content')
<div class="auth-wrap" style="max-width:560px">
 <h1 class="dbl" style="margin-bottom:12px">{{ $first ? 'Two-step sign-in is on' : 'New recovery codes' }}</h1>
 <div class="banner warn"><div><b>Save these recovery codes now. They are shown once.</b>Each works a single time if you lose your phone. Old codes no longer work.</div></div>
 <div class="card" data-testid="recovery-codes"><ul class="mono" style="columns:2;list-style:none;padding:0">@foreach($codes as $c)<li>{{ $c }}</li>@endforeach</ul></div>
 <p style="margin-top:16px"><a class="btn primary" href="{{ route('businesses.index') }}">Continue</a></p>
</div>
@endsection
