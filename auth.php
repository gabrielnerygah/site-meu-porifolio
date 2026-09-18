<?php
/** PROTOCOLO LACERDA v8.0 // SESSAO E AUTENTICACAO (server-side) */
require_once __DIR__ . '/config.php';

function lc_session_start() {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        @session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        @session_start();
    }
}

function lc_is_admin() {
    lc_session_start();
    return !empty($_SESSION['lc_auth']);
}

function lc_login($pass) {
    lc_session_start();
    $_SESSION['lc_try'] = (int)($_SESSION['lc_try'] ?? 0);
    if ($_SESSION['lc_try'] >= 8) return false;               // trava forca bruta
    if (hash_equals(ADMIN_PASS, (string)$pass)) {
        session_regenerate_id(true);
        $_SESSION['lc_auth'] = true;
        $_SESSION['lc_try']  = 0;
        $_SESSION['lc_since'] = time();
        return true;
    }
    $_SESSION['lc_try']++;
    usleep(700000);
    return false;
}

function lc_logout() {
    lc_session_start();
    $_SESSION = [];
    @session_destroy();
}

function lc_require_admin_json() {
    if (!lc_is_admin()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'msg' => 'SESSAO EXPIRADA. FAZ LOGIN DE NOVO.']);
        exit;
    }
}
