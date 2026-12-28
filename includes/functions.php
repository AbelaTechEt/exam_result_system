<?php
declare(strict_types=1);

function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $path): never { header('Location: ' . $path); exit; }
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    $sessionUser = current_user();
    if (!$sessionUser) { flash('error', 'Please sign in to continue.'); redirect('login.php'); }

    global $pdo;
    $stmt = $pdo->prepare('SELECT id,full_name,email,role,student_number,avatar,is_active FROM users WHERE id=:id LIMIT 1');
    $stmt->execute(['id' => $sessionUser['id']]);
    $freshUser = $stmt->fetch();
    if (!$freshUser || !(int)$freshUser['is_active']) {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        flash('error', 'Your account is unavailable. Please contact an administrator.');
        redirect('login.php');
    }
    unset($freshUser['is_active']);
    $_SESSION['user'] = $freshUser;
}
function require_role(array $roles): void { require_login(); if (!in_array(current_user()['role'], $roles, true)) { http_response_code(403); exit('Access denied.'); } }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void { $token = $_POST['csrf_token'] ?? ''; if (!is_string($token) || !hash_equals(csrf_token(), $token)) { http_response_code(403); exit('Your session expired. Reload the page and try again.'); } }
function flash(string $type, string $message): void {
    if (!in_array($type, ['success', 'error', 'info'], true)) {
        $type = 'info';
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}
function consume_flashes(): array { $messages = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $messages; }
function valid_datetime(string $value): bool { $date = DateTime::createFromFormat('Y-m-d\TH:i', $value); return $date !== false && $date->format('Y-m-d\TH:i') === $value; }
function login_rate_limit_bucket_hash(string $kind, string $identifier, string $secret): string {
    if (!in_array($kind, ['account', 'ip'], true) || strlen($secret) < 32) {
        throw new InvalidArgumentException('Invalid login rate-limit configuration.');
    }
    return hash_hmac('sha256', $kind . "\0" . $identifier, $secret);
}
function login_rate_limit_status(PDO $pdo, array $buckets): int {
    if (!$buckets) return 0;
    $placeholders = [];
    $params = [];
    foreach (array_values($buckets) as $index => $bucket) {
        $key = 'bucket' . $index;
        $placeholders[] = ':' . $key;
        $params[$key] = $bucket['hash'];
    }
    $stmt = $pdo->prepare('SELECT GREATEST(TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),blocked_until),0) AS retry_after_seconds FROM login_attempts WHERE bucket_hash IN (' . implode(',', $placeholders) . ') AND blocked_until>UTC_TIMESTAMP()');
    $stmt->execute($params);
    $retryAfter = 0;
    foreach ($stmt->fetchAll() as $row) $retryAfter = max($retryAfter, (int)$row['retry_after_seconds']);
    return $retryAfter;
}
function record_login_failure(PDO $pdo, array $buckets): void {
    if (!$buckets) return;
    $limits = ['account' => ['threshold' => 5, 'delay' => 30, 'maximum' => 900], 'ip' => ['threshold' => 20, 'delay' => 15, 'maximum' => 300]];
    $pdo->beginTransaction();
    try {
        $orderedBuckets = $buckets;
        usort($orderedBuckets, static fn(array $left, array $right): int => strcmp($left['hash'], $right['hash']));
        foreach ($orderedBuckets as $bucket) {
            $insert = $pdo->prepare('INSERT INTO login_attempts (bucket_hash,bucket_type,failure_count,window_started_at,blocked_until,updated_at) VALUES (:hash,:type,0,UTC_TIMESTAMP(),NULL,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE bucket_hash=VALUES(bucket_hash)');
            $insert->execute(['hash' => $bucket['hash'], 'type' => $bucket['type']]);
        }
        $hashes = array_column($buckets, 'hash');
        sort($hashes, SORT_STRING);
        $placeholders = [];
        $params = [];
        foreach ($hashes as $index => $hash) {
            $key = 'bucket' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $hash;
        }
        $stmt = $pdo->prepare('SELECT bucket_hash,bucket_type,failure_count,(window_started_at>UTC_TIMESTAMP()-INTERVAL 15 MINUTE) AS within_window,UTC_TIMESTAMP() AS db_now FROM login_attempts WHERE bucket_hash IN (' . implode(',', $placeholders) . ') ORDER BY bucket_hash FOR UPDATE');
        $stmt->execute($params);
        $update = $pdo->prepare('UPDATE login_attempts SET failure_count=:count,window_started_at=IF(:within_window=1,window_started_at,UTC_TIMESTAMP()),blocked_until=:blocked,updated_at=UTC_TIMESTAMP() WHERE bucket_hash=:hash');
        foreach ($stmt->fetchAll() as $row) {
            $policy = $limits[$row['bucket_type']];
            $withinWindow = (bool)$row['within_window'];
            $count = $withinWindow ? (int)$row['failure_count'] + 1 : 1;
            $blockedUntil = null;
            if ($count >= $policy['threshold']) {
                $exponent = min($count - $policy['threshold'], 10);
                $delay = min($policy['delay'] * (2 ** $exponent), $policy['maximum']);
                $blockedUntil = (new DateTimeImmutable($row['db_now'], new DateTimeZone('UTC')))
                    ->modify('+' . $delay . ' seconds')
                    ->format('Y-m-d H:i:s');
            }
            $update->execute(['count' => $count, 'within_window' => $withinWindow ? 1 : 0, 'blocked' => $blockedUntil, 'hash' => $row['bucket_hash']]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
function reset_account_login_failures(PDO $pdo, ?string $accountHash): void {
    if ($accountHash === null) return;
    $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE bucket_hash=:hash AND bucket_type='account'");
    $stmt->execute(['hash' => $accountHash]);
}
function cleanup_login_attempts(PDO $pdo): void {
    if (random_int(1, 100) !== 1) return;
    $pdo->exec('DELETE FROM login_attempts WHERE updated_at<UTC_TIMESTAMP()-INTERVAL 1 DAY ORDER BY updated_at LIMIT 500');
}
function paginate(PDO $pdo, string $sql, array $params = [], int $perPage = 10): array {
    $page = max(1, (int)($_GET['page'] ?? 1)); $count = $pdo->prepare('SELECT COUNT(*) FROM (' . $sql . ') count_rows'); $count->execute($params); $total = (int)$count->fetchColumn();
    $stmt = $pdo->prepare($sql . ' LIMIT :limit OFFSET :offset'); foreach ($params as $key=>$value) $stmt->bindValue(str_starts_with((string)$key, ':') ? (string)$key : ':' . $key, $value); $stmt->bindValue(':limit',$perPage,PDO::PARAM_INT); $stmt->bindValue(':offset',($page-1)*$perPage,PDO::PARAM_INT); $stmt->execute();
    return ['rows'=>$stmt->fetchAll(),'page'=>$page,'pages'=>max(1,(int)ceil($total/$perPage)),'total'=>$total];
}
function log_exception(Throwable $exception): void { error_log($exception->__toString()); }
function post_string(string $key, int $max = 5000): string { $value = trim((string)($_POST[$key] ?? '')); return mb_substr($value, 0, $max, 'UTF-8'); }
function can_manage(): bool { return in_array(current_user()['role'] ?? '', ['admin','instructor'], true); }
function format_date(?string $date): string { return $date ? date('M j, Y g:i A', strtotime($date)) : '—'; }
function render_pagination(int $page, int $pages): void {
    if ($pages <= 1) return; echo '<nav class="pagination" aria-label="Pages">';
    for ($i=1; $i<=$pages; $i++) { $query=$_GET; $query['page']=$i; echo '<a class="'.($i===$page?'current':'').'" href="?'.e(http_build_query($query)).'">'.$i.'</a>'; }
    echo '</nav>';
}
