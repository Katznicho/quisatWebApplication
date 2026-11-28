<?php

/**
 * Force live Hostinger to production mode. Safe to run on every deploy.
 * Does not print secrets.
 */
$file = dirname(__DIR__).'/.env';

if (! is_file($file)) {
    fwrite(STDERR, ".env not found\n");
    exit(1);
}

$env = file_get_contents($file);
if ($env === false) {
    fwrite(STDERR, "Unable to read .env\n");
    exit(1);
}

$replacements = [
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
];

foreach ($replacements as $key => $value) {
    $pattern = '/^'.preg_quote($key, '/').'=.*/m';
    if (preg_match($pattern, $env)) {
        $env = preg_replace($pattern, $key.'='.$value, $env, 1);
    } else {
        $env = rtrim($env)."\n".$key.'='.$value."\n";
    }
}

if (file_put_contents($file, $env) === false) {
    fwrite(STDERR, "Unable to write .env\n");
    exit(1);
}

echo "Set APP_ENV=production and APP_DEBUG=false\n";
