<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="{{ $seconds }};url={{ route('display.show') }}">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/logo.jpeg') }}">
    @fonts
    @vite(['resources/css/app.css'])
</head>
<body class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-white px-12 text-center">
    @include('display.partials.thank-you', ['seconds' => $seconds])
</body>
</html>
