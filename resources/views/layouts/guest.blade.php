<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'JARS System') }}</title>
    <link rel="icon" href="{{ asset('assets/JARS_ICON.png') }}" type="image/png">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'primary': '#049BD5',
                        'secondary': '#1BB379',
                        'aergas-navy': '#049BD5',
                        'aergas-navy-dark': '#0381B3',
                        'aergas-orange': '#1BB379',
                        'aergas-orange-dark': '#159665',
                        'aergas-light-blue': '#eef8fc',
                    }
                }
            }
        }
    </script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        body {
            background: linear-gradient(135deg, #072a40 0%, #046894 55%, #0d5c46 100%);
        }
    </style>
</head>
<body class="font-sans text-gray-900 antialiased min-h-screen">
    <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0">
        <!-- Header Logo Section -->
        <div class="mb-8">
            <div class="flex items-center justify-center gap-4">
                <img src="{{ asset('assets/JARS_ICON_LOGIN_FORM.png') }}"
                     alt="JARS Logo"
                     class="w-32 h-auto filter drop-shadow-lg bg-white bg-opacity-90 rounded-xl p-3 backdrop-blur-sm">
            </div>
        </div>

        <!-- Content Container -->
        <div class="w-full sm:max-w-md">
            {{ $slot }}
        </div>

        <!-- Footer -->
        <div class="mt-8 text-center">
            <p class="text-sm text-gray-300">
                &copy; {{ date('Y') }} JARS System. All rights reserved.
            </p>
        </div>
    </div>
</body>
</html>
