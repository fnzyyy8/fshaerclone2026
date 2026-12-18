<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{asset('assets/jarvis-favIcon.svg')}}" type="image/svg+xml">

    {{-- Same Font Awesome build as layouts/app.blade.php; the Vue components use its icons. --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    @vite(['resources/css/app.css', 'resources/js/inertia.ts'])
    <title>JARS | Jargas</title>
</head>
<body>
@inertia
</body>
</html>
