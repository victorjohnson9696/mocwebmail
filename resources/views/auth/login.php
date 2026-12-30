<?php
use App\Services\View;
use App\Services\Csrf;
$e = static fn($v) => View::e($v);
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · Company Webmail</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="cw-auth-body">
<div class="cw-auth-wrap">
  <div class="cw-auth-card">
    <div class="text-center mb-4">
      <div class="cw-auth-logo mx-auto mb-3"><i class="bi bi-envelope-paper"></i></div>
      <h1 class="h4 fw-semibold mb-1">Company Webmail</h1>
      <p class="text-secondary small mb-0">Sign in to manage your company email</p>
    </div>
    <?php if (!empty($error)): ?>
      <div class="alert alert-danger py-2 small"><?= $e($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_msg'])): ?>
      <div class="alert alert-success py-2 small"><?= $e($_SESSION['flash_msg']) ?></div>
      <?php unset($_SESSION['flash_msg']); ?>
    <?php endif; ?>
    <form method="post" action="index.php?route=login" autocomplete="on">
      <?= Csrf::field() ?>
      <div class="mb-3">
        <label class="form-label small text-secondary" for="email">Email address</label>
        <input type="email" class="form-control cw-input" id="email" name="email" required autofocus placeholder="you@company.com">
      </div>
      <div class="mb-3">
        <label class="form-label small text-secondary" for="password">Password</label>
        <input type="password" class="form-control cw-input" id="password" name="password" required placeholder="••••••••">
      </div>
      <button type="submit" class="btn cw-btn-primary w-100 py-2">Sign in</button>
    </form>
    <div class="text-center mt-3">
      <a href="index.php?route=password/forgot" class="small text-secondary">Forgot password?</a>
    </div>
    <div class="text-center small text-secondary mt-3">
      First time? <a href="index.php?route=install" class="text-decoration-none">Run the installer</a>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
