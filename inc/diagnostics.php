<?php
// Operational telemetry only: never record request URLs, headers, user data,
// exception messages, stack traces, session contents, or credentials.
// Read settings in an isolated scope. The local settings.php can override
// the tracked backup template without changing unrelated configuration.
function rankifyDiagnosticReadPassword($path) {
    if (!is_file($path) || !is_readable($path)) return null;
    $ADMIN_PASSWORD = null;
    require $path;
    return is_string($ADMIN_PASSWORD) ? $ADMIN_PASSWORD : null;
}
function rankifyDiagnosticPassword() {
    $password = getenv('RANKIFY_DEBUG_PASSWORD');
    if (is_string($password) && $password !== '') return $password === 'startt' ? '' : $password;
    $local = rankifyDiagnosticReadPassword(__DIR__.'/../settings.php');
    if ($local !== null && $local !== '') return $local === 'startt' ? '' : $local;
    $backup=rankifyDiagnosticReadPassword(__DIR__.'/../settings.php.bak') ?? '';
    return $backup === 'startt' ? '' : $backup;
}
// Optional allowlist: exact client IPs, not arbitrary forwarded headers.
function rankifyDiagnosticAllowedIps() {
    $value = getenv('RANKIFY_DEBUG_ALLOWED_IPS');
    if (!is_string($value)) return [];
    return array_values(array_filter(array_map('trim', explode(',', $value)), static function ($ip) {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }));
}
function rankifyDiagnosticEnabled() {
    return rankifyDiagnosticPassword() !== '';
}
function rankifyDiagnosticAccessAllowed($remoteIp) {
    $configured = getenv('RANKIFY_DEBUG_ALLOWED_IPS');
    if (!is_string($configured) || trim($configured) === '') return true;
    return in_array($remoteIp, rankifyDiagnosticAllowedIps(), true);
}
function rankifyDiagnosticCredentials(array $server) {
    if (isset($server['PHP_AUTH_USER'], $server['PHP_AUTH_PW'])) {
        return [(string)$server['PHP_AUTH_USER'], (string)$server['PHP_AUTH_PW']];
    }
    // CGI/FastCGI may expose Basic credentials via Authorization instead.
    $header = $server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!is_string($header) || !preg_match('/^Basic\s+([A-Za-z0-9+\/=]+)$/iD', $header, $match)) return ['', ''];
    $decoded = base64_decode($match[1], true);
    if ($decoded === false || strpos($decoded, ':') === false) return ['', ''];
    return explode(':', $decoded, 2);
}
function rankifyDiagnosticPath() {
    return __DIR__ . '/../logs/diagnostics.log';
}
function rankifyDiagnosticEvent($event, array $fields = []) {
    if (!rankifyDiagnosticEnabled()) return;
    $allowed = ['page','severity','file','line','status','duration_ms','peak_kib','count','method'];
    $record = ['time'=>gmdate('c'), 'event'=>$event];
    foreach ($allowed as $key) {
        if (isset($fields[$key]) && is_scalar($fields[$key])) $record[$key] = $fields[$key];
    }
    $line = json_encode($record, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    if ($line === false) return;
    $path = rankifyDiagnosticPath();
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0750, true);
    $handle = @fopen($path, 'c+b');
    if (!$handle) return;
    @chmod($path, 0600);
    if (flock($handle, LOCK_EX)) {
        $size = fstat($handle)['size'] ?? 0;
        // Bound the file to 1 MiB, retaining approximately the newest half.
        if ($size > 1048576) {
            fseek($handle, -524288, SEEK_END);
            fgets($handle);
            $tail = stream_get_contents($handle);
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, $tail);
        }
        fseek($handle, 0, SEEK_END);
        fwrite($handle, $line . "\n");
        fflush($handle);
        flock($handle, LOCK_UN);
    }
    fclose($handle);
}
function rankifyDiagnosticTail($limit = 100) {
    $handle = @fopen(rankifyDiagnosticPath(), 'rb');
    if (!$handle) return [];
    $raw = '';
    if (flock($handle, LOCK_SH)) {
        $size = fstat($handle)['size'] ?? 0;
        if ($size > 131072) {
            fseek($handle, -131072, SEEK_END);
            fgets($handle);
        }
        $raw = stream_get_contents($handle);
        flock($handle, LOCK_UN);
    }
    fclose($handle);
    $out = [];
    foreach (array_slice(explode("\n", trim($raw)), -$limit) as $line) {
        $row = json_decode($line, true);
        if (is_array($row) && isset($row['event'], $row['time'])) $out[] = $row;
    }
    return array_reverse($out);
}
