<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="AI-powered academic analytics: performance, learning gaps, explainable risk scores and recommendations.">

        <title>{{ config('analyzer.project_name') }}</title>

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    </head>
    <body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
        <noscript>This application requires JavaScript.</noscript>
        <div id="app"></div>
    </body>
</html>
