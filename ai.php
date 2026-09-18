<?php
/**
 * PROTOCOLO LACERDA v8.0 // REDATOR AUTOMATICO (IA)
 * Gera assunto + corpo do aviso a partir do projeto.
 * Se nao houver chave de API configurada, usa um template escrito a mao (nunca quebra).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ai_lib.php';
lc_require_admin_json();

header('Content-Type: application/json; charset=utf-8');

$pid = (int)($_REQUEST['projeto_id'] ?? 0);
$projeto = null;
if ($pid > 0) {
    try {
        $st = $pdo->prepare("SELECT * FROM projetos WHERE id = ?");
        $st->execute([$pid]);
        $projeto = $st->fetch();
    } catch (Exception $e) {}
}

$titulo    = $projeto['titulo']    ?? trim($_REQUEST['titulo'] ?? 'Nova memoria');
$descricao = $projeto['descricao'] ?? trim($_REQUEST['descricao'] ?? '');
$tipo      = $projeto['tipo']      ?? trim($_REQUEST['tipo'] ?? 'foto');
$categoria = $projeto['categoria'] ?? '';

$res = lc_ai_copy($titulo, $descricao, $tipo, $categoria);
echo json_encode(['ok' => true] + $res, JSON_UNESCAPED_UNICODE);
exit;
