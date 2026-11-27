@props(['state'])
@php
$map = [
 'matched'=>['ok','✓','Matched'],'needs_review'=>['warn','!','Needs review'],'unmatched'=>['bad','×','Unmatched'],
 'paid'=>['ok','✓','Paid'],'part_paid'=>['info','◐','Part-paid'],'sent'=>['info','→','Sent'],'draft'=>['neutral','✎','Draft'],'overdue'=>['bad','!','Overdue'],'void'=>['neutral','×','Void'],
 'high'=>['ok','✓','High confidence'],'medium'=>['warn','!','Medium confidence'],'low'=>['bad','?','Low confidence'],
 'pending_approval'=>['warn','…','Awaiting approval'],'confirmed'=>['ok','✓','Confirmed'],'proposed'=>['info','?','Proposed'],'rejected'=>['neutral','×','Rejected'],'undone'=>['neutral','↺','Undone'],
];
[$cls,$glyph,$label] = $map[$state] ?? ['neutral','',$state];
@endphp
<span class="chip {{ $cls }}"><span aria-hidden="true">{{ $glyph }}</span>{{ $label }}</span>
