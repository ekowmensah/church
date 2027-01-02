<?php

/** Server-local storage must sit outside the application and document root. */
function app_private_directory(bool $create = false): ?string {
    $configured=trim((string)(getenv('APP_PRIVATE_DIR') ?: ($_ENV['APP_PRIVATE_DIR']??$_SERVER['APP_PRIVATE_DIR']??'')));
    if ($configured==='') {
        if ($create) throw new RuntimeException('Configure APP_PRIVATE_DIR outside the web root before saving secrets.');
        return null;
    }
    if (!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$configured)) throw new RuntimeException('APP_PRIVATE_DIR must be an absolute path.');
    $normalize=static function(string $path): string {
        $path=str_replace('\\','/',$path);$parts=[];
        foreach(explode('/',$path) as $part) {if ($part===''||$part==='.') continue;if ($part==='..') array_pop($parts);else $parts[]=$part;}
        return rtrim((str_starts_with($path,'/')?'/':'').implode('/',$parts),'/');
    };
    $project=realpath(dirname(__DIR__));$roots=[$project];
    if (!empty($_SERVER['DOCUMENT_ROOT'])) $roots[]=(string)$_SERVER['DOCUMENT_ROOT'];
    for ($ancestor=dirname($project);$ancestor!==dirname($ancestor);$ancestor=dirname($ancestor)) {
        if (in_array(strtolower(basename($ancestor)),['htdocs','public_html','wwwroot','www'],true)) $roots[]=$ancestor;
    }
    $assertPrivate=static function(string $path) use($roots,$normalize): void {
        $path=strtolower($normalize($path));
        foreach($roots as $root) {
            $root=strtolower($normalize($root));
            if ($path===$root || str_starts_with($path,$root.'/')) throw new RuntimeException('Private storage cannot be inside the web root.');
        }
    };
    $assertPrivate($configured);
    // Resolve the existing ancestor first so symlinks cannot bypass the check.
    $ancestor=$configured;
    while (!file_exists($ancestor) && dirname($ancestor)!==$ancestor) $ancestor=dirname($ancestor);
    $resolvedAncestor=realpath($ancestor);
    if (!$resolvedAncestor) throw new RuntimeException('Private storage parent is unavailable.');
    $assertPrivate($resolvedAncestor.DIRECTORY_SEPARATOR.ltrim(substr($configured,strlen($ancestor)),'/\\'));
    if (!is_dir($configured)) {
        if (!$create) return null;
        if (!mkdir($configured,0700,true) && !is_dir($configured)) throw new RuntimeException('Private storage could not be created.');
    }
    $resolved=realpath($configured);$assertPrivate($resolved);
    return $resolved;
}

function app_private_file(string $name, bool $create = false): ?string {
    if (!preg_match('/^[a-zA-Z0-9_.-]+$/',$name) || $name==='.' || $name==='..') throw new InvalidArgumentException('Invalid private file name.');
    $directory=app_private_directory($create);
    if (!$directory) return null;
    $path=$directory.DIRECTORY_SEPARATOR.$name;
    if (is_link($path)) throw new RuntimeException('Private files cannot be symbolic links.');
    return $path;
}

function app_private_write_json(string $name, array $data): void {
    $path=app_private_file($name,true);$temporary=tempnam(dirname($path),'private-');
    if ($temporary===false) throw new RuntimeException('Private storage is not writable.');
    try {
        chmod($temporary,0600);
        $json=json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($temporary,$json,LOCK_EX)!==strlen($json) || !rename($temporary,$path)) throw new RuntimeException('Private settings could not be saved.');
        chmod($path,0600);
    } finally {if (is_file($temporary)) unlink($temporary);}
}
