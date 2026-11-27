@props(['name'])
@php
$paths = [
 'home' => '<path d="M3 11l9-8 9 8M5 10v10h14V10"/>', 'import' => '<path d="M12 3v12M7 10l5 5 5-5M4 20h16"/>', 'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
 'recon' => '<path d="M4 7h12M12 3l4 4-4 4M20 17H8M12 13l-4 4 4 4"/>', 'tag' => '<path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/>', 'doc' => '<path d="M6 3h9l5 5v13H6zM14 3v6h6M9 14h8M9 18h6"/>',
 'receipt' => '<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M9 12h6"/>', 'chart' => '<path d="M4 20V4M4 20h16M8 16v-5M12 16V8M16 16v-8"/>', 'chat' => '<path d="M4 5h16v11H9l-5 4z"/>',
 'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>', 'cam' => '<path d="M4 8h3l2-3h6l2 3h3v12H4zM12 17a4 4 0 100-8 4 4 0 000 8z"/>',
 'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01"/>', 'lock' => '<path d="M6 11h12v10H6zM8 11V7a4 4 0 018 0v4"/>', 'moon' => '<path d="M20 14A8 8 0 019.5 4a8 8 0 1010.5 10z"/>', 'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
 'check' => '<path d="M5 12l5 5 9-10"/>', 'back' => '<path d="M15 5l-7 7 7 7"/>', 'x' => '<path d="M6 6l12 12M18 6L6 18"/>', 'inbox' => '<path d="M3 13l3-8h12l3 8v6H3zM3 13h5l1 3h6l1-3h5"/>', 'plus' => '<path d="M12 5v14M5 12h14"/>', 'swap' => '<path d="M7 7h12l-3-3M17 17H5l3 3"/>', 'repeat' => '<path d="M17 2l4 4-4 4M3 11V9a3 3 0 013-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 01-3 3H3"/>',
];
@endphp
<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">{!! $paths[$name] ?? '' !!}</svg>
