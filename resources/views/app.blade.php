<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @if (Route::currentRouteName() === 'welcome')
            <title inertia>Neezor — Sistema para Salão de Beleza: Agenda, Caixa e Comissões</title>
            <meta name="description" content="Neezor: sistema para salão de beleza com agenda online, caixa diário, comissões automáticas e relatórios de lucro. Teste grátis por {{ $landingTrialDays ?? 14 }} dias, sem cartão.">
            <meta name="robots" content="index, follow">
            <link rel="canonical" href="{{ url('/') }}">

            <meta property="og:type" content="website">
            <meta property="og:site_name" content="Neezor">
            <meta property="og:locale" content="pt_BR">
            <meta property="og:url" content="{{ url('/') }}">
            <meta property="og:title" content="Neezor — Sistema para Salão de Beleza">
            <meta property="og:description" content="Agenda, caixa, comissões e clientes em um só lugar. Feito para salões que querem crescer.">
            <meta property="og:image" content="{{ asset('images/landing/og-image.jpg') }}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta property="og:image:alt" content="Painel do sistema Neezor em laptop e celular">

            <meta name="twitter:card" content="summary_large_image">
            <meta name="twitter:title" content="Neezor — Sistema para Salão de Beleza">
            <meta name="twitter:description" content="Agenda, caixa, comissões e clientes em um só lugar.">
            <meta name="twitter:image" content="{{ asset('images/landing/og-image.jpg') }}">

            <link rel="preload" as="image" href="{{ asset('images/landing/demo-sistema.webp') }}" fetchpriority="high">

            @if (!empty($landingSchema))
                <script type="application/ld+json">{!! json_encode($landingSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
            @endif
        @else
            <title inertia>{{ config('app.name', 'Laravel') }}</title>
        @endif

        <meta name="csrf-token" content="{{ csrf_token() }}">

        <!-- Favicon -->
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16x16.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        @if (Route::currentRouteName() === 'welcome')
            <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700|gabarito:600,700,800,900|chivo-mono:500,600,700&display=swap" rel="stylesheet" />
        @else
            <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
            <link href="https://fonts.bunny.net/css?family=playfair-display:400,500,600,700,800,900&display=swap" rel="stylesheet" />
        @endif

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
