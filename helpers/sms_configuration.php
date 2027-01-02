<?php
require_once __DIR__.'/private_storage.php';

function sms_configuration_path(bool $create = false): string {
    $configured=trim((string)(getenv('APP_PRIVATE_DIR') ?: ($_ENV['APP_PRIVATE_DIR']??$_SERVER['APP_PRIVATE_DIR']??'')));
    $private=$configured!=='' ? app_private_file('sms_settings.json',$create) : null;
    $path=$private ?: dirname(__DIR__).'/.env.sms.json';
    if (is_link($path)) throw new RuntimeException('SMS settings cannot be a symbolic link.');
    return $path;
}

function sms_configuration_load(): array {
    $settings=['default_provider'=>'arkesel',
        'arkesel'=>['sender'=>'FMC-KM','url'=>'https://sms.arkesel.com/api/v2/sms/send'],
        'hubtel'=>['sender'=>'FMC-KM','url'=>'https://sms.hubtel.com/v1/messages/send']];
    $public=__DIR__.'/../config/sms_settings.json';
    if (is_file($public)) {
        $defaults=json_decode((string)file_get_contents($public),true,512,JSON_THROW_ON_ERROR);
        // Public defaults are never a source of credentials.
        foreach(['arkesel','hubtel'] as $provider) foreach(['sender','url'] as $field) {
            if (isset($defaults[$provider][$field])) $settings[$provider][$field]=(string)$defaults[$provider][$field];
        }
        if (in_array($defaults['default_provider']??'', ['arkesel','hubtel'],true)) $settings['default_provider']=$defaults['default_provider'];
    }
    $path=sms_configuration_path();
    if ($path && is_file($path)) {
        $private=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($private)) throw new RuntimeException('Invalid private SMS configuration.');
        $settings=array_replace_recursive($settings,$private);
    }
    $environment=['arkesel'=>['api_key'=>'ARKESEL_API_KEY'],
        'hubtel'=>['api_key'=>'SMS_HUBTEL_API_KEY','api_secret'=>'SMS_HUBTEL_API_SECRET']];
    foreach($environment as $provider=>$fields) foreach($fields as $field=>$variable) {
        $value=(string)(getenv($variable) ?: '');
        if ($value!=='') $settings[$provider][$field]=$value;
        else $settings[$provider][$field]=(string)($settings[$provider][$field]??'');
    }
    if (getenv('SMS_SENDER')) foreach(['arkesel','hubtel'] as $provider) $settings[$provider]['sender']=(string)getenv('SMS_SENDER');
    return $settings;
}

function sms_configuration_save(array $settings): void {
    if (!in_array($settings['default_provider']??'', ['arkesel','hubtel'],true)) throw new InvalidArgumentException('Choose a valid SMS provider.');
    foreach (['arkesel'=>['api_key'=>'ARKESEL_API_KEY'],'hubtel'=>['api_key'=>'SMS_HUBTEL_API_KEY','api_secret'=>'SMS_HUBTEL_API_SECRET']] as $provider=>$fields) {
        foreach($fields as $field=>$variable) if (getenv($variable)) unset($settings[$provider][$field]);
    }
    $path=sms_configuration_path(true);
    // The temporary name is also covered by the .env.* HTTP and Git exclusions.
    $temporary=dirname($path).'/.env.sms.'.bin2hex(random_bytes(12)).'.tmp';
    $handle=fopen($temporary,'x');
    if ($handle===false) throw new RuntimeException('SMS settings storage is not writable.');
    try {
        chmod($temporary,0600);
        $json=json_encode($settings,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        if (fwrite($handle,$json)!==strlen($json)) throw new RuntimeException('SMS settings could not be saved.');
        fclose($handle);$handle=null;
        if (!rename($temporary,$path)) throw new RuntimeException('SMS settings could not be saved.');
        chmod($path,0600);
    } finally {
        if (is_resource($handle)) fclose($handle);
        if (is_file($temporary)) unlink($temporary);
    }
}
