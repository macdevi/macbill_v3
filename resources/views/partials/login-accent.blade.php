@php
    $loginAccentCss = \App\Services\LoginScreen::css(
        (string) ($screen['accent'] ?? 'teal'),
        (string) ($screen['accent_hex'] ?? '')
    );
@endphp
<style>{!! $loginAccentCss !!}</style>
