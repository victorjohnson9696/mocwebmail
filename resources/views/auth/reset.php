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
<title>Set new password · Company Webmail</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="cw-auth-body">
<div class="cw-auth-wrap">
  <div class="cw-auth-card">
    <h1 class="h5 fw-semibold mb-1">Set a new password</h1>
    <p class="text-secondary small">Choose a strong password (at least 8 characters).</p>
    <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small"><?= $e($error) ?></div><?php endif; ?>
    <form method="post" action="index.php?route=password/reset">
      <?= Csrf::field() ?>
      <input type="hidden" name="token" value="<?= $e($token) ?>">
      <input type="hidden" name="email" value="<?= $e($email) ?>">
      <div class="mb-3">
        <label class="form-label small text-secondary">Email</label>
        <input type="email" class="form-control cw-input" value="<?= $e($email) ?>" readonly>
      </div>
      <div class="mb-3">
        <label class="form-label small text-secondary" for="password">New password</label>
        <input type="password" class="form-control cw-input" id="password" name="password" minlength="8" required>
      </div>
      <div class="mb-3">
        <label class="form-label small text-secondary" for="password_confirm">Confirm password</label>
        <input type="password" class="form-control cw-input" id="password_confirm" name="password_confirm" minlength="8" required>
      </div>
      <button type="submit" class="btn cw-btn-primary w-100">Update password</button>
    </form>
  </div>
</div>
</body>
</html>
