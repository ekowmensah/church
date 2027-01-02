<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require_once __DIR__.'/../helpers/database_connection.php';
function expect_database_config(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$fixture=['DB_HOST'=>'localhost','DB_PORT'=>'3307','DB_NAME'=>'fixture_db','DB_USER'=>'fixture_user','DB_PASS'=>'0'];
$resolved=app_database_settings(static fn($key)=>$fixture[$key]??null);
expect_database_config($resolved===$fixture,'Explicit database settings changed.');
$fixture['DB_PASS']='';
expect_database_config(app_database_settings(static fn($key)=>$fixture[$key]??null)['DB_PASS']==='','An intentional empty password was replaced.');
$fixture['DB_PASS']=' spaced # fixture $ value ';
expect_database_config(app_database_settings(static fn($key)=>$fixture[$key]??null)['DB_PASS']===$fixture['DB_PASS'],'Password characters were changed.');
$defaults=app_database_settings(static fn($key)=>null);
expect_database_config($defaults['DB_NAME']==='myfreemangitbak','Database defaults are inconsistent.');
expect_database_config(str_contains(app_database_failure_hint(1045),'rejected the login'),'Login failures need an authentication diagnostic.');
expect_database_config(str_contains(app_database_failure_hint(1044),'privileges'),'Database access failures need a privilege diagnostic.');
expect_database_config(str_contains(app_database_failure_hint(1049),'does not exist'),'Missing databases need a distinct diagnostic.');
expect_database_config(str_contains(app_database_failure_hint(2002),'socket'),'Socket failures need a connection diagnostic.');
$saved=[getenv('DB_PASS'),$_ENV['DB_PASS']??null,$_SERVER['DB_PASS']??null];
try {
    putenv('DB_PASS=0');$_ENV['DB_PASS']='stale-fixture';$_SERVER['DB_PASS']='stale-fixture';
    expect_database_config(app_database_settings()['DB_PASS']==='0','A valid process password was replaced by a stale value.');
    putenv('DB_PASS=');
    expect_database_config(app_database_settings()['DB_PASS']==='','An empty process password was replaced by a stale value.');
} finally {
    [$value,$env,$server]=$saved;
    if ($value===false) putenv('DB_PASS');else putenv('DB_PASS='.$value);
    if ($env===null) unset($_ENV['DB_PASS']);else $_ENV['DB_PASS']=$env;
    if ($server===null) unset($_SERVER['DB_PASS']);else $_SERVER['DB_PASS']=$server;
}
echo "PASS: consistent database settings, exact passwords and environment precedence.\n";
