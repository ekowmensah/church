<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
$fixture=sys_get_temp_dir().'/church-settings-'.bin2hex(random_bytes(8));
mkdir($fixture.'/helpers',0700,true);
$variables=['APP_PRIVATE_DIR','ARKESEL_API_KEY','SMS_HUBTEL_API_KEY','SMS_HUBTEL_API_SECRET'];$saved=[];
foreach($variables as $variable) {
    $saved[$variable]=[getenv($variable),$_ENV[$variable]??null,$_SERVER[$variable]??null];
    putenv($variable);unset($_ENV[$variable],$_SERVER[$variable]);
}
try {
    foreach(['private_storage.php','sms_configuration.php'] as $file) copy(__DIR__.'/../helpers/'.$file,$fixture.'/helpers/'.$file);
    require $fixture.'/helpers/sms_configuration.php';
    $settings=sms_configuration_load();$secret='fixture-'.bin2hex(random_bytes(12));
    $settings['arkesel']['api_key']=$secret;sms_configuration_save($settings);
    if (realpath(sms_configuration_path())!==realpath($fixture.'/.env.sms.json') || sms_configuration_load()['arkesel']['api_key']!==$secret) throw new RuntimeException('Site settings did not round-trip.');
    $settings=sms_configuration_load();$settings['default_provider']='hubtel';sms_configuration_save($settings);
    if (sms_configuration_load()['arkesel']['api_key']!==$secret) throw new RuntimeException('Saved credential was lost.');
    putenv('ARKESEL_API_KEY=fixture-managed');sms_configuration_save(sms_configuration_load());
    if (sms_configuration_load()['arkesel']['api_key']!=='fixture-managed' || str_contains(file_get_contents(sms_configuration_path()),'fixture-managed')) throw new RuntimeException('Environment override was copied into settings.');
    if (count(glob($fixture.'/.env.sms.*.tmp'))!==0) throw new RuntimeException('Temporary settings file remained.');
    echo "PASS: site-local SMS storage, credential preservation and environment overrides.\n";
} finally {
    foreach(glob($fixture.'/.env.sms*') as $file) unlink($file);
    foreach(glob($fixture.'/helpers/*') as $file) unlink($file);
    rmdir($fixture.'/helpers');rmdir($fixture);
    foreach($saved as $variable=>[$value,$env,$server]) {
        if ($value===false) putenv($variable);else putenv($variable.'='.$value);
        if ($env!==null) $_ENV[$variable]=$env;
        if ($server!==null) $_SERVER[$variable]=$server;
    }
}
