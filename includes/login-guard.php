<?php
/**
 * Staff login protection (owner 2027-01-01). Wrong passwords are counted in the database, not in the
 * session, so clearing cookies does not reset the count. Within LOGIN_WINDOW_MIN minutes:
 *   - same username from the same internet address (IP): 5 wrong passwords
 *   - same IP, any usernames: 20        - same username, any IPs: 20
 * then the login waits until the old attempts are LOGIN_WINDOW_MIN minutes old.
 * IPs are kept only as a hash and rows are deleted after one day.
 * To unlock everybody at once:  DELETE FROM login_attempts;
 */
const LOGIN_WINDOW_MIN = 15;
const LOGIN_MAX_PAIR = 5;
const LOGIN_MAX_IP = 20;
const LOGIN_MAX_USER = 20;

/**
 * Records this attempt BEFORE the password is checked (so many requests at the same moment cannot slip through).
 * Returns its row id, 0 when the login is blocked, or null when the table cannot be used.
 */
function login_guard_begin(PDO $pdo, string $username): ?int
{
    $ip = hash('sha256', 'nss-login|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $user = hash('sha256', mb_strtolower(trim($username)));
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS login_attempts (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ip_hash CHAR(64) NOT NULL,
                user_hash CHAR(64) NOT NULL,
                created_at DATETIME NOT NULL,
                KEY idx_ip (ip_hash, created_at),
                KEY idx_user (user_hash, created_at),
                KEY idx_time (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $pdo->exec('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
        $pdo->prepare('INSERT INTO login_attempts (ip_hash, user_hash, created_at) VALUES (?, ?, NOW())')->execute([$ip, $user]);
        $id = (int) $pdo->lastInsertId();

        $count = static function (string $where, array $args) use ($pdo): int {
            $q = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE $where AND created_at > NOW() - INTERVAL " . LOGIN_WINDOW_MIN . ' MINUTE');
            $q->execute($args);
            return (int) $q->fetchColumn();
        };
        if ($count('ip_hash = ? AND user_hash = ?', [$ip, $user]) > LOGIN_MAX_PAIR
            || $count('ip_hash = ?', [$ip]) > LOGIN_MAX_IP
            || $count('user_hash = ?', [$user]) > LOGIN_MAX_USER) {
            // A blocked try is not counted, so nobody can keep an account locked for ever.
            $pdo->prepare('DELETE FROM login_attempts WHERE id = ?')->execute([$id]);
            return 0;
        }
        return $id;
    } catch (Throwable $e) {
        error_log('login guard: ' . $e->getMessage());
        return null; // The session limit in admin/login.php still applies.
    }
}

/** Correct password: forget this person's earlier mistakes from this address. */
function login_guard_success(PDO $pdo, ?int $attemptId): void
{
    if (!$attemptId) {
        return;
    }
    try {
        $q = $pdo->prepare('SELECT ip_hash, user_hash FROM login_attempts WHERE id = ?');
        $q->execute([$attemptId]);
        if ($row = $q->fetch(PDO::FETCH_ASSOC)) {
            $pdo->prepare('DELETE FROM login_attempts WHERE ip_hash = ? AND user_hash = ?')->execute([$row['ip_hash'], $row['user_hash']]);
        }
    } catch (Throwable $e) {
        error_log('login guard: ' . $e->getMessage());
    }
}
