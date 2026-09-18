<?php
/**
 * PROTOCOLO LACERDA v8.0 // CONEXAO PDO + AUTO-MIGRACAO DE SCHEMA
 * Cria/atualiza sozinho as tabelas necessarias (subscribers, campanhas, etc.)
 * sem apagar nada do que ja existe.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/compat.php';

/* ---------------- CONEXAO ---------------- */
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die('<html><body style="background:#05070a;color:#ff3333;font-family:monospace;padding:60px;text-align:center">'
        . '<h1 style="letter-spacing:5px">[ DB_LINK_FAILED ]</h1>'
        . '<p style="color:#888;font-size:.8rem">Verifica as credenciais no ficheiro config.php</p></body></html>');
}

/* ---------------- HELPERS DE SCHEMA ---------------- */
function lc_table_exists(PDO $pdo, $t) {
    try { $pdo->query("SELECT 1 FROM `$t` LIMIT 1"); return true; } catch (Exception $e) { return false; }
}
function lc_col_exists(PDO $pdo, $t, $c) {
    try {
        $st = $pdo->query("SHOW COLUMNS FROM `$t` LIKE " . $pdo->quote($c));
        return (bool)$st->fetch();
    } catch (Exception $e) { return false; }
}
function lc_add_col(PDO $pdo, $t, $c, $def) {
    if (lc_table_exists($pdo, $t) && !lc_col_exists($pdo, $t, $c)) {
        try { $pdo->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def"); } catch (Exception $e) {}
    }
}

/* ---------------- MIGRACAO (roda 1x, guardada por ficheiro de versao) ---------------- */
function lc_migrate(PDO $pdo) {
    $dirs = [__DIR__ . '/cache', __DIR__ . '/cache/thumbs', __DIR__ . '/uploads'];
    foreach ($dirs as $d) { if (!is_dir($d)) @mkdir($d, 0775, true); }

    $flag = __DIR__ . '/cache/.schema_v8';
    if (is_file($flag)) return;

    $eng = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS projetos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(255) NOT NULL,
            descricao TEXT,
            tipo VARCHAR(20) DEFAULT 'foto',
            url_arquivo VARCHAR(700),
            categoria VARCHAR(120) DEFAULT 'Geral',
            metadata TEXT,
            data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP
        ) $eng");

        $pdo->exec("CREATE TABLE IF NOT EXISTS visitas_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(64),
            user_agent VARCHAR(255) NULL,
            data DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX(ip), INDEX(data)
        ) $eng");

        $pdo->exec("CREATE TABLE IF NOT EXISTS subscribers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL UNIQUE,
            nome VARCHAR(160) NULL,
            token VARCHAR(64) NOT NULL,
            ativo TINYINT(1) DEFAULT 1,
            origem VARCHAR(60) DEFAULT 'site',
            ip VARCHAR(64) NULL,
            data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP,
            ultimo_envio DATETIME NULL,
            INDEX(ativo)
        ) $eng");

        $pdo->exec("CREATE TABLE IF NOT EXISTS campanhas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            projeto_id INT NULL,
            assunto VARCHAR(255),
            corpo TEXT,
            total INT DEFAULT 0,
            enviados INT DEFAULT 0,
            falhas INT DEFAULT 0,
            status VARCHAR(20) DEFAULT 'pendente',
            criado_por VARCHAR(60) DEFAULT 'admin',
            data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP
        ) $eng");

        $pdo->exec("CREATE TABLE IF NOT EXISTS campanha_fila (
            id INT AUTO_INCREMENT PRIMARY KEY,
            campanha_id INT NOT NULL,
            email VARCHAR(190) NOT NULL,
            token VARCHAR(64) NULL,
            status TINYINT(1) DEFAULT 0,
            erro VARCHAR(255) NULL,
            data_envio DATETIME NULL,
            INDEX(campanha_id), INDEX(status)
        ) $eng");
    } catch (Exception $e) {}

    /* Colunas novas em tabelas antigas (nao destrutivo) */
    lc_add_col($pdo, 'projetos',    'capa_url',     "VARCHAR(700) NULL AFTER url_arquivo");
    lc_add_col($pdo, 'projetos',    'categoria',    "VARCHAR(120) DEFAULT 'Geral'");
    lc_add_col($pdo, 'projetos',    'metadata',     "TEXT NULL");
    lc_add_col($pdo, 'projetos',    'likes',        "INT DEFAULT 0");
    lc_add_col($pdo, 'projetos',    'notificado',   "TINYINT(1) DEFAULT 0");
    lc_add_col($pdo, 'projetos',    'data_criacao', "DATETIME DEFAULT CURRENT_TIMESTAMP");
    lc_add_col($pdo, 'visitas_log', 'data',         "DATETIME DEFAULT CURRENT_TIMESTAMP");
    lc_add_col($pdo, 'visitas_log', 'user_agent',   "VARCHAR(255) NULL");
    lc_add_col($pdo, 'subscribers', 'ultimo_envio', "DATETIME NULL");
    lc_add_col($pdo, 'subscribers', 'origem',       "VARCHAR(60) DEFAULT 'site'");

    @file_put_contents($flag, date('c'));
}
lc_migrate($pdo);

/* ---------------- HELPERS GLOBAIS DE MIDIA ---------------- */
function lc_drive_id($url) {
    if (preg_match('#/d/([a-zA-Z0-9_-]{10,})#', $url, $m)) return $m[1];
    if (preg_match('#[?&]id=([a-zA-Z0-9_-]{10,})#', $url, $m)) return $m[1];
    return '';
}
function lc_youtube_id($url) {
    if (preg_match('#(?:youtu\.be/|v/|embed/|shorts/|watch\?v=|&v=)([A-Za-z0-9_-]{6,})#', $url, $m)) return $m[1];
    return '';
}
function lc_ig_code($url) {
    if (preg_match('#instagram\.com/(?:[^/]+/)?(?:p|reel|reels|tv)/([A-Za-z0-9_-]+)#', $url, $m)) return $m[1];
    return '';
}
function lc_tiktok_id($url) {
    if (preg_match('#/video/(\d+)#', $url, $m)) return $m[1];
    return '';
}
function lc_platform($url) {
    $u = strtolower((string)$url);
    if ($u === '' || $u === '#') return 'none';
    if (strpos($u, 'instagram.com') !== false)  return 'instagram';
    if (strpos($u, 'tiktok.com') !== false)     return 'tiktok';
    if (strpos($u, 'youtube.com') !== false || strpos($u, 'youtu.be') !== false) return 'youtube';
    if (strpos($u, 'drive.google.com') !== false || strpos($u, 'docs.google.com') !== false) return 'drive';
    if (strpos($u, 'vimeo.com') !== false)      return 'vimeo';
    if (strpos($u, 'http') !== 0)               return 'local';
    return 'externo';
}
function lc_is_local($url) { return strpos((string)$url, 'http') !== 0; }
function lc_is_video_file($url) { return (bool)preg_match('/\.(mp4|webm|mov|m4v|ogv)(\?.*)?$/i', (string)$url); }

/** URL da capa que a grelha e os emails vao usar (sempre passa pelo cache do thumb.php) */
function lc_thumb_url($url, $capa = '', $absolute = false) {
    $base = $absolute ? rtrim(SITE_URL, '/') . '/' : '';
    $q = 'thumb.php?u=' . urlencode((string)$url);
    if (!empty($capa)) $q .= '&c=' . urlencode($capa);
    return $base . $q;
}
