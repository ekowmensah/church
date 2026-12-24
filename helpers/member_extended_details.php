<?php
function member_extended_empty(): array { return ['nationality' => '', 'titles' => [], 'education' => []]; }
function member_extended_get(mysqli $conn, int $memberId): array {
    $stmt=$conn->prepare('SELECT nationality,titles_json,education_json FROM member_extended_details WHERE member_id=?'); $stmt->bind_param('i',$memberId); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
    return $row ? ['nationality'=>$row['nationality'], 'titles'=>json_decode($row['titles_json'],true) ?: [], 'education'=>json_decode($row['education_json'],true) ?: []] : member_extended_empty();
}
function member_extended_input(array $input): array {
    $result=member_extended_empty(); $result['nationality']=trim((string)($input['nationality'] ?? ''));
    $nationalities=json_decode(file_get_contents(__DIR__.'/member_nationalities.json'),true);
    if ($result['nationality'] === '' || !in_array($result['nationality'], $nationalities, true)) throw new RuntimeException('Select a nationality.');
    foreach ((array)($input['member_titles'] ?? []) as $title) {
        $title=trim((string)$title); if ($title==='') continue;
        if (mb_strlen($title)>80 || count($result['titles'])>=20) throw new RuntimeException('Enter valid titles (up to 20, each at most 80 characters).');
        foreach ($result['titles'] as $existing) if (mb_strtolower($existing)===mb_strtolower($title)) throw new RuntimeException('Each title may be selected only once.');
        $result['titles'][]=$title;
    }
    if (!$result['titles']) throw new RuntimeException('Add at least one title.');
    foreach ((array)($input['education'] ?? []) as $entry) {
        if (!is_array($entry)) throw new RuntimeException('Enter a valid education record.');
        $qualification=trim((string)($entry['qualification'] ?? '')); $institution=trim((string)($entry['institution'] ?? '')); $month=trim((string)($entry['month'] ?? ''));
        if ($qualification==='' && $institution==='' && $month==='') continue;
        if ($qualification==='' || $institution==='' || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month) || mb_strlen($qualification)>200 || mb_strlen($institution)>200 || count($result['education'])>=30) throw new RuntimeException('Enter a qualification, institution and valid month/year for each education record.');
        $result['education'][]=['qualification'=>$qualification,'institution'=>$institution,'month'=>$month];
    }
    return $result;
}
function member_extended_save(mysqli $conn, int $memberId, array $data): void {
    $titles=json_encode($data['titles'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); $education=json_encode($data['education'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); $nationality=$data['nationality'];
    $stmt=$conn->prepare('INSERT INTO member_extended_details (member_id,nationality,titles_json,education_json) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nationality=VALUES(nationality),titles_json=VALUES(titles_json),education_json=VALUES(education_json)');
    $stmt->bind_param('isss',$memberId,$nationality,$titles,$education); $stmt->execute(); $stmt->close();
}

function member_photo_exists(string $name): bool {
    return $name !== '' && basename($name) === $name && is_file(__DIR__.'/../uploads/members/'.$name);
}
function member_photo_prepare($upload, string $cameraData, string $existing, ?string &$newPath): string {
    $newPath = null; $binary = null;
    if ($cameraData !== '') {
        if (!preg_match('/^data:image\/(?:png|jpeg|webp);base64,/', $cameraData)) throw new RuntimeException('Provide a valid JPEG, PNG or WebP picture.');
        $binary = base64_decode(substr($cameraData, strpos($cameraData, ',') + 1), true);
    } elseif (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($upload['tmp_name'] ?? ''))) throw new RuntimeException('Unable to upload the picture.');
        if (($upload['size'] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('Picture must be no larger than 5 MB.');
        $binary = file_get_contents($upload['tmp_name']);
    }
    if ($binary === null) {
        if (!member_photo_exists($existing)) throw new RuntimeException('A member picture is required.');
        return $existing;
    }
    if ($binary === false || strlen($binary) === 0 || strlen($binary) > 5 * 1024 * 1024) throw new RuntimeException('Provide a valid picture no larger than 5 MB.');
    $info = @getimagesizefromstring($binary); $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Picture must be JPEG, PNG or WebP.');
    $dir = __DIR__.'/../uploads/members';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('Unable to store the picture.');
    $name = 'member_'.bin2hex(random_bytes(16)).'.'.$types[$info[2]]; $path = $dir.'/'.$name;
    if (file_put_contents($path, $binary, LOCK_EX) !== strlen($binary)) { @unlink($path); throw new RuntimeException('Unable to store the picture.'); }
    $newPath = $path; return $name;
}
