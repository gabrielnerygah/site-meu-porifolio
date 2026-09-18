<?php
/**
 * PROTOCOLO LACERDA v8.0 // PILOTO AUTOMATICO
 * Procura projetos ainda nao notificados, escreve o aviso (IA ou template) e envia a toda a lista.
 *
 * USO 1 (cron da hospedagem, a cada 30 min):
 *   php /caminho/public_html/cron_notify.php
 * USO 2 (cron por URL / EasyCron):
 *   https://seusite.com/cron_notify.php?key=SUA_CRON_KEY
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/ai_lib.php';

$cli = (php_sapi_name() === 'cli');
if (!$cli) {
    header('Content-Type: text/plain; charset=utf-8');
    if (($_GET['key'] ?? '') !== CRON_KEY) { http_response_code(403); die("ACESSO NEGADO\n"); }
}
@set_time_limit(0);

function lg($s) { echo '[' . date('H:i:s') . '] ' . $s . PHP_EOL; }

lg('PROTOCOLO LACERDA // PILOTO AUTOMATICO');

$novos = $pdo->query("SELECT * FROM projetos
                      WHERE (notificado = 0 OR notificado IS NULL)
                        AND data_criacao >= DATE_SUB(NOW(), INTERVAL 14 DAY)
                      ORDER BY id ASC")->fetchAll();

if (!$novos) { lg('Nada novo para anunciar. Fim.'); exit; }

$totalInscritos = (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE ativo = 1")->fetchColumn();
if ($totalInscritos === 0) { lg('Sem inscritos ativos. A marcar projetos como notificados.');
    foreach ($novos as $p) $pdo->prepare("UPDATE projetos SET notificado = 1 WHERE id = ?")->execute([$p['id']]);
    exit;
}

$mailer = new LacerdaMailer();
lg('Metodo de envio: ' . strtoupper($mailer->method()) . ' // Inscritos ativos: ' . $totalInscritos);

foreach ($novos as $p) {
    lg('--- Projeto #' . $p['id'] . ' :: ' . $p['titulo']);

    $copy = lc_ai_copy($p['titulo'], $p['descricao'], $p['tipo'], $p['categoria'] ?? '');
    lg('Texto gerado por: ' . ($copy['fonte'] ?? 'template'));

    $st = $pdo->prepare("INSERT INTO campanhas (projeto_id, assunto, corpo, total, status, criado_por)
                         VALUES (?,?,?,?,'enviando','cron')");
    $st->execute([$p['id'], $copy['assunto'], $copy['corpo'], $totalInscritos]);
    $cid = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO campanha_fila (campanha_id, email, token, status)
                   SELECT ?, email, token, 0 FROM subscribers WHERE ativo = 1")->execute([$cid]);

    $link = rtrim(SITE_URL, '/') . '/index.php?open=' . (int)$p['id'];
    $img  = lc_thumb_url($p['url_arquivo'], $p['capa_url'] ?? '', true);
    $tag  = ($p['tipo'] === 'video') ? 'NOVO VIDEO' : 'NOVA FOTOGRAFIA';

    $ok = 0; $err = 0;
    $q = $pdo->prepare("SELECT * FROM campanha_fila WHERE campanha_id = ? AND status = 0");
    $q->execute([$cid]);

    foreach ($q->fetchAll() as $row) {
        $unsub = lc_unsub_url($row['token'] ?: 'x');
        $html  = lc_email_html($p['titulo'], $copy['corpo'], $img, $link, $unsub, $tag);
        $text  = lc_email_text($p['titulo'], $copy['corpo'], $link, $unsub);

        $sent = false;
        try { $sent = $mailer->send($row['email'], $copy['assunto'], $html, $text, $unsub); } catch (Exception $e) {}

        if ($sent) {
            $ok++;
            $pdo->prepare("UPDATE campanha_fila SET status = 1, data_envio = NOW() WHERE id = ?")->execute([$row['id']]);
            $pdo->prepare("UPDATE subscribers SET ultimo_envio = NOW() WHERE email = ?")->execute([$row['email']]);
        } else {
            $err++;
            $pdo->prepare("UPDATE campanha_fila SET status = 2, erro = ?, data_envio = NOW() WHERE id = ?")
                ->execute([mb_substr($mailer->lastError ?: 'falha', 0, 250), $row['id']]);
        }
        if (MAIL_SLEEP > 0) usleep((int)(MAIL_SLEEP * 1000000));
    }

    $pdo->prepare("UPDATE campanhas SET enviados = ?, falhas = ?, status = 'concluida' WHERE id = ?")->execute([$ok, $err, $cid]);
    $pdo->prepare("UPDATE projetos SET notificado = 1 WHERE id = ?")->execute([$p['id']]);

    // aquece o cache da capa para o email abrir rapido
    @lc_warm_thumb($p['url_arquivo'], $p['capa_url'] ?? '');

    lg("Enviados: $ok // Falhas: $err");
}

$mailer->close();
lg('FIM.');

function lc_warm_thumb($url, $capa) {
    $u = lc_thumb_url($url, $capa, true);
    if (function_exists('curl_init')) {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_SSL_VERIFYPEER => false]);
        curl_exec($ch); curl_close($ch);
    }
}
