@if(session('ok'))<div class="banner ok" role="status"><div><b>Done</b>{{ session('ok') }}</div></div>@endif
@if(session('error'))<div class="banner bad" role="alert"><div><b>Not done</b>{{ session('error') }}</div></div>@endif
@if($errors->any())<div class="banner bad" role="alert"><div><b>Please fix the following</b>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif
