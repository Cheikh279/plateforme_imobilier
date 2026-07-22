<?php
/**
 * Connexion PDO a la base de donnees (singleton)
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        die('<div style="font-family:sans-serif;max-width:640px;margin:80px auto;padding:32px;
             border:1px solid #fecaca;background:#fef2f2;border-radius:16px;color:#991b1b">
             <h2 style="margin-top:0">Connexion a la base de donnees impossible</h2>
             <p>Verifiez que <b>MySQL est demarre dans XAMPP</b> puis lancez l\'installation :
             <a href="' . BASE_URL . '/install.php">' . BASE_URL . '/install.php</a></p>
             <pre style="white-space:pre-wrap;color:#7f1d1d">' . htmlspecialchars($e->getMessage()) . '</pre>
             </div>');
    }
    return $pdo;
}
