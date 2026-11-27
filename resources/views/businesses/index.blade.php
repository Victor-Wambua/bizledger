@extends('layouts.app')
@section('title','Your businesses')
@section('content')
<div class="auth-wrap" style="max-width:640px">
 <div class="page-h"><h1 class="grow">Your businesses</h1><form method="post" action="{{ route('logout') }}">@csrf<button class="btn sm ghost">Sign out</button></form></div>
 @include('partials.flash')
 <div class="card tight" style="padding:0">
 @foreach($businesses as $b)
  <a class="biz-card" href="{{ route('dashboard',$b) }}" style="border-bottom:1px solid var(--line)"><span><b>{{ $b->name }}</b><br><span class="small muted">{{ ucfirst($b->pivot->role) }} · {{ $b->currency }}@if($b->is_demo) · <span class="demo-tag">Synthetic demonstration data</span>@endif</span></span><span aria-hidden="true">→</span></a>
 @endforeach
 </div>
 <p style="margin-top:16px"><a class="btn" href="{{ route('businesses.create') }}">Add another business</a></p>
</div>
@endsection
