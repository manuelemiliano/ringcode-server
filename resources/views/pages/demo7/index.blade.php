{{-- resources/views/pages/demo7/index.blade.php --}}
    <!DOCTYPE html>
<html>
<head>
    <title>
        {{ $pageTitle }}
    </title>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1" name="viewport"/>
</head>
<body>
<h1>
    {{ $pageTitle }}
</h1>
<p>
    {{ $pageDescription }}
</p>
<p>
    Demo layout placeholder - will be replaced with Metronic templates in the next section.
</p>
<p>
    <a href="{{ route('demo8.index') }}">
        Go to Demo 8
    </a>
</p>
</body>
</html>
