<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/sms_configuration.php';
if (!is_logged_in() || (!is_super_admin() && !has_permission('edit_sms_settings'))) {http_response_code(403);exit('Forbidden');}
$settings=sms_configuration_load();$error='';
$managed=['arkesel_api_key'=>'ARKESEL_API_KEY','hubtel_api_key'=>'SMS_HUBTEL_API_KEY','hubtel_api_secret'=>'SMS_HUBTEL_API_SECRET'];
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    if (!csrf_is_valid($_POST['csrf_token']??null)) {http_response_code(403);$error='Your form expired. Refresh the page and try again.';}
    else try {
        $next=$settings;$provider=$_POST['default_provider']??'';
        if (!is_string($provider)||!in_array($provider,['arkesel','hubtel'],true)) throw new InvalidArgumentException('Choose a valid SMS provider.');
        $next['default_provider']=$provider;
        foreach(['arkesel','hubtel'] as $name) {
            $sender=$_POST[$name.'_sender']??'';
            if (!is_string($sender)||!preg_match('/^[a-zA-Z0-9 ._-]{1,11}$/',trim($sender))) throw new InvalidArgumentException('Sender IDs must be 1 to 11 letters, numbers, spaces or ._- characters.');
            $next[$name]['sender']=trim($sender);
        }
        foreach(['arkesel'=>['api_key'],'hubtel'=>['api_key','api_secret']] as $name=>$fields) foreach($fields as $field) {
            $input=$name.'_'.$field;$value=$_POST[$input]??'';
            if (!is_string($value)||strlen($value)>512||preg_match('/[\r\n]/',$value)) throw new InvalidArgumentException('Enter a valid single-line credential.');
            $value=trim($value);
            if ($value==='') continue; // Blank fields preserve configured credentials.
            if (getenv($managed[$input])) throw new InvalidArgumentException('This credential is managed by the server environment. Update it there.');
            $next[$name][$field]=$value;
        }
        sms_configuration_save($next);$_SESSION['sms_settings_updated']=true;
        header('Location: sms_settings.php',true,303);exit;
    } catch (InvalidArgumentException $e) {http_response_code(422);$error=$e->getMessage();}
    catch (Throwable $e) {http_response_code(500);error_log('Private SMS settings could not be saved.');$error='SMS settings could not be saved. Check the private storage configuration.';}
}
$saved=!empty($_SESSION['sms_settings_updated']);unset($_SESSION['sms_settings_updated']);
$h=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$page_title='SMS Provider Settings';ob_start();
?>
<div class="container-fluid py-4"><h1 class="h3 mb-3">SMS Provider Settings</h1>
<?php if($error):?><div class="alert alert-danger" role="alert"><?= $h($error) ?></div><?php elseif($saved):?><div class="alert alert-success" role="status">SMS settings updated.</div><?php endif;?>
<p class="text-muted">Credentials are stored privately. Leave a credential blank to keep its current value.</p>
<form method="post" class="card card-body shadow-sm" style="max-width:700px" autocomplete="off"><?= csrf_input() ?>
<div class="form-group"><label for="default_provider">Default provider</label><select class="form-control" name="default_provider" id="default_provider"><?php foreach(['arkesel'=>'Arkesel','hubtel'=>'Hubtel'] as $name=>$label):?><option value="<?= $name ?>" <?= $settings['default_provider']===$name?'selected':'' ?>><?= $label ?></option><?php endforeach;?></select></div>
<?php foreach(['arkesel'=>'Arkesel','hubtel'=>'Hubtel'] as $name=>$label):?><fieldset class="border-top pt-3 mt-3"><legend class="h5"><?= $label ?> configuration</legend>
<?php foreach($name==='hubtel'?['api_key'=>'API key','api_secret'=>'API secret']:['api_key'=>'API key'] as $field=>$fieldLabel):$input=$name.'_'.$field;$serverManaged=(bool)getenv($managed[$input]);?>
<div class="form-group"><label for="<?= $input ?>"><?= $fieldLabel ?></label><input type="password" class="form-control" id="<?= $input ?>" name="<?= $input ?>" maxlength="512" autocomplete="new-password" <?= $serverManaged?'disabled':'' ?> aria-describedby="<?= $input ?>Help"><small class="form-text text-muted" id="<?= $input ?>Help"><?= $serverManaged?'Managed by the server environment.':(!empty($settings[$name][$field])?'Configured. Leave blank to keep the current credential.':'Not configured. Enter the provider credential.') ?></small></div>
<?php endforeach;?>
<div class="form-group"><label for="<?= $name ?>_sender">Sender ID</label><input type="text" class="form-control" id="<?= $name ?>_sender" name="<?= $name ?>_sender" value="<?= $h($settings[$name]['sender']) ?>" maxlength="11" required><small class="form-text text-muted">Use a sender ID registered with your provider.</small></div></fieldset><?php endforeach;?>
<button type="submit" class="btn btn-primary">Save settings</button></form><a href="sms_bulk.php" class="btn btn-secondary mt-3">Back to Bulk SMS</a></div>
<?php $page_content=ob_get_clean();include __DIR__.'/../includes/layout.php';
