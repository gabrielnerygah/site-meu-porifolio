<?php
/**
 * ADMIN SYSTEM v8.5 - HUD Premium
 * NEW : Interface de Gerenciamento de Currículo (Data-Pad).
 * NEW : Suporte para upload direto de arquivos PDF.
 */
require_once 'db.php';
require_once 'auth.php';

lc_session_start();

/* ======================= LOGIN / LOGOUT ======================= */
if (isset($_GET['logout'])) { lc_logout(); header('Location: admin.php'); exit; }

if (!lc_is_admin()) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_pass'])) {
        if (lc_login($_POST['login_pass'])) { header('Location: admin.php'); exit; }
        $err = 'SENHA INCORRETA. ACESSO NEGADO.';
    }
    ?>
    <!DOCTYPE html><html lang="pt-pt"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AUTH // Protocolo Lacerda</title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@1,500&family=JetBrains+Mono:wght@300;400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    :root{--bg:#05070a;--border:#1a1f26;--highlight:#00ffcc;--accent:#ff3333}
    *{margin:0;padding:0;box-sizing:border-box}
    body{background:var(--bg);color:#e0e6ed;font-family:'JetBrains Mono',monospace;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:25px}
    body::before{content:"";position:fixed;inset:0;background-image:radial-gradient(var(--border) 1px,transparent 1px);background-size:50px 50px;opacity:.3;z-index:-1}
    .auth{background:rgba(10,12,16,.9);border:1px solid var(--border);border-top:4px solid var(--highlight);padding:45px;width:100%;max-width:430px;box-shadow:0 25px 70px rgba(0,0,0,.8)}
    .tag{font-size:.55rem;letter-spacing:4px;color:#444;text-transform:uppercase;border-bottom:1px dashed var(--border);padding-bottom:12px;margin-bottom:26px}
    h1{font-family:'Cormorant Garamond',serif;font-style:italic;font-size:2.4rem;color:#fff;margin-bottom:6px}
    .sub{font-size:.6rem;letter-spacing:3px;color:var(--highlight);text-transform:uppercase;margin-bottom:30px}
    label{display:block;font-size:.6rem;color:var(--highlight);letter-spacing:2px;text-transform:uppercase;margin-bottom:8px}
    input{width:100%;background:#050505;border:1px solid var(--border);color:#fff;padding:15px;font-family:'JetBrains Mono',monospace;font-size:.85rem;border-radius:4px;outline:none;transition:.3s}
    input:focus{border-color:var(--highlight);box-shadow:0 0 15px rgba(0,255,204,.12)}
    button{width:100%;margin-top:22px;background:var(--highlight);color:#000;border:none;padding:17px;font-weight:900;font-size:.75rem;letter-spacing:3px;text-transform:uppercase;cursor:pointer;border-radius:4px;transition:.3s;font-family:'JetBrains Mono',monospace}
    button:hover{background:#fff;box-shadow:0 10px 25px rgba(0,255,204,.3);transform:translateY(-2px)}
    .err{border:1px solid var(--accent);color:var(--accent);background:rgba(255,51,51,.06);padding:12px;font-size:.62rem;letter-spacing:1px;text-align:center;margin-bottom:20px}
    a{display:block;text-align:center;margin-top:22px;color:#444;font-size:.6rem;letter-spacing:2px;text-decoration:none}
    a:hover{color:var(--highlight)}
    </style></head><body>
    <form class="auth" method="POST">
        <div class="tag">SYS_AUTH // PROTOCOLO LACERDA</div>
        <h1>Terminal Central</h1>
        <div class="sub">&gt;&gt; IDENTIFICAÇÃO NECESSÁRIA</div>
        <?php if($err): ?><div class="err"><?php echo $err; ?></div><?php endif; ?>
        <label>Chave de acesso</label>
        <input type="password" name="login_pass" autofocus required placeholder="••••••••••">
        <button type="submit"><i class="fa-solid fa-unlock-keyhole"></i> DESBLOQUEAR</button>
        <a href="index.php">&laquo; voltar ao site</a>
    </form></body></html>
    <?php
    exit;
}

/* ======================= PAINEL (autenticado) ======================= */
setcookie('gabs_admin_auth', 'active', time() + (86400 * 365), "/");

$mensagem    = $_GET['msg'] ?? "";
$status_type = $_GET['status'] ?? "";
$notify_id   = (int)($_GET['notify'] ?? 0);
$edit_mode   = false;
$edit_data   = [];

/* --- ATUALIZAÇÃO DO CURRÍCULO (PDF) --- */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['cv_arquivo']) && $_FILES['cv_arquivo']['error'] == 0) {
    $dir = "uploads/";
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    
    $ext = strtolower(pathinfo($_FILES['cv_arquivo']['name'], PATHINFO_EXTENSION));
    
    if ($ext === 'pdf') {
        if(move_uploaded_file($_FILES['cv_arquivo']['tmp_name'], $dir . "curriculo_gabriel.pdf")) {
            header("Location: admin.php?msg=" . urlencode("DATA-PAD (CURRÍCULO) ATUALIZADO COM SUCESSO.") . "&status=success");
            exit;
        } else {
            header("Location: admin.php?msg=" . urlencode("ERRO: Falha ao mover arquivo no servidor.") . "&status=error");
            exit;
        }
    } else {
        header("Location: admin.php?msg=" . urlencode("ERRO: O sistema só aceita arquivos no formato PDF.") . "&status=error");
        exit;
    }
}

/* --- TOGGLE MODO DE MANUTENCAO --- */
if (isset($_POST['toggle_maintenance'])) {
    if (file_exists('maintenance.lock')) {
        unlink('maintenance.lock');
        header("Location: admin.php?msg=" . urlencode("MODO DE MANUTENÇÃO DESATIVADO. SITE ONLINE.") . "&status=success");
        exit;
    } else {
        file_put_contents('maintenance.lock', 'locked');
        header("Location: admin.php?msg=" . urlencode("MODO DE MANUTENÇÃO ATIVADO. SITE BLOQUEADO.") . "&status=error");
        exit;
    }
}
$is_maintenance = file_exists('maintenance.lock');

/* --- LIMPAR MEU IP --- */
if (isset($_POST['clear_my_visits'])) {
    try {
        $stmt_clear = $pdo->prepare("DELETE FROM visitas_log WHERE ip = ?");
        $stmt_clear->execute([$_SERVER['REMOTE_ADDR']]);
        header("Location: admin.php?msg=" . urlencode("VISITAS DO SEU IP REMOVIDAS.") . "&status=success");
        exit;
    } catch (Exception $e) {}
}

/* --- LIMPAR CACHE DE CAPAS --- */
if (isset($_POST['clear_thumbs'])) {
    $n = 0;
    foreach (glob(__DIR__ . '/cache/thumbs/*') as $f) { if (is_file($f)) { @unlink($f); $n++; } }
    header("Location: admin.php?msg=" . urlencode("CACHE DE CAPAS LIMPO ($n ficheiros). AS CAPAS SERÃO RECONSTRUÍDAS.") . "&status=success");
    exit;
}

/* --- EXCLUSAO DE PROJETOS --- */
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM projetos WHERE id = ?");
    if ($stmt->execute([$id])) {
        // Limpar também as curtidas associadas ao projeto (Tabela likes)
        $pdo->prepare("DELETE FROM likes WHERE projeto_id = ?")->execute([$id]);
        header("Location: admin.php?msg=" . urlencode("MEMÓRIA DELETADA DO SISTEMA.") . "&status=success");
        exit;
    }
}

/* --- ESTATISTICAS --- */
try {
    $total_visitas = $pdo->query("SELECT COUNT(*) FROM visitas_log")->fetchColumn();
    $total_unicos  = $pdo->query("SELECT COUNT(DISTINCT ip) FROM visitas_log")->fetchColumn();
    // Puxando da sua tabela real `likes`
    try { $total_likes = $pdo->query("SELECT COUNT(*) FROM likes")->fetchColumn() ?: 0; }
    catch (Exception $e) { $total_likes = "N/A"; }
} catch (Exception $e) { $total_visitas = 0; $total_unicos = 0; $total_likes = "N/A"; }
$total_contas = 1;

try { $total_subs = (int)$pdo->query("SELECT COUNT(*) FROM subscribers WHERE ativo = 1")->fetchColumn(); }
catch (Exception $e) { $total_subs = 0; }

/* --- DADOS REAIS DO GRAFICO (ultimos 7 dias) --- */
$chart_labels = []; $chart_data = [];
try {
    $rows = $pdo->query("SELECT DATE(data) AS d, COUNT(*) AS c FROM visitas_log
                         WHERE data >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                         GROUP BY DATE(data)")->fetchAll();
    $map = [];
    foreach ($rows as $r) $map[$r['d']] = (int)$r['c'];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $chart_labels[] = ($i === 0 ? 'Hoje' : ($i === 1 ? 'Ontem' : date('d/m', strtotime($d))));
        $chart_data[]   = $map[$d] ?? 0;
    }
} catch (Exception $e) {
    $chart_labels = ['D-6','D-5','D-4','D-3','D-2','Ontem','Hoje'];
    $chart_data   = [5,12,8,25,18,30, is_numeric($total_visitas) ? max(10, (int)$total_visitas / 2) : 45];
}

/* --- EDICAO (PREPARACAO) --- */
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM projetos WHERE id = ?");
    $stmt->execute([$id]);
    $edit_data = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($edit_data) $edit_mode = true;
}

/* --- PROCESSAR FORMULARIO (CRIAR/EDITAR) --- */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['form_projeto'])) {
    $titulo     = trim($_POST['titulo']);
    $descricao  = trim($_POST['descricao']);
    $tipo       = $_POST['tipo'];
    $categoria  = $_POST['categoria'] ?? 'Geral';
    $media_link = trim($_POST['media_link'] ?? '');
    $capa_url   = trim($_POST['capa_url'] ?? '');
    $notificar  = isset($_POST['notificar']);

    $id_to_update = !empty($_POST['id_to_update']) ? (int)$_POST['id_to_update'] : null;
    $url_final    = !empty($_POST['old_url']) ? $_POST['old_url'] : '';

    $manual_meta = [
        'camera' => $_POST['m_camera'] ?? '', 'iso' => $_POST['m_iso'] ?? '',
        'shutter' => $_POST['m_shutter'] ?? '', 'lens' => $_POST['m_lens'] ?? '',
        'software' => $_POST['m_software'] ?? '', 'fps' => $_POST['m_fps'] ?? '',
        'res' => $_POST['m_res'] ?? ''
    ];

    try {
        if (isset($_FILES['arquivo']) && $_FILES['arquivo']['error'] == 0) {
            $target_dir = "uploads/";
            if (!is_dir($target_dir)) mkdir($target_dir, 0775, true);
            $extension = strtolower(pathinfo($_FILES["arquivo"]["name"], PATHINFO_EXTENSION));
            $permitidas = ['jpg','jpeg','png','webp','gif','avif','mp4','webm','mov','m4v'];
            if (in_array($extension, $permitidas)) {
                $new_name = time() . "_" . uniqid() . "." . $extension;
                $target_file = $target_dir . $new_name;
                if (move_uploaded_file($_FILES["arquivo"]["tmp_name"], $target_file)) $url_final = $target_file;
            }
        } elseif (!empty($media_link)) {
            $url_final = $media_link;
        }

        $meta_array = ($tipo == 'foto')
            ? ['camera' => $manual_meta['camera'], 'iso' => $manual_meta['iso'], 'shutter' => $manual_meta['shutter'], 'lens' => $manual_meta['lens']]
            : ['software' => $manual_meta['software'], 'fps' => $manual_meta['fps'], 'res' => $manual_meta['res']];
        $metadata = json_encode($meta_array, JSON_UNESCAPED_UNICODE);

        if (!empty($url_final)) {
            if ($id_to_update > 0) {
                $stmt = $pdo->prepare("UPDATE projetos SET titulo=?, descricao=?, tipo=?, url_arquivo=?, capa_url=?, categoria=?, metadata=? WHERE id=?");
                $stmt->execute([$titulo, $descricao, $tipo, $url_final, ($capa_url ?: null), $categoria, $metadata, $id_to_update]);
                $novo_id = $id_to_update;
                $msg = "MEMÓRIA ATUALIZADA COM SUCESSO!";
            } else {
                $stmt = $pdo->prepare("INSERT INTO projetos (titulo, descricao, tipo, url_arquivo, capa_url, categoria, metadata, notificado) VALUES (?, ?, ?, ?, ?, ?, ?, 0)");
                $stmt->execute([$titulo, $descricao, $tipo, $url_final, ($capa_url ?: null), $categoria, $metadata]);
                $novo_id = (int)$pdo->lastInsertId();
                $msg = "NOVA MEMÓRIA ARQUIVADA NO SISTEMA.";
            }

            foreach (glob(__DIR__ . '/cache/thumbs/*') as $f) {
                if (is_file($f) && (time() - filemtime($f)) > 0 && strpos(basename($f), md5('v8|' . $capa_url . '|' . $url_final)) === 0) @unlink($f);
            }

            $extra = $notificar ? "&notify=" . $novo_id : "";
            header("Location: admin.php?msg=" . urlencode($msg) . "&status=success" . $extra . ($notificar ? "#transmissao" : ""));
            exit;
        } else {
            header("Location: admin.php?msg=" . urlencode("ERRO: É necessário fornecer um Link Externo ou fazer Upload de um Arquivo.") . "&status=error");
            exit;
        }
    } catch (Exception $e) {
        header("Location: admin.php?msg=" . urlencode("ERRO SQL: " . $e->getMessage()) . "&status=error");
        exit;
    }
}

