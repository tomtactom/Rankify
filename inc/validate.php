<?php
function validate_set_path($set) {
    if (!is_string($set) || $set === '' || strlen($set)>1024 || preg_match('/[\x00-\x1F\x7F]/', $set)) return null;
    $set = str_replace('\\', '/', $set);
    $parts = explode('/', $set);
    if (count($parts) !== 2) return null;
    [$dir, $file] = $parts;
    if (!in_array($dir, ['punkte','thurstone','bradleyterry'], true) ||
        $file === '' || strpos($file, '..') !== false ||
        pathinfo($file, PATHINFO_EXTENSION) !== 'csv') return null;
    $root = realpath(__DIR__.'/../data/'.$dir);
    $resolved = $root === false ? false : realpath($root.'/'.$file);
    if ($resolved === false || dirname($resolved) !== $root || !is_file($resolved) || !is_readable($resolved)) return null;
    return $dir.'/'.$file;
}
