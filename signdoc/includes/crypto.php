<?php
/* includes/crypto.php — semua fungsi kriptografi SignDoc */

/* ─── OPENSSL CONF (fix Windows/Laragon) ─── */

/**
 * Cari path openssl.cnf — dibutuhkan di Windows karena PHP
 * tidak selalu bisa menemukannya otomatis.
 */
function getOpensslConf(): string {
    /* Kalau sudah di-set via environment, pakai itu */
    $env = getenv('OPENSSL_CONF');
    if ($env && file_exists($env)) return $env;

    /* Lokasi eksak umum Laragon */
    $candidates = [
        'C:/laragon/bin/php/php-8.1/extras/ssl/openssl.cnf',
        'C:/laragon/bin/php/php-8.2/extras/ssl/openssl.cnf',
        'C:/laragon/bin/php/php-8.3/extras/ssl/openssl.cnf',
        'C:/laragon/bin/php/php-8.4/extras/ssl/openssl.cnf',
        'C:/laragon/usr/ssl/openssl.cnf',
        'C:/xampp/php/extras/ssl/openssl.cnf',
        'C:/xampp/apache/conf/openssl.cnf',
        'C:/php/extras/ssl/openssl.cnf',
    ];

    foreach ($candidates as $path) {
        if (file_exists($path)) return $path;
    }

    /* Cari dari path PHP yang sedang berjalan */
    $phpDir = dirname(PHP_BINARY);
    $guesses = [
        $phpDir . '/extras/ssl/openssl.cnf',
        $phpDir . '/../extras/ssl/openssl.cnf',
        $phpDir . '/openssl.cnf',
    ];
    foreach ($guesses as $g) {
        if (file_exists($g)) return realpath($g);
    }

    /* Wildcard: cari semua folder php-* di Laragon */
    $globs = glob('C:/laragon/bin/php/php-*/extras/ssl/openssl.cnf');
    if (!empty($globs)) return $globs[0];

    /* Wildcard: cari di seluruh drive C di folder extras/ssl */
    $globs2 = glob('C:/*/php*/extras/ssl/openssl.cnf');
    if (!empty($globs2)) return $globs2[0];

    return '';
}

/* ─── KEY PAIR ─── */

/**
 * Generate RSA-2048 key pair.
 * Private key dienkripsi dengan AES-256-CBC menggunakan password user.
 * Mengembalikan ['public_key' => string, 'private_key_enc' => string]
 */
function generateKeyPair(string $password): array {
    /* Fix Windows/Laragon: set OPENSSL_CONF sebelum generate */
    $confPath = getOpensslConf();
    if ($confPath) putenv('OPENSSL_CONF=' . $confPath);

    $config = [
        'digest_alg'       => 'sha256',
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ];
    if ($confPath) $config['config'] = $confPath;

    $res = openssl_pkey_new($config);
    if (!$res) {
        throw new RuntimeException('Gagal generate key pair: ' . openssl_error_string());
    }

    /* Export public key */
    $details   = openssl_pkey_get_details($res);
    $publicKey = $details['key'];

    /* Export private key dalam PEM — config wajib dipass juga di Windows */
    $exportConfig = $confPath ? ['config' => $confPath] : [];
    $ok = openssl_pkey_export($res, $privatePem, null, $exportConfig ?: null);
    if (!$ok || empty($privatePem)) {
        throw new RuntimeException('Gagal export private key: ' . openssl_error_string());
    }

    $privateKeyEnc = encryptPrivateKey($privatePem, $password);

    return [
        'public_key'      => $publicKey,
        'private_key_enc' => $privateKeyEnc,
    ];
}

/**
 * Enkripsi PEM private key dengan AES-256-CBC.
 * Output format: base64(iv + ciphertext)
 */
function encryptPrivateKey(string $privatePem, string $password): string {
    $key = hash('sha256', $password, true);      /* 32 byte key */
    $iv  = random_bytes(16);                      /* 16 byte IV acak */

    $encrypted = openssl_encrypt($privatePem, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($encrypted === false) {
        throw new RuntimeException('Enkripsi private key gagal.');
    }

    /* Simpan IV di depan ciphertext, encode base64 */
    return base64_encode($iv . $encrypted);
}

/**
 * Dekripsi private key.
 * Mengembalikan PEM string atau false jika password salah.
 */
function decryptPrivateKey(string $encryptedB64, string $password): string|false {
    $raw  = base64_decode($encryptedB64);
    if ($raw === false || strlen($raw) < 17) return false;

    $key  = hash('sha256', $password, true);
    $iv   = substr($raw, 0, 16);
    $data = substr($raw, 16);

    $decrypted = openssl_decrypt($data, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return $decrypted;
}

/* ─── HASH ─── */

/**
 * Hitung SHA-256 dari isi file (bukan nama).
 */
function hashFile256(string $filepath): string {
    $hash = hash_file('sha256', $filepath);
    if ($hash === false) {
        throw new RuntimeException('Gagal membaca file untuk hashing.');
    }
    return $hash;
}

/* ─── SIGNING ─── */

/**
 * Tanda tangani hash dokumen menggunakan kunci privat RSA.
 * @param string $hash       SHA-256 hex string
 * @param string $encPrivKey Encrypted private key (dari DB)
 * @param string $password   Password user
 * @return string            Signature dalam base64
 * @throws RuntimeException  Jika password salah atau signing gagal
 */
function signDocument(string $hash, string $encPrivKey, string $password): string {
    $privatePem = decryptPrivateKey($encPrivKey, $password);
    if ($privatePem === false) {
        throw new RuntimeException('Password salah — tidak bisa membuka kunci privat.');
    }

    $privKey = openssl_pkey_get_private($privatePem);
    if (!$privKey) {
        throw new RuntimeException('Kunci privat tidak valid.');
    }

    /* Sign hash (SHA-256) */
    $ok = openssl_sign($hash, $signature, $privKey, OPENSSL_ALGO_SHA256);
    if (!$ok) {
        throw new RuntimeException('Signing gagal: ' . openssl_error_string());
    }

    return base64_encode($signature);
}

/**
 * Verifikasi signature dokumen.
 * @return bool  true = VALID, false = INVALID
 */
function verifySignature(string $hash, string $signatureB64, string $publicKeyPem): bool {
    $pubKey    = openssl_pkey_get_public($publicKeyPem);
    if (!$pubKey) return false;

    $signature = base64_decode($signatureB64);
    $result    = openssl_verify($hash, $signature, $pubKey, OPENSSL_ALGO_SHA256);

    return $result === 1;   /* 1 = valid, 0 = invalid, -1 = error */
}

/* ─── HELPERS ─── */

/** Format hash panjang jadi versi singkat untuk tampilan */
function shortHash(string $hash, int $len = 12): string {
    return substr($hash, 0, $len) . '...';
}

/** Validasi ekstensi file yang diizinkan */
function isAllowedFile(string $filename): bool {
    $allowed = ['pdf', 'txt', 'docx', 'doc'];
    $ext     = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, $allowed, true);
}

/** Generate nama file unik untuk storage */
function uniqueFilename(string $originalName): string {
    $ext = pathinfo($originalName, PATHINFO_EXTENSION);
    return bin2hex(random_bytes(16)) . '.' . strtolower($ext);
}
