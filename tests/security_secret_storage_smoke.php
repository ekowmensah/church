<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require_once __DIR__.'/../helpers/environment.php';
require_once __DIR__.'/../helpers/sms_configuration.php';
require_once __DIR__.'/../helpers/sensitive_data.php';
function expect_private_security(bool $condition,string $message): void {if (!$condition) throw new RuntimeException($message);}
function reject_private_security(callable $operation): void {
    try {$operation();} catch (RuntimeException|InvalidArgumentException $e) {return;}
    throw new RuntimeException('Unsafe private storage input was accepted.');
}
$secret='fixture-'.bin2hex(random_bytes(18));$basic=base64_encode('fixture:'.$secret);
$redacted=sensitive_data_redact(['api_key'=>$secret,'nested'=>['clientsecret'=>$secret],
    'header'=>'Authorization: Basic '.$basic,'cookie'=>'Set-Cookie: auth='.$secret,
    'json'=>json_encode(['password'=>$secret]),'query'=>'https://example.invalid/?access_token='.$secret,
    'inline'=>'provider response: {"clientsecret":"'.$secret.'"}','status'=>'success']);
$encoded=json_encode($redacted);
expect_private_security(strpos($encoded,$secret)===false&&strpos($encoded,$basic)===false,'Diagnostic output leaked a credential.');
expect_private_security($redacted['status']==='success','Redaction changed non-secret status information.');
$original=app_private_directory();
expect_private_security($original!==null,'Set APP_PRIVATE_DIR to a private test parent first.');
$fixture=$original.DIRECTORY_SEPARATOR.'security-test-'.bin2hex(random_bytes(6));
$variables=['APP_PRIVATE_DIR','ARKESEL_API_KEY','SMS_HUBTEL_API_KEY','SMS_HUBTEL_API_SECRET'];$saved=[];
foreach($variables as $variable) {$saved[$variable]=getenv($variable);unset($_ENV[$variable],$_SERVER[$variable]);putenv($variable);}
try {
    putenv('APP_PRIVATE_DIR='.$fixture);
    $settings=sms_configuration_load();$settings['arkesel']['api_key']=$secret;
    $settings['hubtel']['api_key']='fixture-client';$settings['hubtel']['api_secret']=$secret;
    sms_configuration_save($settings);
    $loaded=sms_configuration_load();
    expect_private_security($loaded['arkesel']['api_key']===$secret&&$loaded['hubtel']['api_secret']===$secret,'Private SMS settings did not round-trip.');
    $path=app_private_file('sms_settings.json');
    expect_private_security(is_file($path)&&str_starts_with($path,$fixture.DIRECTORY_SEPARATOR),'Settings were written outside the configured directory.');
    reject_private_security(fn()=>app_private_file('../sms_settings.json',true));
    putenv('APP_PRIVATE_DIR='.dirname(__DIR__).'/public-secrets');
    reject_private_security(fn()=>app_private_directory(true));
    putenv('APP_PRIVATE_DIR='.$fixture);
    $managed='fixture-env-'.bin2hex(random_bytes(12));putenv('ARKESEL_API_KEY='.$managed);
    expect_private_security(sms_configuration_load()['arkesel']['api_key']===$managed,'Server-managed credential did not override saved settings.');
    sms_configuration_save(sms_configuration_load());
    expect_private_security(strpos(file_get_contents($path),$managed)===false,'An environment-managed secret was copied into the settings file.');
    $public=json_decode(file_get_contents(__DIR__.'/../config/sms_settings.json'),true);
    foreach(['arkesel','hubtel'] as $provider) foreach(['api_key','api_secret'] as $field) expect_private_security(empty($public[$provider][$field]),'Tracked defaults contain a credential.');
} finally {
    if (is_file($fixture.'/sms_settings.json')) unlink($fixture.'/sms_settings.json');
    if (is_dir($fixture)) rmdir($fixture);
    foreach($saved as $variable=>$value) {if ($value===false) putenv($variable);else putenv($variable.'='.$value);}
}
echo "PASS: private storage boundaries, credential preservation, environment overrides, safe defaults and nested diagnostic redaction.\n";
