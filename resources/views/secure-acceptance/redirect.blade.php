<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>{{ __('Redirecting to payment…') }}</title>
</head>
<body>
    <form id="cybersource-secure-acceptance" action="{{ $endpoint }}" method="post">
        @foreach ($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <noscript>
            <button type="submit">{{ __('Continue to payment') }}</button>
        </noscript>
    </form>
    <script>document.getElementById('cybersource-secure-acceptance').submit();</script>
</body>
</html>
