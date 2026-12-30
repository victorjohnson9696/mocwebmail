<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class RateLimiter
{
    public static function hit(string $key, int $maxHits, int $windowSeconds): bool
    {
        $pdo = Database::pdo();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $windowStart = $now->format('Y-m-d H:i:s');

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id, hits, window_start FROM rate_limits WHERE rate_key = ? FOR UPDATE');
            $stmt->execute([$key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $ins = $pdo->prepare('INSERT INTO rate_limits (rate_key, hits, window_start) VALUES (?, 1, ?)');
                $ins->execute([$key, $windowStart]);
                $pdo->commit();
                return true;
            }
            $start = new \DateTimeImmutable($row['window_start'], new \DateTimeZone('UTC'));
            $elapsed = $now->getTimestamp() - $start->getTimestamp();
            if ($elapsed > $windowSeconds) {
                $upd = $pdo->prepare('UPDATE rate_limits SET hits = 1, window_start = ? WHERE id = ?');
                $upd->execute([$windowStart, $row['id']]);
                $pdo->commit();
                return true;
            }
            if ((int)$row['hits'] >= $maxHits) {
                $pdo->commit();
                return false;
            }
            $upd = $pdo->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE id = ?');
            $upd->execute([$row['id']]);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // Fail open would be risky for rate limiting; fail closed for send actions.
            return false;
        }
    }
}
