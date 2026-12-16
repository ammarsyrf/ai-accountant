<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title inertia>{{ config('app.name', 'AI Accountant') }}</title>
        <script>
            (function () {
                try {
                    if (localStorage.getItem('ai_accountant_theme') === 'dark') {
                        document.documentElement.classList.add('dark');
                    }
                } catch (e) {}
            })();
        </script>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="min-h-screen bg-stone-50 text-stone-900 dark:bg-zinc-950 dark:text-zinc-50 antialiased">
        @inertia
    </body>
</html>
