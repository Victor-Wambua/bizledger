@php
 $W=720;$H=240;$pl=56;$pr=60;$pt=12;$pb=34; $n=count($weekly);
 $max=max(1,...array_map(fn($w)=>max($w['in_minor'],-$w['out_minor']),$weekly));
 $bals=array_column($weekly,'closing_minor'); $bmin=min($bals); $bmax=max($bals); $bspan=max(1,$bmax-$bmin);
 $gw=($W-$pl-$pr)/max(1,$n); $bw=$gw*0.3;
 $y=fn($v)=>$pt+($H-$pt-$pb)*(1-$v/$max);
 $yb=fn($v)=>$pt+($H-$pt-$pb)*(1-($v-$bmin)/$bspan);
 $k=fn($m)=>number_format($m/100000,0).'k';
@endphp
<svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="Weekly money in, money out and closing cash for the last {{ $n }} weeks. A table follows.">
 @foreach([0,.5,1] as $g)<line x1="{{ $pl }}" x2="{{ $W-$pr }}" y1="{{ $y($max*$g) }}" y2="{{ $y($max*$g) }}" stroke="var(--chart-grid)"/><text x="{{ $pl-6 }}" y="{{ $y($max*$g)+4 }}" text-anchor="end">{{ $k($max*$g) }}</text>@endforeach
 @foreach($weekly as $i=>$w)
  @php $x=$pl+$gw*$i+$gw*0.15; @endphp
  <rect x="{{ $x }}" y="{{ $y($w['in_minor']) }}" width="{{ $bw }}" height="{{ max(0,$y(0)-$y($w['in_minor'])) }}" fill="var(--chart-in)"/>
  <rect x="{{ $x+$bw+2 }}" y="{{ $y(-$w['out_minor']) }}" width="{{ $bw }}" height="{{ max(0,$y(0)-$y(-$w['out_minor'])) }}" fill="var(--chart-out)"/>
  <text x="{{ $x+$bw }}" y="{{ $H-14 }}" text-anchor="middle">{{ $w['label'] }}</text>
 @endforeach
 <text x="{{ $W-$pr+6 }}" y="{{ $yb($bmax)+4 }}" fill="var(--chart-line)" font-weight="700">{{ $k($bmax) }}</text><text x="{{ $W-$pr+6 }}" y="{{ $yb($bmin)+4 }}" fill="var(--chart-line)" font-weight="700">{{ $k($bmin) }}</text>
 <polyline fill="none" stroke="var(--chart-line)" stroke-width="2" points="@foreach($weekly as $i=>$w){{ $pl+$gw*$i+$gw*0.5 }},{{ $yb($w['closing_minor']) }} @endforeach"/>
</svg>
<div class="legend"><span><span class="sw" style="background:var(--chart-in)"></span>Money in</span><span><span class="sw" style="background:var(--chart-out)"></span>Money out</span><span><span class="sw" style="background:var(--chart-line)"></span>Closing cash (line, right axis)</span></div>
<details style="margin-top:8px"><summary class="small">View as table</summary>
<div class="tbl-wrap" style="margin-top:8px"><table class="dense"><thead><tr><th>Week from</th><th class="num">In</th><th class="num">Out</th><th class="num">Closing cash</th></tr></thead><tbody>
@foreach($weekly as $w)<tr><td>{{ $w['label'] }}</td><td class="num"><x-money :v="$w['in_minor']"/></td><td class="num"><x-money :v="-$w['out_minor']"/></td><td class="num"><x-money :v="$w['closing_minor']"/></td></tr>@endforeach
</tbody></table></div></details>
