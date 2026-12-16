{{-- A PDF opened in a new tab (PdfViewController), so the tab shows the JARS icon. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="{{ asset('assets/JARS_ICON.png') }}" type="image/png">
    <title>{{ $title }} | JARS</title>
    <style>
        html, body { margin: 0; height: 100%; background: #525659; }
        iframe { display: block; width: 100%; height: 100%; border: 0; }
    </style>
</head>
<body>
    <iframe src="{{ $src }}" title="{{ $title }}"></iframe>
</body>
</html>
