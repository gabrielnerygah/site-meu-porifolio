<?php
/**
 * PROTOCOLO LACERDA v8.0 // CENTRAL DE TRANSMISSAO (AJAX)
 * Acoes: stats | import | add | del | prepare | run | test | export
 * O envio e feito em lotes (MAIL_BATCH) para nunca estourar o timeout da hospedagem.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';
lc_require_admin_json();

header('Content-Type: application/json; charset=utf-8');
@set_time_limit(120);

$action = $_REQUEST['action'] ?? 'stats';

function j($arr) { echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; }

/* ---------------------------------------------------------------- STATS */
if ($action === 'stats') {
    $a = (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE ativo = 1")->fetchColumn();
    $i = (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE ativo = 0")->fetchColumn();
    j(['ok' => true, 'ativos' => $a, 'inativos' => $i]);
}

/* ------------------------------------------- IMPORTAR EMAILS DO BANCO */
if ($action === 'import') {
    $found = 0; $novos = 0; $tabelas = [];
    $skip = ['subscribers', 'campanha_fila', 'campanhas'];

    try {
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $ins = $pdo->prepare("INSERT IGNORE INTO subscribers (email, nome, token, ativo, origem, ip) VALUES (?,?,?,1,?,NULL)");

        foreach ($tables as $t) {
            if (in_array(strtolower($t), $skip)) continue;
            try { $cols = $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(); } catch (Exception $e) { continue; }

            $alvo = [];
            foreach ($cols as $c) {
                $nome = $c['Field'];
                $tipo = strtolower($c['Type']);
                $ehTexto = (strpos($tipo, 'char') !== false || strpos($tipo, 'text') !== false);
                if (!$ehTexto) continue;
                // prioriza colunas com "mail" no nome; senao varre qualquer coluna de texto
                if (preg_match('/mail/i', $nome)) $alvo[] = ['c' => $nome, 'p' => 1];
                else $alvo[] = ['c' => $nome, 'p' => 0];
            }
            usort($alvo, function ($x, $y) { return $y['p'] <=> $x['p']; });

            foreach ($alvo as $col) {
                $c = $col['c'];
                $limite = $col['p'] ? 20000 : 3000; // varredura leve nas colunas genericas
                try {
                    $q = $pdo->query("SELECT DISTINCT `$c` AS v FROM `$t` WHERE `$c` LIKE '%@%.%' LIMIT $limite");
                } catch (Exception $e) { continue; }

                $achouNaColuna = 0;
                while ($row = $q->fetch()) {
                    $v = trim((string)$row['v']);
                    if ($v === '' || strlen($v) > 190) continue;
                    if (!filter_var($v, FILTER_VALIDATE_EMAIL)) continue;
                    $achouNaColuna++; $found++;
                    $ins->execute([strtolower($v), null, bin2hex(random_bytes(16)), 'import:' . $t]);
                    if ($ins->rowCount() > 0) $novos++;
                }
                if ($achouNaColuna > 0) $tabelas[] = "$t.$c ($achouNaColuna)";
            }
        }
    } catch (Exception $e) {
        j(['ok' => false, 'msg' => 'Erro ao varrer o banco: ' . $e->getMessage()]);
    }

    j(['ok' => true, 'msg' => "VARREDURA CONCLUIDA. $found emails encontrados, $novos novos importados.",
       'found' => $found, 'novos' => $novos, 'origens' => array_slice($tabelas, 0, 25)]);
}

/* ------------------------------------------------- ADICIONAR / REMOVER */
if ($action === 'add') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) j(['ok' => false, 'msg' => 'EMAIL INVALIDO.']);
    $st = $pdo->prepare("INSERT INTO subscribers (email, token, ativo, origem) VALUES (?,?,1,'manual')
                         ON DUPLICATE KEY UPDATE ativo = 1");
    $st->execute([$email, bin2hex(random_bytes(16))]);
    j(['ok' => true, 'msg' => 'INSCRITO REGISTADO.']);
}

if ($action === 'del') {
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM subscribers WHERE id = ?")->execute([$id]);
    j(['ok' => true, 'msg' => 'REMOVIDO.']);
}

if ($action === 'export') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inscritos_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'ativo', 'origem', 'data']);
    $q = $pdo->query("SELECT email, ativo, origem, data_criacao FROM subscribers ORDER BY id DESC");
    while ($r = $q->fetch()) fputcsv($out, [$r['email'], $r['ativo'], $r['origem'], $r['data_criacao']]);
    exit;
}

