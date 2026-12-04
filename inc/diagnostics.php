<?php
// Operational telemetry only: never record request URLs, headers, user data,
// exception messages, stack traces, session contents, or credentials.
function rankifyDiagnosticEnabled() {
    $password = getenv('RANKIFY_DEBUG_PASSWORD');
    return is_string($password) && strlen($password) >= 16;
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
