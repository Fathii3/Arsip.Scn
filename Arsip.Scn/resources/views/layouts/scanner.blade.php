<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#00A39D">
  <title>@yield('title', 'ArsipScan Mobile')</title>
  <link rel="icon" type="image/svg+xml" href="/assets/img/logo-arsip.svg">
  <link rel="icon" href="/assets/img/logo-arsip.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/tokens.css">
  <link rel="stylesheet" href="/assets/css/base.css">
  <link rel="stylesheet" href="/assets/css/scanner.css">
  <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
  <script src="/assets/js/vendor/jsQR.js" defer></script>
</head>
<body class="scanner-body">
  @yield('content')
  @stack('scripts')
</body>
</html>
