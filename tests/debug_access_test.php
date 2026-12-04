<?php
require_once __DIR__.'/../inc/diagnostics.php';
function verifyDebug($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
putenv('RANKIFY_DEBUG_PASSWORD');
putenv('RANKIFY_DEBUG_ALLOWED_IPS');
verifyDebug(rankifyDiagnosticPassword()==='startt','default password');
verifyDebug(!rankifyDiagnosticEnabled(),'safe public default');
verifyDebug(!rankifyDiagnosticAccessAllowed('192.0.2.1'),'default denied');
putenv('RANKIFY_DEBUG_ALLOWED_IPS=192.0.2.1,2001:db8::1,invalid');
verifyDebug(rankifyDiagnosticEnabled(),'allowlist enables');
verifyDebug(rankifyDiagnosticAccessAllowed('192.0.2.1'),'trusted client');
verifyDebug(!rankifyDiagnosticAccessAllowed('192.0.2.2'),'untrusted client');
putenv('RANKIFY_DEBUG_PASSWORD=example-test-secret-123');
verifyDebug(!rankifyDiagnosticAccessAllowed('192.0.2.2'),'allowlist still applied');
putenv('RANKIFY_DEBUG_ALLOWED_IPS');
verifyDebug(rankifyDiagnosticAccessAllowed('192.0.2.2'),'strong password mode');
echo "Debug access checks passed.\n";
