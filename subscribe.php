<?php
/**
 * PROTOCOLO LACERDA v8.0 // INSCRICAO NA LISTA DE AVISOS
 * Recebe o email do visitante (AJAX), guarda em `subscribers` e manda email de boas-vindas.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');

function out($ok, $msg, $extra = []) {
    echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 'Metodo invalido.');

$email = strtolower(trim($_POST['email'] ?? ''));
$nome  = trim($_POST['nome'] ?? '');
$hp    = trim($_POST['website'] ?? '');   // honeypot anti-bot

if ($hp !== '') out(true, 'Registado.');  // bot: finge sucesso
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) out(false, 'EMAIL INVALIDO.');

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

try {
    // Anti-flood: max 5 inscricoes por IP por hora
    $st = $pdo->prepare("SELECT COUNT(*) FROM subscribers WHERE ip = ? AND data_criacao > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 5) out(false, 'MUITAS TENTATIVAS. TENTA MAIS TARDE.');

    $st = $pdo->prepare("SELECT id, ativo, token FROM subscribers WHERE email = ?");
    $st->execute([$email]);
    $row = $st->fetch();

    if ($row) {
        if ((int)$row['ativo'] === 1) out(true, 'JA ESTAS NA LISTA. SINAL ATIVO.');
        $pdo->prepare("UPDATE subscribers SET ativo = 1 WHERE id = ?")->execute([$row['id']]);
        out(true, 'SINAL REATIVADO COM SUCESSO.');
    }

    $token = bin2hex(random_bytes(16));
    $st = $pdo->prepare("INSERT INTO subscribers (email, nome, token, ativo, origem, ip) VALUES (?,?,?,1,'site',?)");
    $st->execute([$email, ($nome ?: null), $token, $ip]);

    // Email de boas-vindas (nao bloqueia a resposta se falhar)
    try {
        $m = new LacerdaMailer();
        $html = lc_email_html(
            'Ligacao estabelecida',
            "Bem-vindo ao " . SITE_NAME . ".\n\nA partir de agora recebes um aviso automatico sempre que uma nova memoria (foto ou video) for arquivada no portfolio.\n\nSem spam. Apenas trabalho novo.",
            '',
            rtrim(SITE_URL, '/') . '/index.php',
            lc_unsub_url($token),
            'ACESSO CONCEDIDO'
        );
        $m->send($email, '[' . strtoupper(SITE_NAME) . '] Ligacao estabelecida', $html,
            lc_email_text('Ligacao estabelecida', 'Vais receber aviso de cada nova memoria publicada.', SITE_URL, lc_unsub_url($token)),
            lc_unsub_url($token));
        $m->close();
    } catch (Exception $e) {}

    out(true, 'REGISTADO. VAIS RECEBER OS AVISOS.');

} catch (Exception $e) {
    out(false, 'ERRO NO SISTEMA. TENTA DE NOVO.');
}
