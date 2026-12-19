@php
    $loginAccentCss = \App\Services\LoginScreen::css((string) ($screen['accent'] ?? 'teal'));
@endphp
<style>{!! $loginAccentCss !!}</style>
