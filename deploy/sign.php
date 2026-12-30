<?php

/*
 * Signs the description of a package, so that installed apps only accept updates from us.
 *
 * php deploy/sign.php key                    new pair of keys. Only once: apps know the public key and don't
 *                                            accept updates signed with another one.
 * php deploy/sign.php <package.json> <news>  prints update.json, key in UPDATE_SIGNING_KEY
 * php deploy/sign.php check                  does UPDATE_SIGNING_KEY match the public key of the app?
 */

if (($argv[1] ?? '') === 'key') {
    $pair = sodium_crypto_sign_keypair();
    echo "Public key, for 'public_key' in config/updates.php:\n  ".base64_encode(sodium_crypto_sign_publickey($pair))."\n\n";
    echo "Private key, as the secret UPDATE_SIGNING_KEY on GitHub and in your password manager. Never commit it:\n  "
        .base64_encode(sodium_crypto_sign_secretkey($pair))."\n";
    exit;
}

$key = base64_decode((string) getenv('UPDATE_SIGNING_KEY'), true);
if (! $key || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "UPDATE_SIGNING_KEY is not a valid key\n");
    exit(1);
}

if (($argv[1] ?? '') === 'check') {
    $public = base64_encode(sodium_crypto_sign_publickey_from_secretkey($key));
    if (! str_contains((string) file_get_contents(__DIR__.'/../config/updates.php'), "'{$public}'")) {
        fwrite(STDERR, "UPDATE_SIGNING_KEY doesn't match public_key in config/updates.php, apps would refuse the update\n");
        exit(1);
    }
    echo "UPDATE_SIGNING_KEY matches\n";
    exit;
}

$news = [];
$version = null;
foreach (file($argv[2], FILE_IGNORE_NEW_LINES) as $line) {
    if (preg_match('/^## (\S+)$/', $line, $match)) {
        $version = $match[1];
    } elseif ($version !== null && str_starts_with($line, '- ')) {
        $news[$version][] = substr($line, 2);
    } elseif ($version !== null && str_starts_with($line, '  ')) {
        $news[$version][array_key_last($news[$version])] .= ' '.trim($line);
    }
}

$manifest = json_encode(json_decode(file_get_contents($argv[1]), true) + ['news' => $news], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
echo json_encode(['manifest' => $manifest, 'signature' => base64_encode(sodium_crypto_sign_detached($manifest, $key))], JSON_THROW_ON_ERROR), "\n";
