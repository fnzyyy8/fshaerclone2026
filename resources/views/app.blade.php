<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{asset('assets/JARS_ICON.png')}}" type="image/png">

    {{-- Same Font Awesome build as layouts/app.blade.php; the Vue components use its icons. --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    @vite(['resources/css/app.css', 'resources/js/inertia.ts'])
    <x-inertia::head>
        <title>JARS | Jargas</title>
    </x-inertia::head>
</head>
<body>
<x-inertia::app/>
</body>
</html>
