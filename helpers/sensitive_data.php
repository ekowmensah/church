<?php

function sensitive_data_redact($value) {
    if (is_array($value)) {
        $result=[];
        foreach($value as $key=>$item) {
            $secret=is_string($key) && preg_match('/authorization|cookie|api[-_]?key|client[-_]?secret|password|passwd|secret|access[-_]?token|refresh[-_]?token/i',$key);
            $result[$key]=$secret?'[REDACTED]':sensitive_data_redact($item);
        }
        return $result;
    }
    if (!is_string($value)) return $value;
    $json=json_decode($value,true);
    if (is_array($json)) return json_encode(sensitive_data_redact($json),JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    $value=preg_replace('/\b(Basic|Bearer)\s+[A-Za-z0-9_.+\/=:-]+/i','$1 [REDACTED]',$value);
    $value=preg_replace('/((?:Set-Cookie|Cookie)\s*:\s*)[^\r\n]*/i','$1[REDACTED]',$value);
    $value=preg_replace('/([?&](?:api[-_]?key|client[-_]?secret|password|access[-_]?token)=)[^&\s]*/i','$1[REDACTED]',$value);
    $value=preg_replace('/(["\']?(?:api[-_]?key|client[-_]?secret|password|secret|access[-_]?token)["\']?\s*[:=]\s*)(["\'])[^"\']*\2/i','$1$2[REDACTED]$2',$value);
    return $value;
}
