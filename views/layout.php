<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <link rel="stylesheet" href="/assets/bootstrap-layer.css">
  <link rel="stylesheet" href="/assets/css/<?= e($css) ?>.css">
  <link rel="stylesheet" href="/ui-theme.css?v=2">
  <link rel="stylesheet" href="/ui-refinement.css?v=2">
</head>
<body class="ui-theme min-h-dvh bg-[#0b1119] text-slate-100 antialiased">
<?= $content ?>
<script src="/vendor/bootstrap.bundle.min.js"></script>
<script src="/assets/portal.js"></script>
<script src="/assets/first-steps.js?v=1"></script>
<?php if (!empty($script)): ?><script src="/assets/<?= e($script) ?>.js"></script><?php endif; ?>
</body>
</html>
