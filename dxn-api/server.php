<?php

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? ''
);

// This file allows us to emulate Apache's "mod_rewrite" functionality from the
// built-in PHP web server. This provides a convenient way to test a Laravel
// application without having installed a "real" web server software here.
if ($uri !== '/' && $uri !== '' && file_exists(__DIR__.'/public'.$uri)) {
    return false;
}

// The built-in server resolves /admin/... against public/admin/index.html
// with PATH_INFO=/... (e.g. /login), which would hide the real path from
// the router. Normalize to the front controller so REQUEST_URI wins.
$_SERVER['SCRIPT_NAME'] = '/index.php';
unset($_SERVER['PATH_INFO']);

require_once __DIR__.'/public/index.php';
