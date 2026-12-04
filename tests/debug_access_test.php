<?php
require_once __DIR__.'/../inc/diagnostics.php';
function verifyDebug($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
putenv('RANKIFY_DEBUG_PASSWORD');
putenv('RANKIFY_DEBUG_ALLOWED_IPS');
verifyDebug(rankifyDiagnosticReadPassword(__DIR__.'/../settings.php.bak')==='','backup disabled by default');
verifyDebug(rankifyDiagnosticAccessAllowed('192.0.2.1'),'no optional allowlist');
putenv('RANKIFY_DEBUG_PASSWORD=startt');
verifyDebug(!rankifyDiagnosticEnabled(),'known default blocked');
putenv('RANKIFY_DEBUG_PASSWORD=example-test-secret-123');
verifyDebug(rankifyDiagnosticPassword()==='example-test-secret-123','environment override');
verifyDebug(rankifyDiagnosticEnabled(),'configured password enables');
putenv('RANKIFY_DEBUG_ALLOWED_IPS=192.0.2.1,2001:db8::1,invalid');
verifyDebug(rankifyDiagnosticAccessAllowed('192.0.2.1'),'trusted client');
verifyDebug(!rankifyDiagnosticAccessAllowed('192.0.2.2'),'untrusted client');
putenv('RANKIFY_DEBUG_ALLOWED_IPS=invalid');
verifyDebug(!rankifyDiagnosticAccessAllowed('192.0.2.1'),'invalid allowlist fails closed');
verifyDebug(rankifyDiagnosticCredentials(['PHP_AUTH_USER'=>'debug','PHP_AUTH_PW'=>'test'])===['debug','test'],'native basic auth');
verifyDebug(rankifyDiagnosticCredentials(['HTTP_AUTHORIZATION'=>'Basic '.base64_encode('debug:test:123')])===['debug','test:123'],'FastCGI basic auth');
verifyDebug(rankifyDiagnosticCredentials(['REDIRECT_HTTP_AUTHORIZATION'=>'Basic '.base64_encode('debug:test')])===['debug','test'],'redirected auth');
verifyDebug(rankifyDiagnosticCredentials(['HTTP_AUTHORIZATION'=>'Basic invalid'])===['',''],'malformed auth');
echo "Debug access checks passed.\n";