/* --------------------------------------------------------- PREPARAR */
if ($action === 'prepare') {
    $pid     = (int)($_POST['projeto_id'] ?? 0);
    $assunto = trim($_POST['assunto'] ?? '');
    $corpo   = trim($_POST['corpo'] ?? '');
    if ($assunto === '' || $corpo === '') j(['ok' => false, 'msg' => 'ASSUNTO E MENSAGEM SAO OBRIGATORIOS.']);

    $tot = (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE ativo = 1")->fetchColumn();
    if ($tot === 0) j(['ok' => false, 'msg' => 'NENHUM INSCRITO ATIVO NA LISTA.']);

    $st = $pdo->prepare("INSERT INTO campanhas (projeto_id, assunto, corpo, total, status) VALUES (?,?,?,?,'enviando')");
    $st->execute([$pid ?: null, $assunto, $corpo, $tot]);
    $cid = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO campanha_fila (campanha_id, email, token, status)
                   SELECT ?, email, token, 0 FROM subscribers WHERE ativo = 1")->execute([$cid]);

    if ($pid > 0) { try { $pdo->prepare("UPDATE projetos SET notificado = 1 WHERE id = ?")->execute([$pid]); } catch (Exception $e) {} }

    j(['ok' => true, 'id' => $cid, 'total' => $tot, 'batch' => MAIL_BATCH]);
}

/* ------------------------------------------------------------- ENVIAR */
if ($action === 'run') {
    $cid = (int)($_REQUEST['id'] ?? 0);
    if ($cid <= 0) j(['ok' => false, 'msg' => 'CAMPANHA INVALIDA.']);

    $st = $pdo->prepare("SELECT * FROM campanhas WHERE id = ?");
    $st->execute([$cid]);
    $camp = $st->fetch();
    if (!$camp) j(['ok' => false, 'msg' => 'CAMPANHA NAO ENCONTRADA.']);

    $projeto = null;
    if (!empty($camp['projeto_id'])) {
        $q = $pdo->prepare("SELECT * FROM projetos WHERE id = ?");
        $q->execute([$camp['projeto_id']]);
        $projeto = $q->fetch();
    }

    $q = $pdo->prepare("SELECT * FROM campanha_fila WHERE campanha_id = ? AND status = 0 LIMIT " . (int)MAIL_BATCH);
    $q->execute([$cid]);
    $lote = $q->fetchAll();

    $mailer = new LacerdaMailer();
    $okCount = 0; $errCount = 0; $ultimoErro = '';

    foreach ($lote as $row) {
        $unsub = lc_unsub_url($row['token'] ?: 'x');
        $link  = rtrim(SITE_URL, '/') . '/index.php' . ($projeto ? '?open=' . (int)$projeto['id'] : '');
        $img   = $projeto ? lc_thumb_url($projeto['url_arquivo'], $projeto['capa_url'] ?? '', true) : '';
        $tit   = $projeto['titulo'] ?? $camp['assunto'];

        $html = lc_email_html($tit, $camp['corpo'], $img, $link, $unsub,
                    (($projeto['tipo'] ?? 'foto') === 'video') ? 'NOVO VIDEO' : 'NOVA FOTOGRAFIA');
        $text = lc_email_text($tit, $camp['corpo'], $link, $unsub);

        $ok = false;
        try { $ok = $mailer->send($row['email'], $camp['assunto'], $html, $text, $unsub); } catch (Exception $e) { $ok = false; }

        if ($ok) {
            $okCount++;
            $pdo->prepare("UPDATE campanha_fila SET status = 1, data_envio = NOW() WHERE id = ?")->execute([$row['id']]);
            $pdo->prepare("UPDATE subscribers SET ultimo_envio = NOW() WHERE email = ?")->execute([$row['email']]);
        } else {
            $errCount++;
            $ultimoErro = $mailer->lastError ?: 'falha desconhecida';
            $pdo->prepare("UPDATE campanha_fila SET status = 2, erro = ?, data_envio = NOW() WHERE id = ?")
                ->execute([mb_substr($ultimoErro, 0, 250), $row['id']]);
        }
        if (MAIL_SLEEP > 0) usleep((int)(MAIL_SLEEP * 1000000));
    }
    $mailer->close();

    $pdo->prepare("UPDATE campanhas SET enviados = enviados + ?, falhas = falhas + ? WHERE id = ?")
        ->execute([$okCount, $errCount, $cid]);

    $rest = (int)$pdo->query("SELECT COUNT(*) FROM campanha_fila WHERE campanha_id = $cid AND status = 0")->fetchColumn();
    $env  = (int)$pdo->query("SELECT COUNT(*) FROM campanha_fila WHERE campanha_id = $cid AND status = 1")->fetchColumn();
    $fal  = (int)$pdo->query("SELECT COUNT(*) FROM campanha_fila WHERE campanha_id = $cid AND status = 2")->fetchColumn();

    if ($rest === 0) $pdo->prepare("UPDATE campanhas SET status = 'concluida' WHERE id = ?")->execute([$cid]);

    j(['ok' => true, 'done' => ($rest === 0), 'enviados' => $env, 'falhas' => $fal,
       'restantes' => $rest, 'total' => (int)$camp['total'], 'metodo' => $mailer->method(), 'erro' => $ultimoErro]);
}

/* --------------------------------------------------------------- TESTE */
if ($action === 'test') {
    $email   = strtolower(trim($_POST['email'] ?? ''));
    $assunto = trim($_POST['assunto'] ?? 'Teste de transmissao');
    $corpo   = trim($_POST['corpo'] ?? 'Teste do sistema de avisos do Protocolo Lacerda.');
    $pid     = (int)($_POST['projeto_id'] ?? 0);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) j(['ok' => false, 'msg' => 'EMAIL DE TESTE INVALIDO.']);

    $projeto = null;
    if ($pid > 0) { $q = $pdo->prepare("SELECT * FROM projetos WHERE id = ?"); $q->execute([$pid]); $projeto = $q->fetch(); }

    $link = rtrim(SITE_URL, '/') . '/index.php' . ($projeto ? '?open=' . (int)$projeto['id'] : '');
    $img  = $projeto ? lc_thumb_url($projeto['url_arquivo'], $projeto['capa_url'] ?? '', true) : '';
    $html = lc_email_html($projeto['titulo'] ?? $assunto, $corpo, $img, $link, lc_unsub_url('teste'), 'TESTE DE SINAL');

    $m = new LacerdaMailer();
    $ok = $m->send($email, '[TESTE] ' . $assunto, $html, lc_email_text($assunto, $corpo, $link, ''), '');
    $err = $m->lastError; $m->close();

    j(['ok' => $ok, 'msg' => $ok ? 'EMAIL DE TESTE ENVIADO VIA ' . strtoupper($m->method()) . '.' : 'FALHOU: ' . $err]);
}

j(['ok' => false, 'msg' => 'ACAO DESCONHECIDA.']);
