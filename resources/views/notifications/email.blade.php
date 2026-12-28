<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>{{ $detail }}</p>
    <p>Occurred: {{ \App\Support\Ui\HumanDate::format($occurredAtUtc) }} (Philippine Time, UTC+8)</p>
    <p><a href="{{ $url }}">Open in BAKAS</a></p>
    <p>{{ $url }}</p>
</body>
</html>
