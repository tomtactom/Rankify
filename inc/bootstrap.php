<?php
require_once __DIR__.'/diagnostics.php';
// Production errors remain in the hosting provider's error log; never render
// PHP errors to visitors. Diagnostic events only contain safe metadata.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (rankifyDiagnosticEnabled()) {
    $rankifyStart = microtime(true);
    $rankifyPage = basename($_SERVER['SCRIPT_FILENAME'] ?? 'unknown');
    set_error_handler(static function ($severity, $message, $file, $line) use ($rankifyPage) {
        if (error_reporting() & $severity) {
            rankifyDiagnosticEvent('php_error', ['page'=>$rankifyPage,'severity'=>$severity,'file'=>basename($file),'line'=>$line]);
        }
        return false; // Preserve native PHP logging.
    });
    register_shutdown_function(static function () use ($rankifyStart, $rankifyPage) {
        $error = error_get_last();
        if ($error && in_array($error['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR], true)) {
            rankifyDiagnosticEvent('php_fatal', ['page'=>$rankifyPage,'severity'=>$error['type'],'file'=>basename($error['file']),'line'=>$error['line']]);
        }
        rankifyDiagnosticEvent('request_end', ['page'=>$rankifyPage,'status'=>http_response_code() ?: 200,
            'duration_ms'=>(int)round((microtime(true)-$rankifyStart)*1000),
            'peak_kib'=>(int)ceil(memory_get_peak_usage(true)/1024)]);
    });
}
