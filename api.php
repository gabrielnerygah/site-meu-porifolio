<?php
/**
 * PROTOCOLO LACERDA v8.0 // API
 * Mantem o teu endpoint antigo (action=save) e acrescenta um feed JSON do portfolio,
 * util para apps, widgets ou para outro site puxar as tuas memorias.
 *
 * Endpoints:
 *   api.php                    -> status
 *   api.php?action=feed        -> lista publica de memorias (com capa ja resolvida)
 *   api.php?action=stats       -> contadores publicos
 *   api.php?action=save        -> guarda JSON em cf_database/project_master.json (requer login admin)
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$action = $_GET['action'] ?? '';

if ($action === 'feed') {
    try {
        $lim = min(100, max(1, (int)($_GET['limit'] ?? 30)));
        $rows = $pdo->query("SELECT id, titulo, descricao, tipo, url_arquivo, capa_url, categoria, metadata, data_criacao
                             FROM projetos ORDER BY data_criacao DESC, id DESC LIMIT $lim")->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id'        => (int)$r['id'],
                'titulo'    => $r['titulo'],
                'descricao' => $r['descricao'],
                'tipo'      => $r['tipo'],
                'categoria' => $r['categoria'],
                'plataforma'=> lc_platform($r['url_arquivo']),
                'url'       => $r['url_arquivo'],
                'capa'      => lc_thumb_url($r['url_arquivo'], $r['capa_url'] ?? '', true),
                'link'      => rtrim(SITE_URL, '/') . '/index.php?open=' . (int)$r['id'],
                'metadata'  => json_decode($r['metadata'] ?? '{}', true),
                'data'      => $r['data_criacao'],
            ];
        }
        echo json_encode(['status' => 'success', 'total' => count($out), 'itens' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Falha ao ler o banco.']);
    }
    exit;
}

if ($action === 'stats') {
    try {
        echo json_encode([
            'status'    => 'success',
            'memorias'  => (int)$pdo->query("SELECT COUNT(*) FROM projetos")->fetchColumn(),
            'visitas'   => (int)$pdo->query("SELECT COUNT(*) FROM visitas_log")->fetchColumn(),
            'inscritos' => (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE ativo = 1")->fetchColumn(),
            'manutencao'=> file_exists(__DIR__ . '/maintenance.lock'),
        ]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Falha ao ler o banco.']);
    }
    exit;
}

if ($action === 'save') {
    if (!lc_is_admin()) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Acesso negado. Faz login no admin.php.']);
        exit;
    }
    $input = file_get_contents('php://input');
    if ($input) {
        if (!is_dir(__DIR__ . '/cf_database')) mkdir(__DIR__ . '/cf_database', 0775, true);
        file_put_contents(__DIR__ . '/cf_database/project_master.json', $input);
        echo json_encode(['status' => 'success', 'message' => 'Project saved via PHP.']);
    } else {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'No data provided.']);
    }
    exit;
}

echo json_encode(['status' => 'ready', 'message' => 'API is running.', 'version' => '8.0',
                  'endpoints' => ['?action=feed', '?action=stats', '?action=save']]);
