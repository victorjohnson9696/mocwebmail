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
<title>Reset password · Company Webmail</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="cw-auth-body">
<div class="cw-auth-wrap">
  <div class="cw-auth-card">
    <h1 class="h5 fw-semibold mb-1">Reset your password</h1>
    <p class="text-secondary small">Enter the email address associated with your account.</p>
    <?php if (!empty($message)): ?><div class="alert alert-success py-2 small"><?= $e($message) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small"><?= $e($error) ?></div><?php endif; ?>
    <form method="post" action="index.php?route=password/forgot">
      <?= Csrf::field() ?>
      <div class="mb-3">
        <label class="form-label small text-secondary" for="email">Email address</label>
        <input type="email" class="form-control cw-input" id="email" name="email" required autofocus>
      </div>
      <button type="submit" class="btn cw-btn-primary w-100">Send reset link</button>
    </form>
    <p class="text-secondary small mt-3 mb-0">A one-time link valid for 60 minutes will be emailed to you. Your administrator can also reset your password from the Users page.</p>
    <div class="text-center mt-3"><a href="index.php?route=login" class="small text-secondary">Back to sign in</a></div>
  </div>
</div>
</body>
</html>
