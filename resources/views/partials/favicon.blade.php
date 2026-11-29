@php
    $brandIco = public_path('brand/favicon.ico');
    $brandPng = public_path('brand/favicon-32.png');
    $brandApple = public_path('brand/apple-touch-icon.png');
@endphp
@if(is_file($brandIco) && is_file($brandPng) && is_file($brandApple))
<link rel="icon" href="/brand/favicon.ico?v={{ filemtime($brandIco) }}" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32.png?v={{ filemtime($brandPng) }}">
<link rel="apple-touch-icon" href="/brand/apple-touch-icon.png?v={{ filemtime($brandApple) }}">
@else
<link rel="icon" href="/favicon.ico" sizes="any">
@endif
