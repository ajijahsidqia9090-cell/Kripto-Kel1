<?php
/* includes/db.php — koneksi database + inisialisasi tabel */

define('DB_HOST', 'localhost');
define('DB_NAME', 'signdoc');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        error_log('DB connection failed: ' . $e->getMessage());
        die('<p style="font-family:sans-serif;color:red;padding:20px">Koneksi database gagal. Cek konfigurasi db.php</p>');
    }

    return $pdo;
}

function initDB(): void {
    $db = getDB();
    $db->exec("
        CREATE TABLE IF NOT EXISTS users (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            nama            VARCHAR(100)  NOT NULL,
            email           VARCHAR(150)  NOT NULL UNIQUE,
            password_hash   VARCHAR(255)  NOT NULL,
            public_key      TEXT          NOT NULL,
            private_key_enc TEXT          NOT NULL,
            created_at      DATETIME      DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS documents (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            user_id     INT          NOT NULL,
            filename    VARCHAR(255) NOT NULL,
            filepath    VARCHAR(500) NOT NULL,
            sha256_hash VARCHAR(64)  NOT NULL,
            created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS signatures (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            document_id   INT          NOT NULL,
            user_id       INT          NOT NULL,
            signature_b64 TEXT         NOT NULL,
            signed_at     DATETIME     DEFAULT CURRENT_TIMESTAMP,
            notes         TEXT         DEFAULT NULL,
            FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id)     REFERENCES users(id)     ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS document_signers (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            document_id INT          NOT NULL,
            user_id     INT          NOT NULL,
            invited_by  INT          NOT NULL,
            invited_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_invite (document_id, user_id),
            FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id)     REFERENCES users(id)     ON DELETE CASCADE,
            FOREIGN KEY (invited_by)  REFERENCES users(id)     ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS notifications (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            user_id     INT          NOT NULL,
            type        VARCHAR(50)  NOT NULL,
            message     TEXT         NOT NULL,
            link        VARCHAR(255) DEFAULT NULL,
            is_read     TINYINT(1)   DEFAULT 0,
            created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}