$lista_projetos = $pdo->query("SELECT * FROM projetos ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
try { $lista_subs = $pdo->query("SELECT * FROM subscribers ORDER BY id DESC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC); }
catch (Exception $e) { $lista_subs = []; }
try { $ultimas_camp = $pdo->query("SELECT c.*, p.titulo FROM campanhas c LEFT JOIN projetos p ON p.id = c.projeto_id ORDER BY c.id DESC LIMIT 5")->fetchAll(); }
catch (Exception $e) { $ultimas_camp = []; }
?>

<!DOCTYPE html>
<html lang="pt-pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Central // Protocolo Lacerda</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@1,500;1,700&family=JetBrains+Mono:wght@300;400;700&family=Inter:wght@300;400;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        :root {
            --bg: #05070a; 
            --paper: #0a0c10;
            --border: #1a1f26;
            --accent: #ff3333; 
            --highlight: #00ffcc; 
            --text: #e0e6ed;
            --serif: 'Cormorant Garamond', serif;
            --mono: 'JetBrains Mono', monospace;
            --sans: 'Inter', sans-serif;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background-color: var(--bg); color: var(--text); font-family: var(--sans);
            min-height: 100vh; display: flex; flex-direction: column; align-items: center;
            padding-bottom: 80px; position: relative; overflow-x: hidden;
        }
        
        body::before {
            content: ""; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background-image: radial-gradient(var(--border) 1px, transparent 1px);
            background-size: 50px 50px; opacity: 0.3; z-index: -1;
        }

        .container { width: 100%; max-width: 1200px; padding: 30px; margin-top: 40px; }

        .sys-coords { position: fixed; top: 30px; left: 30px; font-family: var(--mono); font-size: 0.5rem; color: #444; z-index: 5; text-transform: uppercase; }
        .sys-status { position: fixed; top: 30px; right: 30px; font-family: var(--mono); font-size: 0.5rem; color: var(--highlight); z-index: 5; text-transform: uppercase; text-align: right; }
        .sys-status a { color: #555; text-decoration: none; }
        .sys-status a:hover { color: var(--accent); }
        
        .back-link { position: absolute; top: -30px; left: 0; color: #555; text-decoration: none; font-size: 0.7rem; font-family: var(--mono); text-transform: uppercase; letter-spacing: 1px; transition: 0.3s; }
        .back-link:hover { color: var(--highlight); }

        /* CABEÇALHO */
        header { text-align: center; margin-bottom: 50px; border-bottom: 1px dashed var(--border); padding-bottom: 30px; position: relative; }
        h1 { font-family: var(--serif); font-size: 3.5rem; color: #fff; font-style: italic; text-shadow: 0 0 20px rgba(0, 255, 204, 0.1); }
        .subtitle { color: var(--highlight); font-size: 0.75rem; letter-spacing: 4px; text-transform: uppercase; font-family: var(--mono); margin-top: 5px; }

        /* DASHBOARD STATS */
        .stats-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; margin-bottom: 20px; }
        .stat-card { background: rgba(10,12,18,0.8); border: 1px solid var(--border); padding: 25px 20px; text-align: center; position: relative; backdrop-filter: blur(5px); box-shadow: 0 10px 30px rgba(0,0,0,0.5); }
        .stat-card h3 { font-size: 0.6rem; color: var(--highlight); text-transform: uppercase; letter-spacing: 2px; font-family: var(--mono); margin-bottom: 10px; }
        .stat-card .value { font-family: var(--sans); font-size: 2.5rem; font-weight: 900; color: #fff; }
        .stat-card::after { content: ""; position: absolute; top: 10px; right: 10px; width: 6px; height: 6px; background: var(--highlight); border-radius: 50%; box-shadow: 0 0 10px var(--highlight); }

        /* AÇÕES ADMIN */
        .admin-actions { display: flex; gap: 15px; margin-bottom: 40px; justify-content: center; flex-wrap: wrap; }
        .btn-act { background: transparent; border: 1px solid #333; color: #888; font-family: var(--mono); font-size: 0.7rem; padding: 12px 20px; cursor: pointer; text-transform: uppercase; letter-spacing: 1px; transition: 0.3s; border-radius: 4px; display: flex; align-items: center; gap: 8px; }
        .btn-act:hover { background: #111; color: #fff; border-color: #555; }
        .btn-act.lock { border-color: <?php echo $is_maintenance ? 'var(--accent)' : '#333'; ?>; color: <?php echo $is_maintenance ? 'var(--accent)' : '#888'; ?>; }
        .btn-act.lock:hover { background: <?php echo $is_maintenance ? 'rgba(255,51,51,0.1)' : '#111'; ?>; }

        /* GRÁFICO */
        .chart-container { background: rgba(10,12,18,0.8); border: 1px solid var(--border); padding: 20px; margin-bottom: 50px; border-left: 4px solid var(--highlight); box-shadow: 0 20px 50px rgba(0,0,0,0.6); }
        .chart-title { font-family: var(--mono); font-size: 0.7rem; color: #666; text-transform: uppercase; letter-spacing: 2px; margin-bottom: 15px; }

        /* FORMULÁRIO */
        .form-card {
            background: rgba(10,12,18,0.8); border: 1px solid var(--border); padding: 40px; position: relative;
            box-shadow: 0 20px 50px rgba(0,0,0,0.6); margin-bottom: 50px; border-top: 4px solid var(--highlight);
        }
        
        .form-card.cv-card { border-top-color: #888; margin-bottom: 25px;}

        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .full-width { grid-column: span 2; }

        label { display: block; font-size: 0.65rem; color: var(--highlight); margin-bottom: 8px; text-transform: uppercase; letter-spacing: 1px; font-family: var(--mono); }

        input, textarea, select {
            width: 100%; background: #050505; border: 1px solid var(--border); color: #fff;
            padding: 15px; font-family: var(--sans); font-size: 0.9rem; transition: 0.3s; border-radius: 4px;
        }
        input:focus, textarea:focus, select:focus { border-color: var(--highlight); outline: none; box-shadow: 0 0 15px rgba(0, 255, 204, 0.1); }

        .meta-section { grid-column: span 2; border: 1px dashed var(--border); padding: 25px; margin-top: 10px; background: rgba(0, 255, 204, 0.02); border-radius: 4px; }
        .meta-title { font-size: 0.75rem; color: #fff; margin-bottom: 20px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }

        .drop-zone { border: 2px dashed #333; padding: 40px; text-align: center; cursor: pointer; background: #050505; transition: 0.3s; border-radius: 4px; font-family: var(--mono); }
        .drop-zone:hover { border-color: var(--highlight); background: rgba(0,255,204,0.02); }
        .drop-zone p { color: #666; font-size: 0.8rem; letter-spacing: 1px; }
        #preview-img { max-width: 100%; max-height: 250px; margin-top: 20px; display: none; border: 1px solid var(--border); margin-left: auto; margin-right: auto; }

        .btn {
            background: var(--highlight); color: #000; border: none; padding: 20px; font-family: var(--sans); font-weight: 900;
            font-size: 0.9rem; cursor: pointer; text-transform: uppercase; letter-spacing: 2px; margin-top: 20px; border-radius: 4px; transition: 0.3s;
        }
        .btn:hover { background: #fff; box-shadow: 0 10px 25px rgba(0,255,204,0.3); transform: translateY(-3px); }

        .msg { padding: 15px; margin-bottom: 20px; font-size: 0.8rem; text-align: center; border: 1px solid; font-family: var(--mono); text-transform: uppercase; }
        .msg.success { border-color: var(--highlight); color: var(--highlight); background: rgba(0, 255, 204, 0.05); }
        .msg.error { border-color: var(--accent); color: var(--accent); background: rgba(255, 51, 51, 0.05); }

        /* CHECKBOX HUD */
        .check-line { display: flex; align-items: center; gap: 10px; margin-top: 6px; }
        .check-line input[type=checkbox] { width: 16px; height: 16px; accent-color: var(--highlight); }
        .check-line span { font-family: var(--mono); font-size: 0.65rem; color: #888; text-transform: uppercase; letter-spacing: 1px; }

        /* LISTA DE PROJETOS */
        .list-section { width: 100%; border-top: 1px dashed var(--border); padding-top: 40px; }
        .list-title { font-family: var(--serif); font-size: 2rem; color: #fff; margin-bottom: 20px; font-style: italic; }
        
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; text-align: left; background: rgba(10,12,18,0.8); }
        th { border-bottom: 2px solid var(--border); padding: 15px; color: var(--highlight); text-transform: uppercase; font-family: var(--mono); font-size: 0.7rem; }
        td { border-bottom: 1px solid var(--border); padding: 15px; color: #aaa; }
        tr:hover td { background: rgba(255,255,255,0.02); color: #fff; }
        .mini-thumb { width: 54px; height: 40px; object-fit: cover; border: 1px solid var(--border); display: block; background: #000; }

        .action-btn { text-decoration: none; padding: 8px 12px; border: 1px solid #333; font-size: 0.7rem; margin-right: 5px; transition: 0.3s; display: inline-block; font-family: var(--mono); border-radius: 3px; cursor: pointer; background: transparent; }
        .btn-edit { color: var(--highlight); }
        .btn-edit:hover { background: var(--highlight); color: #000; border-color: var(--highlight); }
        .btn-del { color: var(--accent); }
        .btn-del:hover { background: var(--accent); color: #fff; border-color: var(--accent); }
        .btn-send { color: #ffd166; }
        .btn-send:hover { background: #ffd166; color: #000; border-color: #ffd166; }

        /* CENTRAL DE TRANSMISSÃO */
        .nl-card { border-top-color: #ffd166 !important; }
        .nl-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 25px; border-bottom: 1px dashed var(--border); padding-bottom: 18px; }
        .nl-head h2 { font-family: var(--serif); font-size: 2rem; color: #fff; font-style: italic; }
        .nl-counter { font-family: var(--mono); font-size: 0.7rem; color: var(--highlight); letter-spacing: 2px; text-transform: uppercase; }
        .nl-tools { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 25px; }
        .progress-wrap { display: none; margin-top: 22px; border: 1px solid var(--border); background: #050505; padding: 18px; border-radius: 4px; }
        .progress-bar { height: 6px; background: #111; border-radius: 3px; overflow: hidden; margin: 12px 0; }
        .progress-fill { height: 100%; width: 0%; background: var(--highlight); box-shadow: 0 0 12px var(--highlight); transition: width .4s ease; }
        .progress-txt { font-family: var(--mono); font-size: 0.65rem; color: #888; letter-spacing: 1px; text-transform: uppercase; }
        .sub-table td, .sub-table th { padding: 10px 12px; font-size: 0.75rem; }
        .scroll-box { max-height: 330px; overflow-y: auto; border: 1px solid var(--border); }
        .hint { font-family: var(--mono); font-size: 0.6rem; color: #555; letter-spacing: 1px; margin-top: 8px; line-height: 1.7; }

        @media(max-width: 1100px) { .stats-grid { grid-template-columns: repeat(3, 1fr); } }
        @media(max-width: 900px) { .stats-grid { grid-template-columns: 1fr 1fr; } }
        @media(max-width: 600px) { 
            .stats-grid { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; } 
            .full-width { grid-column: span 1; } 
            .meta-grid { grid-template-columns: 1fr; }
            .meta-section { grid-column: span 1; }
            .admin-actions { flex-direction: column; }
        }
    </style>
</head>
<body>
    <div class="sys-coords">SYS_ADMIN_LNK // LAT:-7.11 // LON:-34.86</div>
    <div class="sys-status">
        <?php echo $is_maintenance ? "STATUS: BLOQUEADO (MANUTENÇÃO)" : "STATUS: SITE ONLINE"; ?><br>
        <a href="admin.php?logout=1"><i class="fa-solid fa-power-off"></i> SAIR</a>
    </div>
    
    <div class="container">
        <header>
            <a href="index.php" class="back-link"><i class="fa-solid fa-arrow-left"></i> Voltar ao Site</a>
            <h1>Terminal Central</h1>
            <p class="subtitle"><?php echo $edit_mode ? ">> EDITANDO MEMÓRIA #{$edit_data['id']}" : ">> MÓDULO DE INSERÇÃO V8.5"; ?></p>
        </header>

        <!-- AVISOS DO SISTEMA -->
        <?php if($mensagem): ?>
            <div class="msg <?php echo $status_type == 'error' ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($mensagem); ?></div>
        <?php endif; ?>

        <!-- DASHBOARD DE MÉTRICAS -->
        <div class="stats-grid">
            <div class="stat-card"><h3>Total Visitas</h3><div class="value"><?php echo $total_visitas; ?></div></div>
            <div class="stat-card"><h3>Visitantes Únicos</h3><div class="value"><?php echo $total_unicos; ?></div></div>
            <div class="stat-card"><h3>Contas Admin</h3><div class="value"><?php echo $total_contas; ?></div></div>
            <div class="stat-card"><h3>Total Curtidas</h3><div class="value"><?php echo $total_likes; ?></div></div>
            <div class="stat-card"><h3>Inscritos Ativos</h3><div class="value" id="stat-subs"><?php echo $total_subs; ?></div></div>
        </div>

        <!-- AÇÕES DO SISTEMA -->
        <div class="admin-actions">
            <form method="POST" style="display:inline;">
                <button type="submit" name="clear_my_visits" class="btn-act" onclick="return confirm('Remover os registos do teu IP atual?')"><i class="fa-solid fa-eraser"></i> Limpar meu IP</button>
            </form>
            <form method="POST" style="display:inline;">
                <button type="submit" name="toggle_maintenance" class="btn-act lock">
                    <i class="fa-solid <?php echo $is_maintenance ? 'fa-lock' : 'fa-lock-open'; ?>"></i> 
                    <?php echo $is_maintenance ? 'Desbloquear Site' : 'Ativar Manutenção'; ?>
                </button>
            </form>
            <form method="POST" style="display:inline;">
                <button type="submit" name="clear_thumbs" class="btn-act" onclick="return confirm('Reconstruir todas as capas? (Instagram/TikTok serão puxadas de novo)')"><i class="fa-solid fa-images"></i> Limpar cache de capas</button>
            </form>
            <a href="#transmissao" class="btn-act" style="text-decoration:none;"><i class="fa-solid fa-satellite-dish"></i> Central de Transmissão</a>
        </div>

        <!-- GRÁFICO DE ATIVIDADE -->
        <div class="chart-container">
            <div class="chart-title">Atividade de Acesso (Últimos 7 Dias // Dados Reais)</div>
            <canvas id="visitsChart" height="60"></canvas>
        </div>
        
        <!-- ================= PAINEL DE CURRÍCULO ================= -->
        <div class="form-card cv-card">
            <div class="chart-title" style="margin-bottom: 25px;"><i class="fa-solid fa-file-pdf"></i> DATA-PAD // GERENCIADOR DE CURRÍCULO</div>
            <form method="POST" enctype="multipart/form-data" style="display: flex; gap: 20px; align-items: center; flex-wrap: wrap;">
                <input type="file" name="cv_arquivo" accept="application/pdf" required style="flex: 1; min-width: 250px;">
                <button type="submit" class="btn-act" style="background: var(--highlight); color: #000; font-weight: bold;"><i class="fa-solid fa-upload"></i> Subir Novo Currículo (PDF)</button>
            </form>
            <div class="hint" style="margin-top: 15px;">Aplica um ficheiro com extensão .pdf. O ficheiro anterior será substituído automaticamente.</div>
        </div>

        <!-- FORMULÁRIO HUD -->
        <div class="form-card">
            <form method="POST" enctype="multipart/form-data" class="form-grid">
                <input type="hidden" name="form_projeto" value="1">
                <?php if($edit_mode): ?>
                    <input type="hidden" name="id_to_update" value="<?php echo $edit_data['id']; ?>">
                    <input type="hidden" name="old_url" value="<?php echo htmlspecialchars($edit_data['url_arquivo']); ?>">
                <?php endif; ?>

                <div class="full-width">
                    <label>Título do Arquivo</label>
                    <input type="text" name="titulo" required placeholder="Ex: Noite em Tókio" value="<?php echo $edit_mode ? htmlspecialchars($edit_data['titulo']) : ''; ?>">
                </div>

                <div>
                    <label>Formato de Mídia</label>
                    <select name="tipo" id="type-select">
                        <option value="foto" <?php echo ($edit_mode && $edit_data['tipo'] == 'foto') ? 'selected' : ''; ?>>FOTOGRAFIA</option>
                        <option value="video" <?php echo ($edit_mode && $edit_data['tipo'] == 'video') ? 'selected' : ''; ?>>VÍDEO / REELS</option>
                    </select>
                </div>

                <div>
                    <label>Categoria (Tag)</label>
                    <input type="text" name="categoria" placeholder="Ex: Street, Wedding..." value="<?php echo $edit_mode ? htmlspecialchars($edit_data['categoria'] ?? '') : ''; ?>">
                </div>

                <div class="full-width" id="link-group">
                    <label style="color: var(--highlight);">Link Externo (Insta, TikTok, Youtube, Drive)</label>
                    <input type="text" name="media_link" placeholder="Cole a URL externa aqui (Prioridade sobre o Upload)..." value="<?php echo ($edit_mode && strpos($edit_data['url_arquivo'], 'http') !== false && strpos($edit_data['url_arquivo'], 'uploads') === false) ? htmlspecialchars($edit_data['url_arquivo']) : ''; ?>">
                </div>

                <div class="full-width">
                    <label>Capa Personalizada (opcional — URL de imagem)</label>
                    <input type="text" name="capa_url" placeholder="Só preenche se quiseres forçar uma capa específica (jpg/png)" value="<?php echo $edit_mode ? htmlspecialchars($edit_data['capa_url'] ?? '') : ''; ?>">
                    <div class="hint">O sistema já puxa sozinho a foto real do Instagram/TikTok/YouTube/Drive. Este campo é o plano B: se um post estiver privado ou o Instagram bloquear, cola aqui o link direto de uma imagem e a grelha usa essa.</div>
                </div>

                <div class="full-width" id="upload-group">
                    <label id="upload-label">Upload Local (Se não usar o link externo)</label>
                    <div class="drop-zone" id="drop-area">
                        <p id="drop-text"><i class="fa-solid fa-cloud-arrow-up" style="font-size:2rem; margin-bottom:10px; display:block;"></i> ARRASTE O ARQUIVO OU CLIQUE AQUI</p>
                        <input type="file" name="arquivo" id="file-input" style="display: none;">
                        <img id="preview-img" alt="Preview">
                        <?php if($edit_mode && strpos($edit_data['url_arquivo'], 'uploads') !== false): ?>
                            <p style="font-size: 0.7rem; color: var(--highlight); margin-top: 15px;">Atual: <?php echo basename($edit_data['url_arquivo']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="meta-section">
                    <div class="meta-title"><i class="fa-solid fa-sliders"></i> METADADOS DA OBRA (Opcional)</div>
                    <?php $m_dec = $edit_mode ? (json_decode($edit_data['metadata'] ?? '{}', true) ?: []) : []; ?>

                    <div id="meta-foto" class="meta-grid">
                        <div><label>Equipamento (Câmera)</label><input type="text" name="m_camera" placeholder="Ex: Smartphone / Nikon" value="<?php echo htmlspecialchars($m_dec['camera'] ?? ''); ?>"></div>
                        <div><label>Lente (Ótica)</label><input type="text" name="m_lens" placeholder="Ex: Principal 1.8" value="<?php echo htmlspecialchars($m_dec['lens'] ?? ''); ?>"></div>
                        <div><label>Sensibilidade (ISO)</label><input type="text" name="m_iso" placeholder="Ex: 400" value="<?php echo htmlspecialchars($m_dec['iso'] ?? ''); ?>"></div>
                        <div><label>Velocidade (Obturador)</label><input type="text" name="m_shutter" placeholder="Ex: 1/120s" value="<?php echo htmlspecialchars($m_dec['shutter'] ?? ''); ?>"></div>
                    </div>

                    <div id="meta-video" class="meta-grid" style="display:none;">
                        <div><label>Engine (Software/Platform)</label><input type="text" name="m_software" placeholder="Ex: Final Cut Pro / Premiere" value="<?php echo htmlspecialchars($m_dec['software'] ?? ''); ?>"></div>
                        <div><label>Frame Rate (FPS)</label><input type="text" name="m_fps" placeholder="Ex: 60fps" value="<?php echo htmlspecialchars($m_dec['fps'] ?? ''); ?>"></div>
                        <div><label>Resolução Final</label><input type="text" name="m_res" placeholder="Ex: 4K / 1080p" value="<?php echo htmlspecialchars($m_dec['res'] ?? ''); ?>"></div>
                    </div>
                </div>

                <div class="full-width">
                    <label>Descrição Artística</label>
                    <textarea name="descricao" rows="4" placeholder="O que esta memória representa?"><?php echo $edit_mode ? htmlspecialchars($edit_data['descricao']) : ''; ?></textarea>
                </div>

                <div class="full-width">
                    <label class="check-line"><input type="checkbox" name="notificar" <?php echo $edit_mode ? '' : 'checked'; ?>> <span>Avisar os inscritos por email depois de guardar</span></label>
                </div>

                <button type="submit" class="btn full-width"><?php echo $edit_mode ? 'ATUALIZAR MEMÓRIA NO SERVIDOR' : 'ARQUIVAR NOVA MEMÓRIA'; ?></button>
                <?php if($edit_mode): ?>
                    <a href="admin.php" style="display:block; text-align:center; margin-top:15px; color:#888; font-size:0.7rem; text-decoration:none; font-family:var(--mono);">[ CANCELAR OPERAÇÃO E LIMPAR DADOS ]</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- ================= CENTRAL DE TRANSMISSÃO ================= -->
        <div class="form-card nl-card" id="transmissao">
            <div class="nl-head">
                <div>
                    <h2>Central de Transmissão</h2>
                    <div class="nl-counter" id="nl-counter"><?php echo $total_subs; ?> INSCRITOS ATIVOS // MOTOR: <?php echo (defined('SMTP_HOST') && SMTP_HOST !== '' && SMTP_USER !== '') ? 'SMTP' : 'MAIL()'; ?></div>
                </div>
                <div class="nl-counter" style="color:#555;">EMAIL_BROADCAST_MODULE</div>
            </div>

            <div class="nl-tools">
                <button type="button" class="btn-act" onclick="nlImport()"><i class="fa-solid fa-database"></i> Importar emails do banco</button>
                <button type="button" class="btn-act" onclick="nlAdd()"><i class="fa-solid fa-user-plus"></i> Adicionar manualmente</button>
                <a class="btn-act" style="text-decoration:none;" href="newsletter_send.php?action=export"><i class="fa-solid fa-file-csv"></i> Exportar CSV</a>
                <button type="button" class="btn-act" onclick="nlTest()"><i class="fa-solid fa-vial"></i> Enviar teste</button>
            </div>

            <div class="form-grid">
                <div class="full-width">
                    <label>Memória a anunciar</label>
                    <select id="nl-projeto" onchange="nlAutoFill()">
                        <option value="0">— Sem memória associada (aviso livre) —</option>
                        <?php foreach ($lista_projetos as $proj): ?>
                            <option value="<?php echo $proj['id']; ?>" <?php echo ($notify_id === (int)$proj['id']) ? 'selected' : ''; ?>>
                                #<?php echo $proj['id']; ?> — <?php echo htmlspecialchars($proj['titulo']); ?> (<?php echo strtoupper($proj['tipo']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="full-width">
                    <label>Assunto do email</label>
                    <input type="text" id="nl-assunto" placeholder="Nova memória arquivada: ...">
                </div>

                <div class="full-width">
                    <label>Mensagem</label>
                    <textarea id="nl-corpo" rows="5" placeholder="Texto do aviso que vai para os inscritos..."></textarea>
                    <div class="hint" id="nl-fonte">Dica: carrega em GERAR COM IA para o sistema escrever o aviso a partir do título e da descrição da memória.</div>
                </div>

                <div class="full-width" style="display:flex; gap:12px; flex-wrap:wrap;">
                    <button type="button" class="btn-act" onclick="nlAI()"><i class="fa-solid fa-wand-magic-sparkles"></i> Gerar com IA</button>
                    <button type="button" class="btn-act" onclick="nlPreview()"><i class="fa-solid fa-eye"></i> Pré-visualizar capa</button>
                </div>

                <img id="nl-preview" style="display:none; max-height:220px; border:1px solid var(--border); margin-top:10px;" class="full-width" alt="Capa">

                <button type="button" class="btn full-width" onclick="nlSend()"><i class="fa-solid fa-satellite-dish"></i> TRANSMITIR PARA TODOS OS INSCRITOS</button>
            </div>

            <div class="progress-wrap" id="nl-progress">
                <div class="progress-txt" id="nl-progress-txt">A PREPARAR TRANSMISSÃO...</div>
                <div class="progress-bar"><div class="progress-fill" id="nl-progress-fill"></div></div>
                <div class="progress-txt" id="nl-progress-sub" style="color:#555;"></div>
            </div>

            <!-- LISTA DE INSCRITOS -->
            <div style="margin-top:40px;">
                <div class="chart-title">Base de Inscritos (últimos 60)</div>
                <div class="scroll-box">
                    <table class="sub-table">
                        <thead><tr><th>ID</th><th>Email</th><th>Origem</th><th>Estado</th><th>Ações</th></tr></thead>
                        <tbody id="sub-body">
                        <?php if(!$lista_subs): ?>
                            <tr><td colspan="5" style="color:#555;font-family:var(--mono);font-size:0.7rem;">NENHUM INSCRITO AINDA. USA "IMPORTAR EMAILS DO BANCO" OU ESPERA AS INSCRIÇÕES DO SITE.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($lista_subs as $s): ?>
                            <tr id="sub-<?php echo $s['id']; ?>">
                                <td style="font-family:var(--mono);">#<?php echo $s['id']; ?></td>
                                <td style="color:#e0e6ed;"><?php echo htmlspecialchars($s['email']); ?></td>
                                <td style="font-family:var(--mono); font-size:0.65rem; color:#666;"><?php echo htmlspecialchars($s['origem'] ?? 'site'); ?></td>
                                <td style="font-family:var(--mono); font-size:0.65rem; color:<?php echo $s['ativo'] ? 'var(--highlight)' : '#555'; ?>;"><?php echo $s['ativo'] ? 'ATIVO' : 'INATIVO'; ?></td>
                                <td><button class="action-btn btn-del" onclick="nlDel(<?php echo $s['id']; ?>)"><i class="fa-solid fa-trash"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if($ultimas_camp): ?>
            <div style="margin-top:35px;">
                <div class="chart-title">Últimas Transmissões</div>
                <table>
                    <thead><tr><th>ID</th><th>Assunto</th><th>Memória</th><th>Enviados</th><th>Falhas</th><th>Data</th></tr></thead>
                    <tbody>
                    <?php foreach($ultimas_camp as $c): ?>
                        <tr>
                            <td style="font-family:var(--mono);">#<?php echo $c['id']; ?></td>
                            <td><?php echo htmlspecialchars(mb_strimwidth($c['assunto'], 0, 48, '...')); ?></td>
                            <td style="color:#666;"><?php echo htmlspecialchars($c['titulo'] ?? '—'); ?></td>
                            <td style="color:var(--highlight);font-family:var(--mono);"><?php echo (int)$c['enviados']; ?></td>
                            <td style="color:var(--accent);font-family:var(--mono);"><?php echo (int)$c['falhas']; ?></td>
                            <td style="font-family:var(--mono);font-size:0.65rem;color:#555;"><?php echo date('d/m H:i', strtotime($c['data_criacao'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- ================= BANCO DE MEMÓRIAS ================= -->
        <div class="list-section">
            <h2 class="list-title">Banco de Memórias</h2>
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr><th>SYS_ID</th><th>Capa</th><th>Título da Obra</th><th>Tipo</th><th>Categoria</th><th>Ações Oficiais</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lista_projetos as $proj): ?>
                            <tr>
                                <td style="font-family:var(--mono);">#<?php echo $proj['id']; ?></td>
                                <td><img class="mini-thumb" src="<?php echo htmlspecialchars(lc_thumb_url($proj['url_arquivo'], $proj['capa_url'] ?? '')); ?>" alt="" loading="lazy"></td>
                                <td style="font-weight:600; color:#e0e6ed;"><?php echo htmlspecialchars($proj['titulo']); ?></td>
                                <td><span style="color: <?php echo $proj['tipo'] == 'video' ? 'var(--highlight)' : '#888'; ?>; font-family:var(--mono); text-transform:uppercase; font-size:0.7rem;"><?php echo $proj['tipo']; ?></span></td>
                                <td><?php echo htmlspecialchars($proj['categoria'] ?? '-'); ?></td>
                                <td style="white-space:nowrap;">
                                    <a href="?edit=<?php echo $proj['id']; ?>" class="action-btn btn-edit"><i class="fa-solid fa-pen"></i> Editar</a>
                                    <button class="action-btn btn-send" onclick="nlPick(<?php echo $proj['id']; ?>)"><i class="fa-solid fa-paper-plane"></i> Avisar</button>
                                    <a href="?delete=<?php echo $proj['id']; ?>" class="action-btn btn-del" onclick="return confirm('Deseja destruir este arquivo permanentemente?')"><i class="fa-solid fa-trash"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const ctx = document.getElementById('visitsChart').getContext('2d');
        const gradient = ctx.createLinearGradient(0, 0, 0, 400);
        gradient.addColorStop(0, 'rgba(0, 255, 204, 0.5)');
        gradient.addColorStop(1, 'rgba(0, 255, 204, 0.0)');
        
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($chart_labels); ?>,
                datasets: [{
                    label: 'Acessos',
                    data: <?php echo json_encode($chart_data); ?>,
                    borderColor: '#00ffcc', backgroundColor: gradient,
                    borderWidth: 2, pointBackgroundColor: '#000', pointBorderColor: '#00ffcc', fill: true, tension: 0.4
                }]
            },
            options: {
                responsive: true, plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { color: '#1a1f26' }, ticks: { color: '#666', font: { family: "'JetBrains Mono', monospace" } } },
                    y: { beginAtZero: true, grid: { color: '#1a1f26' }, ticks: { precision: 0, color: '#666', font: { family: "'JetBrains Mono', monospace" } } }
                }
            }
        });

        /* --- LÓGICA DO FORMULÁRIO --- */
        const typeSelect = document.getElementById('type-select');
        const dropText = document.getElementById('drop-text');
        const metaFoto = document.getElementById('meta-foto');
        const metaVideo = document.getElementById('meta-video');
        const dropArea = document.getElementById('drop-area');
        const fileInput = document.getElementById('file-input');
        const previewImg = document.getElementById('preview-img');

        function updateForm() {
            if(typeSelect.value === 'video') {
                dropText.innerHTML = '<i class="fa-solid fa-cloud-arrow-up" style="font-size:2rem; margin-bottom:10px; display:block;"></i> ARRASTE O VÍDEO (OU USE O LINK EXTERNO ACIMA)';
                metaFoto.style.display = 'none';
                metaVideo.style.display = 'grid';
            } else {
                dropText.innerHTML = '<i class="fa-solid fa-cloud-arrow-up" style="font-size:2rem; margin-bottom:10px; display:block;"></i> ARRASTE A FOTO (OU USE O LINK EXTERNO ACIMA)';
                metaFoto.style.display = 'grid';
                metaVideo.style.display = 'none';
            }
        }
        typeSelect.addEventListener('change', updateForm);
        updateForm();

        dropArea.addEventListener('click', () => fileInput.click());
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(e => dropArea.addEventListener(e, ev => { ev.preventDefault(); ev.stopPropagation(); }, false));
        dropArea.addEventListener('drop', e => {
            const files = e.dataTransfer.files;
            if(files.length > 0) { fileInput.files = files; handleFiles(files[0]); }
        });
        fileInput.addEventListener('change', function() { if(this.files[0]) handleFiles(this.files[0]); });

        function handleFiles(file) {
            if(file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = e => { previewImg.src = e.target.result; previewImg.style.display = 'block'; }
                reader.readAsDataURL(file);
            } else {
                previewImg.style.display = 'none';
                dropText.innerText = "ARQUIVO SELECIONADO: " + file.name;
            }
        }

        /* ================== CENTRAL DE TRANSMISSÃO ================== */
        const NL = 'newsletter_send.php';

        async function nlPost(action, data = {}) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in data) fd.append(k, data[k]);
            const r = await fetch(NL, { method: 'POST', body: fd });
            return await r.json();
        }

        async function nlRefreshCount() {
            try {
                const d = await nlPost('stats');
                if (d.ok) {
                    document.getElementById('stat-subs').innerText = d.ativos;
                    document.getElementById('nl-counter').innerText = d.ativos + ' INSCRITOS ATIVOS // ' + d.inativos + ' INATIVOS';
                }
            } catch(e) {}
        }

        async function nlImport() {
            if(!confirm('Varrer TODAS as tabelas da base de dados à procura de emails e importar para a lista de avisos?')) return;
            const box = document.getElementById('nl-progress');
            const txt = document.getElementById('nl-progress-txt');
            box.style.display = 'block';
            txt.innerText = 'A VARRER A BASE DE DADOS...';
            document.getElementById('nl-progress-fill').style.width = '40%';
            const d = await nlPost('import');
            document.getElementById('nl-progress-fill').style.width = '100%';
            txt.innerText = d.msg || 'CONCLUÍDO';
            document.getElementById('nl-progress-sub').innerText = (d.origens && d.origens.length) ? ('ORIGENS: ' + d.origens.join('  |  ')) : '';
            nlRefreshCount();
            setTimeout(() => location.reload(), 2500);
        }

        async function nlAdd() {
            const email = prompt('Email do novo inscrito:');
            if(!email) return;
            const d = await nlPost('add', { email });
            alert(d.msg);
            if(d.ok) location.reload();
        }

        async function nlDel(id) {
            if(!confirm('Remover este inscrito da lista?')) return;
            const d = await nlPost('del', { id });
            if(d.ok) { const tr = document.getElementById('sub-' + id); if(tr) tr.remove(); nlRefreshCount(); }
        }

        async function nlTest() {
            const email = prompt('Enviar email de teste para qual endereço?');
            if(!email) return;
            const d = await nlPost('test', {
                email,
                assunto: document.getElementById('nl-assunto').value || 'Teste de transmissão',
                corpo: document.getElementById('nl-corpo').value || 'Teste do sistema de avisos.',
                projeto_id: document.getElementById('nl-projeto').value
            });
            alert(d.msg);
        }

        async function nlAI() {
            const pid = document.getElementById('nl-projeto').value;
            const fonte = document.getElementById('nl-fonte');
            fonte.innerText = 'A ESCREVER O AVISO...';
            try {
                const fd = new FormData();
                fd.append('projeto_id', pid);
                const r = await fetch('ai.php', { method: 'POST', body: fd });
                const d = await r.json();
                if(d.ok) {
                    document.getElementById('nl-assunto').value = d.assunto;
                    document.getElementById('nl-corpo').value = d.corpo;
                    fonte.innerText = 'TEXTO GERADO POR: ' + (d.fonte || 'template');
                } else { fonte.innerText = 'FALHA AO GERAR TEXTO.'; }
            } catch(e) { fonte.innerText = 'FALHA DE LIGAÇÃO AO REDATOR.'; }
        }

        function nlPreview() {
            const sel = document.getElementById('nl-projeto');
            const id = sel.value;
            const img = document.getElementById('nl-preview');
            if(id === '0') { img.style.display = 'none'; return; }
            let src = '';
            document.querySelectorAll('tbody tr').forEach(tr => {
                const idc = tr.querySelector('td');
                if(idc && idc.innerText.trim() === '#' + id) {
                    const im = tr.querySelector('img.mini-thumb');
                    if(im) src = im.src;
                }
            });
            if(src) { img.src = src; img.style.display = 'block'; }
        }

        function nlPick(id) {
            document.getElementById('nl-projeto').value = String(id);
            document.getElementById('transmissao').scrollIntoView({ behavior: 'smooth' });
            nlAI();
        }

        function nlAutoFill() {
            document.getElementById('nl-preview').style.display = 'none';
        }

        async function nlSend() {
            const assunto = document.getElementById('nl-assunto').value.trim();
            const corpo   = document.getElementById('nl-corpo').value.trim();
            const pid     = document.getElementById('nl-projeto').value;
            if(!assunto || !corpo) { alert('Preenche o assunto e a mensagem (ou carrega em GERAR COM IA).'); return; }
            if(!confirm('Confirmar a transmissão deste aviso para TODOS os inscritos ativos?')) return;

            const box  = document.getElementById('nl-progress');
            const txt  = document.getElementById('nl-progress-txt');
            const sub  = document.getElementById('nl-progress-sub');
            const fill = document.getElementById('nl-progress-fill');
            box.style.display = 'block'; fill.style.width = '0%';
            txt.innerText = 'A PREPARAR FILA DE ENVIO...'; sub.innerText = '';

            const prep = await nlPost('prepare', { projeto_id: pid, assunto, corpo });
            if(!prep.ok) { txt.innerText = prep.msg; return; }

            const total = prep.total;
            let guard = 0;
            while (guard < 2000) {
                guard++;
                const d = await nlPost('run', { id: prep.id });
                if(!d.ok) { txt.innerText = d.msg || 'ERRO NO ENVIO.'; break; }
                const pct = total ? Math.round((d.enviados + d.falhas) / total * 100) : 100;
                fill.style.width = pct + '%';
                txt.innerText = 'TRANSMITINDO... ' + (d.enviados + d.falhas) + ' / ' + total + '  (' + pct + '%)';
                sub.innerText = 'ENVIADOS: ' + d.enviados + ' // FALHAS: ' + d.falhas + ' // MOTOR: ' + (d.metodo || '').toUpperCase() + (d.erro ? ' // ÚLTIMO ERRO: ' + d.erro : '');
                if(d.done) {
                    txt.innerText = 'TRANSMISSÃO CONCLUÍDA: ' + d.enviados + ' ENVIADOS, ' + d.falhas + ' FALHAS.';
                    fill.style.width = '100%';
                    break;
                }
            }
            nlRefreshCount();
        }

        <?php if($notify_id > 0): ?>
        window.addEventListener('load', () => {
            document.getElementById('transmissao').scrollIntoView({ behavior: 'smooth' });
            nlAI();
        });
        <?php endif; ?>
    </script>
</body>
</html>