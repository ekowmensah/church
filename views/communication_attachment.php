<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/communication.php';
require_login();
$memberId = (int) ($_SESSION['member_id'] ?? 0);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(404); exit; }
$context=communication_context($conn);
if (!$context['member']&&!$context['publish']) {http_response_code(403);exit;}
$ids=$context['church_ids'];if(!$ids){http_response_code(404);exit;}
communication_archive_expired($conn,$ids);
$marks=implode(',',array_fill(0,count($ids),'?'));
$sql="SELECT c.kind,c.attachment_name,c.attachment_type,c.attachment_data FROM church_communications c WHERE c.id=? AND c.church_id IN ($marks) AND c.attachment_data IS NOT NULL";
if($context['member'])$sql.=' AND c.archived=0 AND c.starts_at<=NOW() AND (c.expires_at IS NULL OR c.expires_at>NOW())';
$stmt=$conn->prepare($sql);$types='i'.str_repeat('i',count($ids));$params=array_merge([$id],$ids);
$stmt->bind_param($types,...$params);$stmt->execute();$file=$stmt->get_result()->fetch_assoc();$stmt->close();
if (!$file) { http_response_code(404); exit; }
if (!$context['member'] && !($file['kind']==='notice' ? $context['noticeboard'] : $context['announcements'])) {http_response_code(403);exit;}
$inline=isset($_GET['inline'])&&in_array($file['attachment_type'],['image/jpeg','image/png','image/webp'],true);
header('Content-Type: '.($inline?$file['attachment_type']:'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header("Content-Disposition: ".($inline?'inline':'attachment')."; filename=\"download\"; filename*=UTF-8''".rawurlencode($file['attachment_name']));
header('Content-Length: '.strlen($file['attachment_data']));
echo $file['attachment_data'];
