<?php
/**
 * PORTFÓLIO DE GABRIEL - Versão 9.0 (HUD + LIKES NA POLAROID + DYNAMIC AUTH)
 */

if (file_exists(__DIR__ . '/maintenance.lock')) {
    die('
    <html lang="pt">
    <head><title>Sistema em Manutenção</title><meta name="viewport" content="width=device-width, initial-scale=1.0"><style>body{background:#05070a;color:#00ffcc;font-family:"Courier New",monospace;display:flex;justify-content:center;align-items:center;height:100vh;margin:0;text-align:center;flex-direction:column;}</style></head>
    <body>
        <h1 style="font-size:2rem;letter-spacing:5px;">[ STATUS_LOCKED ]</h1>
        <p style="color:#888;max-width:400px;font-size:0.8rem;">O Portfólio de Gabriel está a passar por uma atualização de dados no momento. Por favor, volte mais tarde.</p>
    </body>
    </html>');
}

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('gabs_sys');
    @session_start();
}

// API de Ações AJAX (Autenticação, Curtidas, Newsletter)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api_action'])) {
    header('Content-Type: application/json');
    $action = $_POST['api_action'];

    try {
        if ($action === 'auth') {
            $email = trim($_POST['email'] ?? '');
            $senha = trim($_POST['senha'] ?? '');
            $nome  = trim($_POST['nome'] ?? '');

            if (!$email || !$senha) { echo json_encode(['ok' => false, 'msg' => 'Dados incompletos.']); exit; }

            $stmt = $pdo->prepare("SELECT * FROM visitantes WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                if (password_verify($senha, $user['senha'])) {
                    $token = bin2hex(random_bytes(32));
                    $pdo->prepare("UPDATE visitantes SET token = ? WHERE id = ?")->execute([$token, $user['id']]);
                    setcookie('sys_guest_token', $token, time() + (86400 * 365), "/"); 
                    echo json_encode(['ok' => true, 'msg' => 'ACESSO CONCEDIDO.', 'nome' => $user['nome']]);
                } else {
                    echo json_encode(['ok' => false, 'msg' => 'SENHA INCORRETA.']);
                }
            } else {
                if (!$nome) { echo json_encode(['ok' => false, 'msg' => 'PREENCHA O NOME PARA CRIAR SUA CONTA.']); exit; }
                
                $hash = password_hash($senha, PASSWORD_DEFAULT);
                $token = bin2hex(random_bytes(32));
                $stmt = $pdo->prepare("INSERT INTO visitantes (nome, email, senha, token) VALUES (?, ?, ?, ?)");
                if ($stmt->execute([$nome, $email, $hash, $token])) {
                    setcookie('sys_guest_token', $token, time() + (86400 * 365), "/");
                    echo json_encode(['ok' => true, 'msg' => 'CONTA CRIADA E SESSÃO ATIVADA.', 'nome' => $nome]);
                } else {
                    echo json_encode(['ok' => false, 'msg' => 'FALHA NO REGISTO.']);
                }
            }
            exit;
        }

        if ($action === 'get_likes') {
            $projeto_id = (int)($_POST['projeto_id'] ?? 0);
            $token = $_COOKIE['sys_guest_token'] ?? '';
            $liked_by_me = false;
            
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM likes WHERE projeto_id = ?");
            $stmt->execute([$projeto_id]);
            $total_likes = $stmt->fetchColumn() ?: 0;

            if ($token) {
                $stmt = $pdo->prepare("SELECT id FROM visitantes WHERE token = ?");
                $stmt->execute([$token]);
                $user_id = $stmt->fetchColumn();
                
                if ($user_id) {
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM likes WHERE projeto_id = ? AND visitante_id = ?");
                    $stmt->execute([$projeto_id, $user_id]);
                    if ($stmt->fetchColumn() > 0) $liked_by_me = true;
                }
            }
            echo json_encode(['ok' => true, 'likes' => $total_likes, 'liked' => $liked_by_me]);
            exit;
        }

        if ($action === 'get_all_likes') {
            $token = $_COOKIE['sys_guest_token'] ?? '';
            $user_id = 0;
            if ($token) {
                $stmt = $pdo->prepare("SELECT id FROM visitantes WHERE token = ?");
                $stmt->execute([$token]);
                $user_id = $stmt->fetchColumn() ?: 0;
            }
            
            $counts = [];
            $stmt = $pdo->query("SELECT projeto_id, COUNT(*) as total FROM likes GROUP BY projeto_id");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $counts[$row['projeto_id']] = (int)$row['total'];
            }

            $user_likes = [];
            if ($user_id > 0) {
                $stmt = $pdo->prepare("SELECT projeto_id FROM likes WHERE visitante_id = ?");
                $stmt->execute([$user_id]);
                $user_likes = $stmt->fetchAll(PDO::FETCH_COLUMN);
            }

            echo json_encode(['ok' => true, 'counts' => $counts, 'user_likes' => $user_likes]);
            exit;
        }

        if ($action === 'toggle_like') {
            $projeto_id = (int)($_POST['projeto_id'] ?? 0);
            $token = $_COOKIE['sys_guest_token'] ?? '';
            if (!$token) { echo json_encode(['ok' => false, 'req_auth' => true]); exit; }

            $stmt = $pdo->prepare("SELECT id FROM visitantes WHERE token = ?");
            $stmt->execute([$token]);
            $user_id = $stmt->fetchColumn();

            if (!$user_id) { echo json_encode(['ok' => false, 'req_auth' => true]); exit; }

            $stmt = $pdo->prepare("SELECT id FROM likes WHERE projeto_id = ? AND visitante_id = ?");
            $stmt->execute([$projeto_id, $user_id]);
            $like = $stmt->fetch();

            if ($like) {
                $pdo->prepare("DELETE FROM likes WHERE id = ?")->execute([$like['id']]);
                echo json_encode(['ok' => true, 'liked' => false]);
            } else {
                $pdo->prepare("INSERT INTO likes (visitante_id, projeto_id) VALUES (?, ?)")->execute([$user_id, $projeto_id]);
                echo json_encode(['ok' => true, 'liked' => true]);
            }
            exit;
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => 'ERRO CRÍTICO NO SISTEMA: ' . $e->getMessage()]);
        exit;
    }
}

try {
    if (!isset($_COOKIE['gabs_admin_auth'])) {
        $stmt_log = $pdo->prepare("INSERT INTO visitas_log (ip, user_agent) VALUES (?, ?)");
        $stmt_log->execute([$_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250)]);
    }
} catch (Exception $e) {}

try {
    $stmt = $pdo->query("SELECT * FROM projetos ORDER BY data_criacao DESC, id DESC");
    $projetos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $projetos = []; }

if (empty($projetos)) {
    $projetos = [[
        'id' => 0, 'titulo' => 'System Online', 'descricao' => 'Conexão estabelecida. Sistema a aguardar os primeiros dados visuais.',
        'tipo' => 'video', 'url_arquivo' => '#', 'capa_url' => '', 'categoria' => 'Geral',
        'metadata' => json_encode(['software' => 'Final Cut Pro']), 'data_criacao' => date('Y-m-d H:i:s')
    ]];
}

$data_limite = date('Y-m-d H:i:s', strtotime('-5 days'));
$open_id     = isset($_GET['open']) ? (int)$_GET['open'] : 0;

$is_guest_logged = false;
$guest_name = '';
if (isset($_COOKIE['sys_guest_token'])) {
    try {
        $stmt = $pdo->prepare("SELECT nome FROM visitantes WHERE token = ?");
        $stmt->execute([$_COOKIE['sys_guest_token']]);
        if ($guest_name = $stmt->fetchColumn()) $is_guest_logged = true;
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portfólio de Gabriel | Vídeo, Tecnologia & Arte</title>

    <link rel="icon" href="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI2NCIgaGVpZ2h0PSI2NCIgdmlld0JveD0iMCAwIDI0IDI0IiBmaWxsPSJub25lIiBzdHJva2U9IiNmZmZmZmYiIHN0cm9rZS13aWR0aD0iMS41IiBzdHJva2UtbGluZWNhcD0icm91bmQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiPjxwYXRoIGQ9Ik0yMyAxOWEyIDIgMCAwIDEtMiAySDNhMiAyIDAgMCAxLTItMlY4YTIgMiAwIDAgMSAyLTJoNGwyLTNoNmwyIDNoNGEyIDIgMCAwIDEgMiAyeiIvPjxjaXJjbGUgY3g9IjEyIiBjeT0iMTMiIHI9IjQiLz48L3N2Zz4=" type="image/svg+xml">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@1,500;1,700&family=JetBrains+Mono:wght@300;400;700&family=Courier+Prime:wght@400;700&family=Six+Caps&family=Inter:wght@300;400;600;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --bg: #05070a; 
            --paper: #111;
            --polaroid-bg: #fdfdfd;
            --border: #1a1f26;
            --accent: #ff3333;
            --highlight: #00ffcc;
            --text: #e0e6ed;
            --serif: 'Cormorant Garamond', serif;
            --mono: 'JetBrains Mono', monospace;
            --typewriter: 'Courier Prime', monospace;
            --headline: 'Six Caps', sans-serif;
            --sans: 'Inter', sans-serif;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background-color: var(--bg); color: var(--text); font-family: var(--sans); overflow-x: hidden; position: relative; }
        
        body::after {
            content: ""; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: linear-gradient(rgba(18, 16, 16, 0) 50%, rgba(0, 0, 0, 0.05) 50%);
            background-size: 100% 4px; z-index: 10000; pointer-events: none; opacity: 0.15;
        }

        body::before {
            content: ""; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background-image: radial-gradient(var(--border) 1px, transparent 1px);
            background-size: 50px 50px; opacity: 0.2; z-index: -1;
        }

        /* --- HUD DE DADOS --- */
        .sys-coords { position: fixed; top: 30px; left: 30px; font-family: var(--mono); font-size: 0.45rem; color: #333; z-index: 5; pointer-events: none; text-transform: uppercase; }
        .sys-status { position: fixed; top: 30px; right: 30px; font-family: var(--mono); font-size: 0.45rem; color: #333; z-index: 5; text-align: right; pointer-events: none; text-transform: uppercase; }
        #auth-tag { color: var(--highlight); margin-top: 5px; font-weight: bold; }

        /* --- COOKIE HUD --- */
        #cookie-hud {
            position: fixed; bottom: -100px; left: 50%; transform: translateX(-50%); z-index: 25000;
            background: rgba(10, 12, 16, 0.95); border: 1px solid var(--border); border-top: 3px solid var(--highlight);
            padding: 20px 30px; display: flex; align-items: center; gap: 20px; box-shadow: 0 -10px 40px rgba(0,0,0,0.8);
            border-radius: 4px 4px 0 0; transition: bottom 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            width: 90%; max-width: 800px; flex-wrap: wrap; justify-content: center; backdrop-filter: blur(10px);
        }
        #cookie-hud.show { bottom: 0; }
        .cookie-text { font-family: var(--mono); font-size: 0.7rem; color: #aaa; flex: 1; min-width: 250px; }
        .cookie-text i { color: var(--highlight); margin-right: 8px; font-size: 1rem; }
        .btn-cookie { background: transparent; border: 1px solid #333; color: #888; padding: 10px 20px; font-family: var(--mono); font-size: 0.7rem; cursor: pointer; transition: 0.3s; text-transform: uppercase; letter-spacing: 2px; border-radius: 3px; }
        .btn-cookie:hover { background: #111; color: #fff; border-color: #555; }
        .btn-cookie.primary { background: var(--highlight); color: #000; border-color: var(--highlight); font-weight: 700; }
        .btn-cookie.primary:hover { background: #fff; border-color: #fff; box-shadow: 0 0 15px rgba(0,255,204,0.4); }

        /* --- NOTIFICAÇÃO CUSTOMIZADA (SEM ALERT) --- */
        #custom-toast {
            position: fixed; top: 30px; left: 50%; transform: translateX(-50%) translateY(-100px);
            background: #111; border: 1px solid var(--highlight); color: #fff; padding: 12px 25px;
            font-family: var(--mono); font-size: 0.75rem; z-index: 40000; transition: transform 0.4s ease;
            box-shadow: 0 10px 30px rgba(0,255,204,0.3); border-radius: 4px; text-align: center;
        }
        #custom-toast.show { transform: translateX(-50%) translateY(0); }

        /* --- BOTÃO APOIO --- */
        .coffee-pill {
            position: fixed; bottom: 30px; left: 30px; z-index: 10000;
            background: var(--highlight); color: #000; padding: 12px 25px; border-radius: 50px;
            text-decoration: none; display: flex; align-items: center; gap: 10px;
            box-shadow: 0 0 15px rgba(0, 255, 204, 0.2);
            transition: 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275); cursor: pointer;
        }
        .coffee-pill i { color: #000; transition: 0.4s; }
        .coffee-pill span { font-weight: 700; font-size: 0.7rem; letter-spacing: 1px; text-transform: uppercase; }
        .coffee-pill:hover { transform: scale(1.05) translateY(-5px); box-shadow: 0 5px 25px rgba(0, 255, 204, 0.5); }

        /* --- MODAIS --- */
        .lacerda-modal { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.95); z-index: 30000; display: none; align-items: center; justify-content: center; backdrop-filter: blur(15px); padding: 20px; }
        .modal-box { 
            background: linear-gradient(135deg, #0b0b0b 0%, #111 100%); border: 1px solid #1a1f26; padding: 40px; 
            max-width: 500px; width: 100%; position: relative; border-top: 4px solid var(--highlight); 
            overflow-y: auto; max-height: 95vh; 
            box-shadow: 0 0 50px rgba(0,255,204,0.1), inset 0 0 20px rgba(0,0,0,0.8); border-radius: 4px; 
        }
        .modal-box::after { content: ""; position: absolute; top: 0; left: 0; width: 100%; height: 100%; background-image: radial-gradient(rgba(0, 255, 204, 0.05) 1px, transparent 1px); background-size: 20px 20px; pointer-events: none; z-index: 0; }
        .modal-box > * { position: relative; z-index: 1; }
        .modal-hud-decor { font-family: var(--mono); font-size: 0.55rem; color: #444; letter-spacing: 2px; margin-bottom: 20px; text-transform: uppercase; border-bottom: 1px dashed #222; padding-bottom: 10px; }
        .close-btn { position: absolute; top: 15px; right: 20px; color: #555; font-size: 2.2rem; cursor: pointer; opacity: 0.8; transition: 0.3s; z-index: 10; font-family: var(--sans); }
        .close-btn:hover { color: var(--highlight); transform: rotate(90deg); }
        
        .modal-box h2 { font-family: var(--sans); font-size: 1.8rem; font-weight: 900; color: #fff; margin-bottom: 10px; display: flex; align-items: center; letter-spacing: -0.5px; }
        .modal-box p { font-size: 0.85rem; line-height: 1.6; color: #aaa; margin-bottom: 25px; }

        /* AUTH MODAL */
        .auth-input { width: 100%; background: #050505; border: 1px solid var(--border); color: #fff; padding: 15px; font-family: var(--mono); font-size: 0.85rem; border-radius: 4px; outline: none; margin-bottom: 15px; transition: 0.3s; }
        .auth-input:focus { border-color: var(--highlight); box-shadow: 0 0 15px rgba(0, 255, 204, 0.15); }
        .auth-label { display: block; font-size: 0.65rem; color: var(--highlight); text-transform: uppercase; margin-bottom: 8px; letter-spacing: 1px; opacity: 0.8; font-family: var(--mono); }
        #auth-error { display:none; background: rgba(255,51,51,0.1); color: var(--accent); border: 1px solid var(--accent); padding: 10px; font-family: var(--mono); font-size: 0.7rem; margin-bottom: 15px; text-align: center; }

        /* PIX MODAL */
        .support-input-group label { display: block; font-size: 0.65rem; color: var(--highlight); text-transform: uppercase; margin-bottom: 8px; letter-spacing: 1px; opacity: 0.8; font-family: var(--mono); }
        .input-wrapper { display: flex; align-items: center; background: #050505; border: 1px solid #222; border-radius: 4px; transition: 0.3s; margin-bottom: 20px; position: relative; overflow: hidden; }
        .input-wrapper:focus-within { border-color: var(--highlight); box-shadow: 0 0 15px rgba(0, 255, 204, 0.15); }
        .input-wrapper::before { content: ''; position: absolute; left: 0; top: 0; height: 100%; width: 4px; background: var(--highlight); }
        .currency-symbol { padding: 15px 10px 15px 20px; color: #666; font-family: var(--mono); font-weight: bold; font-size: 1.1rem; }
        .val-input { flex-grow: 1; background: transparent; border: none; padding: 15px 15px 15px 0; color: var(--highlight); font-family: var(--mono); font-size: 1.4rem; outline: none; transition: 0.3s; }
        
        #pix-display { display: none; margin-top: 25px; text-align: center; border-top: 1px dashed #222; padding-top: 25px; animation: fadeIn 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275); }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        .qr-wrapper { position: relative; display: inline-block; padding: 15px; background: #fff; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 0 30px rgba(0, 255, 204, 0.15); }
        .qr-corner { position: absolute; width: 15px; height: 15px; border: 2px solid var(--highlight); }
        .top-left { top: -5px; left: -5px; border-right: none; border-bottom: none; }
        .top-right { top: -5px; right: -5px; border-left: none; border-bottom: none; }
        .bottom-left { bottom: -5px; left: -5px; border-right: none; border-top: none; }
        .bottom-right { bottom: -5px; right: -5px; border-left: none; border-top: none; }
        #qr-code-img { width: 180px; height: 180px; display: block; }

        .pix-code-area { background: #050505; border: 1px solid #1a1f26; padding: 15px; font-family: var(--mono); font-size: 0.7rem; color: #888; word-break: break-all; margin-bottom: 20px; text-align: left; max-height: 80px; overflow-y: auto; border-left: 3px solid #444; border-radius: 4px; }
        
        .btn-action { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; padding: 15px; text-align: center; text-decoration: none; font-weight: 900; font-size: 0.75rem; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 12px; transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); border-radius: 4px; border: none; cursor: pointer; }
        .btn-generate { background: var(--highlight); color: #000; box-shadow: 0 5px 15px rgba(0, 255, 204, 0.2); }
        .btn-generate:hover { transform: translateY(-3px) scale(1.02); box-shadow: 0 10px 25px rgba(0, 255, 204, 0.4); background: #fff; }
        .btn-copy { background: #1a1f26; color: var(--highlight); border: 1px solid #333; }
        .btn-copy:hover { background: var(--highlight); color: #000; border-color: var(--highlight); transform: translateY(-3px); }
        
        .modal-divider { height: 1px; background: #1a1f26; margin: 20px 0; width: 100%; }
        .btn-whatsapp { background: transparent; color: #888; border: 1px solid #333; }
        .btn-whatsapp:hover { background: #111; border-color: #25D366; color: #25D366; transform: translateY(-3px); box-shadow: 0 5px 15px rgba(37, 211, 102, 0.05); }

        /* --- HEADER --- */
        header { 
            position: relative; width: 100%; min-height: 100vh; 
            display: flex; flex-direction: column; justify-content: center; align-items: center; 
            overflow: hidden; padding: 20px; padding-top: 120px; 
        }
        .header-art { 
            position: relative; width: 100%; max-width: 1200px; height: 750px; 
            display: flex; justify-content: center; align-items: center; 
        }
        
        .big-name { 
            position: absolute; font-family: var(--headline); font-size: 35rem; color: rgba(0, 255, 204, 0.1); 
            text-transform: uppercase; z-index: 1; top: 50%; left: 50%; transform: translate(-50%, -50%); 
            letter-spacing: 10px; pointer-events: none; user-select: none;
        }

        .hero-image-container { 
            position: relative; z-index: 3; width: 420px; height: 550px; 
            box-shadow: 0 30px 100px rgba(0,0,0,1); transition: 0.5s ease;
        }
        .hero-image-container:hover { transform: scale(1.02); }
        .hero-image { width: 100%; height: 100%; object-fit: cover; filter: contrast(1.05) brightness(0.9); border: 1px solid var(--border); }

        .brand-label { 
            position: absolute; top: -55px; 
            left: 50%; transform: translateX(-50%); font-family: var(--serif); 
            font-size: 6rem; font-style: italic; color: #fff; 
            text-shadow: 0 0 30px var(--highlight); z-index: 10; 
            line-height: 1.4; padding-top: 10px; 
        }

        .floating-icon {
            position: absolute; width: 60px; height: 60px;
            background: rgba(0,0,0,0.9); border: 1px solid var(--border);
            display: flex; align-items: center; justify-content: center;
            border-radius: 50%; z-index: 5; transition: 0.4s; color: var(--highlight); font-size: 1.2rem;
            box-shadow: 0 10px 20px rgba(0,0,0,0.5);
        }
        .floating-icon:hover { border-color: var(--highlight); color: #000; background: var(--highlight); transform: translateY(-8px) rotate(10deg); }
        .icon-cam { bottom: 60px; left: -60px; }
        .icon-code { top: 100px; right: -60px; }

        .overlay-frame { position: absolute; top: -30px; left: -30px; right: -30px; bottom: -30px; border: 1px solid rgba(0, 255, 204, 0.1); z-index: 2; pointer-events: none; }
        .overlay-frame::before, .overlay-frame::after { content: "+"; position: absolute; color: var(--highlight); font-size: 22px; opacity: 0.6; }
        .overlay-frame span::before, .overlay-frame span::after { content: "+"; position: absolute; color: var(--highlight); font-size: 22px; opacity: 0.6; }
        .overlay-frame::before { top: -12px; left: -10px; }
        .overlay-frame::after { top: -12px; right: -10px; }
        .overlay-frame span::before { bottom: -12px; left: -10px; }
        .overlay-frame span::after { bottom: -12px; right: -10px; }

        .rec-indicator { position: absolute; top: 60px; right: -100px; display: flex; align-items: center; gap: 10px; font-family: var(--mono); font-size: 0.8rem; color: var(--accent); z-index: 4; }
        .rec-dot { width: 10px; height: 10px; background: var(--accent); border-radius: 50%; animation: blink 1s infinite; }
        @keyframes blink { 50% { opacity: 0.2; } }
        
        .role-tag { position: absolute; bottom: 80px; right: -120px; background: var(--highlight); color: #000; font-family: var(--headline); font-size: 2.8rem; padding: 5px 25px; transform: rotate(-3deg); z-index: 6; line-height: 1; }

        /* --- IDENTITY SECTION --- */
        .identity-section { position: relative; max-width: 900px; margin: 0 auto 100px; padding: 0 40px; z-index: 10; }
        
        .terminal-box { 
            background: rgba(8,10,14,0.8); border: 1px solid var(--border); 
            padding: 40px; border-left: 4px solid var(--highlight); 
            position: relative; box-shadow: 0 20px 50px rgba(0,0,0,0.6); 
            backdrop-filter: blur(10px);
        }

        .terminal-box h2 { font-family: var(--sans); font-size: 1.5rem; font-weight: 700; color: #fff; margin-bottom: 15px; letter-spacing: 0px; }
        .terminal-box p { font-size: 0.9rem; line-height: 1.6; color: #ccc; margin-bottom: 15px; font-weight: 300; }
        .terminal-box b { color: #fff; font-weight: 600; text-shadow: 0 0 10px rgba(255,255,255,0.2); }

        .stack-container { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 25px; }
        .badge { 
            padding: 6px 12px; border: 1px solid #333; border-radius: 4px; 
            font-size: 0.6rem; color: #888; text-transform: uppercase; 
            letter-spacing: 1px; display: flex; align-items: center; gap: 6px; 
            background: transparent; transition: 0.3s ease; 
        }
        .badge:hover { border-color: var(--highlight); color: #fff; background: rgba(0, 255, 204, 0.05); }

        /* --- FILTROS & DICA --- */
        .filter-bar { width: 100%; max-width: 600px; margin: 0 auto 50px; display: flex; justify-content: center; gap: 15px; z-index: 10; position: relative; flex-wrap: wrap; }
        .filter-btn { 
            background: transparent; border: 1px solid #333; color: #666; 
            padding: 8px 16px; font-family: var(--mono); font-size: 0.65rem; 
            cursor: pointer; letter-spacing: 1px; transition: 0.4s ease; border-radius: 2px; 
        }
        .filter-btn:hover { color: #fff; border-color: #555; }
        .filter-btn.active { border-color: var(--highlight); color: var(--highlight); }

        .interaction-hint { 
            text-align: center; margin-bottom: 50px; 
            font-family: var(--mono); font-size: 0.75rem; font-weight: normal; color: #888; 
            letter-spacing: 2px; text-transform: uppercase; 
            animation: pulse-hint 3s infinite; 
        }
        @keyframes pulse-hint { 0%, 100% { opacity: 0.5; } 50% { opacity: 1; } }

        /* --- GRID --- */
        .portfolio-container { 
            display: grid; 
            grid-template-columns: repeat(3, 1fr); 
            gap: 60px; padding: 0 40px; 
            max-width: 1350px; margin: 0 auto; overflow: visible; 
        }
        @media (max-width: 1100px) and (min-width: 769px) {
            .portfolio-container { grid-template-columns: repeat(2, 1fr); gap: 30px; padding: 0 25px; }
            .project-card { height: 440px; }
        }
        
        .project-card { 
            background-color: var(--polaroid-bg); color: #111; padding: 12px 12px 65px 12px; 
            position: relative; cursor: pointer; transition: 0.4s ease; 
            box-shadow: 10px 15px 40px rgba(0,0,0,0.5); transform: rotate(-1deg);
            overflow: hidden; 
            display: flex; flex-direction: column; 
            height: 480px;
        }
        
        .project-card:hover { 
            transform: scale(1.02) rotate(0deg) translateY(-5px); 
            z-index: 20; 
            box-shadow: 0 15px 40px rgba(0,0,0,0.8), 0 0 0 2px var(--highlight), 0 0 20px rgba(0, 255, 204, 0.3);
        }
        .project-card.hidden { display: none !important; }

        .new-badge { 
            position: absolute; top: 20px; right: -35px; 
            background: var(--accent); color: #fff; 
            font-family: var(--sans); 
            font-size: 0.85rem; font-weight: 900; 
            padding: 8px 45px; z-index: 15; 
            transform: rotate(45deg); 
            box-shadow: 0 4px 12px rgba(0,0,0,0.5);
            letter-spacing: 3px; text-transform: uppercase;
        }

        .img-wrapper { height: 320px; width: 100%; overflow: hidden; background: #000; position: relative; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .project-image { width: 100%; height: 100%; object-fit: cover; filter: grayscale(100%); transition: 0.7s; }
        .project-card:hover .project-image { filter: grayscale(0%); transform: scale(1.03); }

        .plat-tag { position: absolute; top: 10px; left: 10px; z-index: 6; width: 26px; height: 26px; display: flex; align-items: center; justify-content: center; background: rgba(5,7,10,0.75); border: 1px solid rgba(0,255,204,0.25); color: var(--highlight); font-size: 0.65rem; border-radius: 2px; pointer-events: none; }

        .project-info { padding-top: 15px; text-align: center; display: flex; flex-direction: column; flex-grow: 1; }
        .project-info h2 { font-family: var(--typewriter); font-size: 0.85rem; font-weight: 700; margin-bottom: 6px; color: #111; }
        
        .project-info p { 
            font-family: var(--typewriter); font-size: 0.65rem; color: #444; 
            line-height: 1.4; padding: 0 5px; margin-bottom: 5px;
            display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; white-space: pre-wrap;
        }
        
        .read-more { display: block; font-family: var(--typewriter); font-size: 0.55rem; color: var(--accent); margin-top: 2px; text-transform: lowercase; font-style: italic; opacity: 0.8; }
        
        /* BOTÃO DE CURTIR EM PÍLULA DESTACADA NO CANTO INFERIOR DIREITO DA POLAROID */
        .card-like-btn {
            position: absolute; bottom: 12px; right: 12px;
            background: rgba(0, 0, 0, 0.08); border: 1px solid rgba(0, 0, 0, 0.2);
            color: #333; padding: 6px 12px; border-radius: 20px;
            font-family: var(--mono); font-size: 0.65rem; font-weight: 600;
            display: flex; align-items: center; gap: 6px; cursor: pointer;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            z-index: 10;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .card-like-btn:hover {
            background: rgba(0, 0, 0, 0.15); color: #000; border-color: rgba(0, 0, 0, 0.35);
            transform: scale(1.06);
        }
        .card-like-btn.liked {
            background: rgba(255, 51, 51, 0.15);
            border-color: var(--accent);
            color: var(--accent);
            box-shadow: 0 0 15px rgba(255, 51, 51, 0.3);
            font-weight: bold;
        }
        .card-like-btn.liked i {
            font-weight: 900;
            animation: heartPulse 0.4s ease;
        }
        @keyframes heartPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.35); }
            100% { transform: scale(1); }
        }

        .tech-label { position: absolute; bottom: 15px; left: 15px; font-size: 0.4rem; color: #bbb; font-family: var(--mono); letter-spacing: 1px; pointer-events: none; }

        /* --- VISUALIZADOR --- */
        #viewer { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(8,10,14,0.98); z-index: 20000; display: none; align-items: center; justify-content: center; padding: 20px; }
        #viewer.active { display: flex; }
        
        .viewer-box { 
            width: 100%; max-width: 1100px; height: 85vh; 
            display: flex; gap: 30px; background: transparent; 
            padding: 0; position: relative; flex-direction: row; 
        }
        
        #media-display { flex: 1.8; background: #000; display: flex; align-items: center; justify-content: center; overflow: hidden; border-radius: 4px; position: relative; }
        #media-display iframe { width: 100%; height: 100%; border: none; }
        #media-display video, #media-display img { max-width: 100%; max-height: 75vh; width: auto; height: auto; object-fit: contain; }

        .loader { width: 34px; height: 34px; border: 2px solid rgba(0,255,204,0.15); border-top-color: var(--highlight); border-radius: 50%; animation: spin 0.9s linear infinite; position: absolute; z-index: 2; }
        @keyframes spin { to { transform: rotate(360deg); } }
        
        .viewer-sidebar { flex: 1; color: #ccd6e0; display: flex; flex-direction: column; justify-content: flex-start; height: 100%; overflow: hidden; min-height: 0; padding-top: 20px; }
        .viewer-sidebar h3 { font-family: var(--serif); font-size: 2.2rem; color: var(--highlight); margin-bottom: 15px; font-style: italic; flex-shrink: 0; }
        
        .viewer-desc-container { 
            flex: 0 1 auto; max-height: 50vh; overflow-y: auto; margin-bottom: 25px; padding-right: 15px;
            font-size: 0.8rem; line-height: 1.6; color: #aaa; font-family: var(--sans);
            white-space: pre-wrap; 
        }
        .viewer-desc-container::-webkit-scrollbar { width: 4px; }
        .viewer-desc-container::-webkit-scrollbar-track { background: rgba(0,0,0,0.2); }
        .viewer-desc-container::-webkit-scrollbar-thumb { background: #333; border-radius: 10px; }

        #v-specs { flex-shrink: 0; padding-top: 10px; }
        .spec-item { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #222; font-size: 0.75rem; color: #666; font-family: var(--mono); text-transform: uppercase; }
        .spec-item b { color: #ccc; font-weight: 400; text-transform: none; }

        .viewer-actions { display: flex; gap: 10px; margin-top: 20px; flex-shrink: 0; }
        .v-btn { flex: 1; display: flex; justify-content: center; align-items: center; gap: 8px; font-family: var(--mono); font-size: 0.6rem; letter-spacing: 2px; text-transform: uppercase; color: #666; text-decoration: none; border: 1px solid #222; padding: 12px 14px; text-align: center; transition: 0.3s; cursor: pointer; background: transparent; border-radius: 3px; }
        .v-btn:hover { border-color: var(--highlight); color: var(--highlight); background: rgba(0,255,204,0.05); }
        .v-btn.liked { color: var(--accent); border-color: rgba(255,51,51,0.3); background: rgba(255,51,51,0.05); }
        .v-btn.liked i { font-weight: 900; }
        .close-btn-viewer { position: absolute; top: 15px; right: 20px; color: #fff; font-size: 2.5rem; cursor: pointer; opacity: 0.5; transition: 0.3s; z-index: 20005; }
        .close-btn-viewer:hover { opacity: 1; color: var(--highlight); }

        /* --- CADASTRO NO FOOTER --- */
        .subscribe-hud { max-width: 600px; margin: 0 auto 45px; text-align: center; background: rgba(10,12,18,0.6); border: 1px solid var(--border); padding: 30px; border-radius: 6px; }
        .subscribe-hud .sub-label { font-family: var(--mono); font-size: 0.7rem; letter-spacing: 3px; color: var(--highlight); text-transform: uppercase; margin-bottom: 6px; }
        .subscribe-hud .sub-sub { font-family: var(--mono); font-size: 0.55rem; letter-spacing: 1px; color: #777; margin-bottom: 20px; text-transform: uppercase; }
        .sub-form { display: flex; flex-direction: column; gap: 12px; }
        .sub-input-row { display: flex; gap: 10px; flex-wrap: wrap; }
        .sub-form input { flex: 1; min-width: 200px; background: #050505; border: 1px solid var(--border); color: #fff; padding: 14px 16px; font-family: var(--mono); font-size: 0.75rem; border-radius: 3px; outline: none; transition: 0.3s; }
        .sub-form input:focus { border-color: var(--highlight); box-shadow: 0 0 15px rgba(0,255,204,0.1); }
        .sub-form button { background: var(--highlight); color: #000; border: none; font-family: var(--mono); font-size: 0.7rem; letter-spacing: 2px; text-transform: uppercase; padding: 14px 25px; cursor: pointer; border-radius: 3px; transition: 0.3s; font-weight: bold; display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; }
        .sub-form button:hover { background: #fff; box-shadow: 0 8px 20px rgba(0,255,204,0.3); }
        #sub-msg { font-family: var(--mono); font-size: 0.65rem; letter-spacing: 2px; margin-top: 14px; min-height: 16px; text-transform: uppercase; }
        #sub-msg.ok { color: var(--highlight); }
        #sub-msg.err { color: var(--accent); }

        /* --- FOOTER --- */
        footer { padding: 80px 20px; text-align: center; border-top: 1px solid var(--border); margin-top: 80px; position: relative; z-index: 10; }
        .social-links { display: flex; justify-content: center; gap: 30px; margin-bottom: 30px; flex-wrap: wrap; }
        .social-btn { color: #555; font-size: 1.8rem; transition: 0.4s; text-decoration: none; }
        .social-btn:hover { color: var(--highlight); transform: translateY(-5px); text-shadow: 0 0 15px rgba(0, 255, 204, 0.4); }

        /* --- RESPONSIVIDADE COMPLETA --- */
        @media (max-width: 768px) {
            header { padding-top: 80px; }
            .header-art { height: auto; padding-bottom: 80px; }
            .hero-image-container { margin-top: 60px; width: 85%; max-width: 340px; height: 440px; }
            .brand-label { top: -45px; font-size: 4rem; }
            .big-name { font-size: 15rem; letter-spacing: 3px; }
            .floating-icon { display: none; } 
            .role-tag { right: 10px; bottom: 10px; font-size: 1.5rem; padding: 8px 12px; transform: rotate(-2deg); width: auto; max-width: 80%; text-align: center; }
            .terminal-box { padding: 30px 20px; } 
            .viewer-box { flex-direction: column; overflow-y: auto; height: auto; max-height: 95vh; padding: 0; }
            #media-display { min-height: 350px; flex: none; height: auto; max-height: 50vh; }
            .viewer-sidebar { max-height: none; justify-content: flex-start; padding: 20px 0; }
            .filter-bar, .interaction-hint { padding: 0 20px; justify-content: center; text-align: center; }
            .portfolio-container { grid-template-columns: 1fr; padding: 0 25px; gap: 40px; }
            .project-card { height: 450px; }
            .img-wrapper { height: 300px; }
            .coffee-pill { bottom: 20px; left: 20px; padding: 10px 15px; }
            .subscribe-hud { padding: 20px 15px; }
        }
    </style>
</head>
<body>
    <div class="sys-coords">LAT: -7.1153 // LON: -34.8610<br>SAT_LINK: ONLINE // PB_BR</div>
    <div class="sys-status">
        PORTFÓLIO DE GABRIEL v9.0<br>CORE_LOAD: STABLE
        <div id="auth-tag"><?php echo $is_guest_logged ? "GUEST: " . htmlspecialchars(strtoupper($guest_name)) : "AGENTE NÃO IDENTIFICADO"; ?></div>
    </div>

    <div id="custom-toast">Notificação do Sistema</div>

    <!-- PAINEL DE COOKIES -->
    <div id="cookie-hud" class="cookie-hud">
        <div class="cookie-text"><i class="fa-solid fa-cookie-bite"></i> <strong>AVISO DE SISTEMA:</strong> O portfólio utiliza cookies essenciais para manter a tua sessão ativa e gerir as curtidas.</div>
        <div style="display: flex; gap: 10px;">
            <button onclick="openTermsModal()" class="btn-cookie">Termos</button>
            <button onclick="acceptCookies()" class="btn-cookie primary">Compreendido</button>
        </div>
    </div>

    <!-- MODAL TERMOS DE USO -->
    <div id="terms-modal" class="lacerda-modal">
        <div class="modal-box">
            <div class="modal-hud-decor">SYS_LEGAL // DIRETRIZES DE USO</div>
            <span class="close-btn" onclick="closeTermsModal()">&times;</span>
            <h2><i class="fa-solid fa-scale-balanced" style="color: var(--highlight); margin-right: 10px;"></i> Termos do Portfólio</h2>
            <p><strong>1. Identificação Operacional:</strong> Este sistema é gerido por Gabriel de Morais Lacerda, estudante de Engenharia de Computação na Universidade Federal da Paraíba (UFPB).</p>
            <p><strong>2. Gestão de Dados:</strong> As informações recolhidas destinam-se exclusivamente à análise de tráfego interno e funcionamento do sistema de curtidas.</p>
            <button onclick="closeTermsModal()" class="btn-action btn-copy" style="margin-top: 15px;">Fechar Relatório</button>
        </div>
    </div>

    <!-- MODAL DE LOGIN / REGISTO -->
    <div id="auth-modal" class="lacerda-modal">
        <div class="modal-box">
            <div class="modal-hud-decor">SYS_AUTH // CONTROLO DE ACESSO</div>
            <span class="close-btn" onclick="closeAuthModal()">&times;</span>
            
            <h2><i class="fa-solid fa-user-shield" style="color: var(--highlight); margin-right: 10px;"></i> Terminal de Visitante</h2>
            <p>Identifica-te no sistema para curtir as obras. Se não tiveres conta, será criada automaticamente.</p>
            
            <div id="auth-error"></div>

            <form id="auth-form" onsubmit="return handleAuth(event)">
                <label class="auth-label">Nome / Apelido (se for novo)</label>
                <input type="text" id="auth-nome" class="auth-input" placeholder="Teu nome completo">

                <label class="auth-label">Email</label>
                <input type="email" id="auth-email" class="auth-input" placeholder="agente@dominio.com" required>

                <label class="auth-label">Senha</label>
                <input type="password" id="auth-senha" class="auth-input" placeholder="••••••••" required>

                <button type="submit" class="btn-action btn-generate"><i class="fa-solid fa-fingerprint"></i> INICIAR CONEXÃO</button>
            </form>
        </div>
    </div>

    <!-- BOTÃO DE APOIO -->
    <div onclick="openCoffeeModal()" class="coffee-pill">
        <i class="fa-solid fa-mug-hot"></i>
        <span>Apoiar meu café</span>
    </div>

    <!-- MODAL PIX -->
    <div id="coffee-modal" class="lacerda-modal">
        <div class="modal-box">
            <div class="modal-hud-decor">SYS_DONATION // BR_PIX_PROTOCOL</div>
            <span class="close-btn" onclick="closeCoffeeModal()">&times;</span>
            
            <h2><i class="fa-solid fa-mug-hot" style="color: var(--highlight); margin-right: 10px;"></i>Apoie o Criador</h2>
            <p>Valorize a minha jornada na Engenharia e Arte Visual.</p>
            
            <div class="support-input-group">
                <label>Valor em Reais (R$):</label>
                <div class="input-wrapper">
                    <span class="currency-symbol">R$</span>
                    <input type="number" id="pix-value" class="val-input" placeholder="0,00" step="1" min="1" oninput="hidePixDisplay()">
                </div>
            </div>

            <button onclick="generatePix()" class="btn-action btn-generate"><i class="fa-solid fa-qrcode"></i> Gerar PIX</button>

            <div id="pix-display">
                <div class="qr-wrapper">
                    <span class="qr-corner top-left"></span>
                    <span class="qr-corner top-right"></span>
                    <span class="qr-corner bottom-left"></span>
                    <span class="qr-corner bottom-right"></span>
                    <img id="qr-code-img" src="" alt="QR PIX">
                </div>
                <div class="pix-code-area" id="pix-string"></div>
                <button onclick="copyPixText()" class="btn-action btn-copy"><i class="fa-solid fa-copy"></i> Copiar Código</button>
            </div>
            
            <div class="modal-divider"></div>
            <a href="https://wa.me/<?php echo defined('WHATSAPP_NUM') ? WHATSAPP_NUM : '5583999999999'; ?>?text=Olá%20Gabriel!%20Quero%20apoiar-te!" target="_blank" class="btn-action btn-whatsapp"><i class="fa-brands fa-whatsapp"></i> Avisar no WhatsApp</a>
        </div>
    </div>
    
    <header>
        <div class="header-art">
            <div class="big-name">GABRIEL</div>
            
            <div class="hero-image-container">
                <div class="brand-label">Gabriel</div>
                <img src="WhatsApp Image 2026-01-20 at 16.41.47-Photoroom.png" alt="Gabriel" class="hero-image" fetchpriority="high">
                <div class="overlay-frame"><span></span></div>
                
                <div class="floating-icon icon-cam"><i class="fa-solid fa-camera-retro"></i></div>
                <div class="floating-icon icon-code"><i class="fa-solid fa-code"></i></div>
                
                <div class="role-tag">EDITOR &amp; ENG. EM FORMAÇÃO</div>
            </div>
            
            <div class="rec-indicator"><div class="rec-dot"></div> REC [LIVE]</div>
        </div>
    </header>

    <section class="identity-section">
        <div class="terminal-box">
            <h2>Onde a Engenharia encontra o Cinema</h2>
            <p>O meu interesse pelo audiovisual e tecnologia vem de casa. Os meus pais foram peças-chave: a minha base criativa vem do ambiente artístico familiar, enquanto o meu pai incentivou-me a mergulhar na tecnologia.</p>
            <p>Cresci com referências como Augusto Pessoa (National Geographic),e com destaque para meu avô, <b>José Emerson Monteiro Lacerda</b>, que me ensinou os primeiros passos na fotografia. No ensino técnico, especializei-me em <b>Redes de Computadores</b>, unindo infraestrutura à produção para a empresa da minha família.</p>
            <p>Hoje na <b>Engenharia de Computação (UFPB)</b>, domino Final Cut Pro e Premiere/CapCut entre outros, usando o meu <b>smartphone</b> e equipamento dedicado para traduzir briefings técnicos em vídeos precisos.</p>
            <div class="stack-container">
                <span class="badge"><i class="fa-solid fa-film"></i> Final Cut Pro</span>
                <span class="badge"><i class="fa-solid fa-video"></i> Premiere Pro</span>
                <span class="badge"><i class="fa-solid fa-code"></i> C++ / PHP / JS</span>
                <span class="badge"><i class="fa-solid fa-network-wired"></i> Redes de Computadores</span>
                <span class="badge"><i class="fa-brands fa-linux"></i> Kali Linux</span>
            </div>
            
            <div style="margin-top: 30px;">
                <a href="uploads/curriculo_gabriel.pdf" target="_blank" class="btn-action btn-copy" style="width: auto; display: inline-flex; padding: 12px 25px;"><i class="fa-solid fa-file-pdf"></i> ACESSAR DATA-PAD [ CURRÍCULO ]</a>
            </div>
        </div>
    </section>

    <div class="filter-bar">
        <button class="filter-btn active" data-filter="all" onclick="filterSelection('all')">GERAL</button>
        <button class="filter-btn" data-filter="foto" onclick="filterSelection('foto')">FOTOS</button>
        <button class="filter-btn" data-filter="video" onclick="filterSelection('video')">VÍDEOS</button>
    </div>

    <div class="interaction-hint">>> TOQUE NA MEMÓRIA PARA VER DETALHES <<</div>
    <main class="portfolio-container" id="mural">
        <?php foreach ($projetos as $p):
            $url      = (string)$p['url_arquivo'];
            $capa     = (string)($p['capa_url'] ?? '');
            $plat     = lc_platform($url);
            $is_novo  = ($p['data_criacao'] >= $data_limite);
            $thumb    = lc_thumb_url($url, $capa);
            $pid      = (int)$p['id'];

            $limit      = 100;
            $desc_orig  = (string)$p['descricao'];
            $desc_short = mb_strimwidth($desc_orig, 0, $limit, "...");
            $has_more   = mb_strlen($desc_orig) > $limit;

            $plat_icon = ['instagram' => 'fa-brands fa-instagram', 'tiktok' => 'fa-brands fa-tiktok',
                          'youtube' => 'fa-brands fa-youtube', 'drive' => 'fa-brands fa-google-drive',
                          'vimeo' => 'fa-brands fa-vimeo-v'][$plat] ?? '';
        ?>
            <article class="project-card <?php echo $p['tipo']; ?>"
                     id="card-<?php echo $pid; ?>"
                     data-id="<?php echo $pid; ?>"
                     data-new="<?php echo $is_novo ? '1' : '0'; ?>"
                     onclick="openWork(this)"
                     data-url="<?php echo htmlspecialchars($url); ?>"
                     data-thumb="<?php echo htmlspecialchars($thumb); ?>"
                     data-plat="<?php echo $plat; ?>"
                     data-tipo="<?php echo $p['tipo']; ?>"
                     data-titulo="<?php echo htmlspecialchars($p['titulo']); ?>"
                     data-desc="<?php echo htmlspecialchars($desc_orig); ?>"
                     data-meta="<?php echo htmlspecialchars($p['metadata'] ?? '{}'); ?>">
                
                <?php if($is_novo): ?><div class="new-badge">NOVO</div><?php endif; ?>

                <div class="img-wrapper">
                    <?php if($plat_icon): ?><div class="plat-tag"><i class="<?php echo $plat_icon; ?>"></i></div><?php endif; ?>

                    <?php if(lc_is_local($url) && lc_is_video_file($url)): ?>
                        <video src="<?php echo htmlspecialchars($url); ?>#t=3" class="project-image" muted loop playsinline preload="metadata" onmouseover="this.play()" onmouseout="this.pause()"></video>
                    <?php else: ?>
                        <img src="<?php echo htmlspecialchars($thumb); ?>" class="project-image" alt="<?php echo htmlspecialchars($p['titulo']); ?>" loading="lazy">
                    <?php endif; ?>
                </div>

                <div class="project-info">
                    <h2><?php echo htmlspecialchars($p['titulo']); ?></h2>
                    <p>
                        <?php echo htmlspecialchars($desc_short ?: 'sem descrição'); ?>
                        <?php if($has_more): ?><span class="read-more">clique para ler mais</span><?php endif; ?>
                    </p>
                </div>
                
                <div class="tech-label">ID_<?php echo $pid; ?></div>

                <!-- BOTÃO DE CURTIR EM PÍLULA DESTACADA NO CANTO INFERIOR DIREITO -->
                <button class="card-like-btn" id="card-like-btn-<?php echo $pid; ?>" onclick="event.stopPropagation(); toggleCardLike(<?php echo $pid; ?>);" title="Curtir memória">
                    <i class="fa-regular fa-heart"></i> <span id="card-like-count-<?php echo $pid; ?>">0</span>
                </button>
            </article>
        <?php endforeach; ?>
    </main>

    <!-- VIEWER MODAL -->
    <div id="viewer">
        <span class="close-btn-viewer" onclick="closeWork()">&times;</span>
        <div class="viewer-box">
            <div id="media-display"><div class="loader" id="loader"></div></div>
            <div class="viewer-sidebar">
                <h3 id="v-title"></h3>
                <div class="viewer-desc-container" id="v-desc"></div>
                <div id="v-specs"></div>
                
                <div class="viewer-actions">
                    <button class="v-btn" id="v-like-btn" onclick="executeLike()"><i class="fa-regular fa-heart"></i> <span id="v-like-count">0</span> CURTIDAS</button>
                    <a id="v-link" href="#" target="_blank" rel="noopener" class="v-btn"><i class="fa-solid fa-up-right-from-square"></i> ORIGINAL</a>
                </div>
            </div>
        </div>
    </div>
    
    <footer>
        <div class="subscribe-hud">
            <?php if($is_guest_logged): ?>
                <div class="sub-label"><i class="fa-solid fa-circle-check" style="color:var(--highlight);"></i> SESSÃO ATIVA: <?php echo htmlspecialchars(strtoupper($guest_name)); ?></div>
                <div class="sub-sub">A tua conta está ligada ao portfólio. Podes curtir as memórias livremente.</div>
            <?php else: ?>
                <div class="sub-label">>> CRIAR CONTA DE ACESSO RÁPIDO</div>
                <div class="sub-sub">registo instantâneo // receba atualizações</div>
                <form class="sub-form" onsubmit="return registerAccount(event)">
                    <div class="sub-input-row">
                        <input type="text" id="reg-nome" placeholder="Teu Nome" required>
                        <input type="email" id="reg-email" placeholder="teu@email.com" required autocomplete="email">
                        <input type="password" id="reg-senha" placeholder="Palavra-passe" required>
                    </div>
                    <button type="submit"><i class="fa-solid fa-user-plus"></i> Registar e Entrar Agora</button>
                </form>
            <?php endif; ?>
            <div id="sub-msg"></div>
        </div>

        <div class="social-links">
            <a href="https://wa.me/<?php echo defined('WHATSAPP_NUM') ? WHATSAPP_NUM : '5583999999999'; ?>" target="_blank" class="social-btn"><i class="fa-brands fa-whatsapp"></i></a>
            <a href="https://www.instagram.com/gabriellacerda22/" target="_blank" class="social-btn"><i class="fa-brands fa-instagram"></i></a>
            <a href="https://www.tiktok.com/@nery_gabs" target="_blank" class="social-btn"><i class="fa-brands fa-tiktok"></i></a>
            <a href="https://vsco.co/gabrielnerygah" target="_blank" class="social-btn"><i class="fa-solid fa-camera-retro"></i></a>
        </div>
        <p style="color:#444; font-size: 0.7rem; letter-spacing: 3px; text-transform: uppercase;">PORTFÓLIO DE GABRIEL // <?php echo date('Y'); ?></p>
        <br>
        <a href="admin.php" style="color:#05070a; cursor:pointer; font-size:0.7rem; text-decoration:none;">[ ACCESS_SECURED ]</a>
    </footer>

    <script>
        const mural = document.getElementById('mural');
        const originalElements = Array.from(mural.children);
        let currentOpenProjectId = 0;
        let pendingLikeProjectId = null;
        let isGuestLogged = <?php echo $is_guest_logged ? 'true' : 'false'; ?>;

        window.onload = () => {
            filterSelection('all');
            fetchAllCardLikes();

            const alvo = <?php echo (int)$open_id; ?>;
            if (alvo > 0) {
                const card = document.getElementById('card-' + alvo);
                if (card) { openWork(card); card.scrollIntoView({behavior: 'smooth', block: 'center'}); }
            }
            
            if(!localStorage.getItem('cookies_accepted')) {
                setTimeout(() => { document.getElementById('cookie-hud').classList.add('show'); }, 1500);
            }
        };

        function showToast(msg) {
            const toast = document.getElementById('custom-toast');
            toast.innerText = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 3000);
        }

        function acceptCookies() {
            localStorage.setItem('cookies_accepted', '1');
            document.getElementById('cookie-hud').classList.remove('show');
        }
        function openTermsModal() { document.getElementById('terms-modal').style.display = 'flex'; }
        function closeTermsModal() { document.getElementById('terms-modal').style.display = 'none'; }
        
        function openAuthModal() { document.getElementById('auth-modal').style.display = 'flex'; document.getElementById('auth-error').style.display = 'none'; }
        function closeAuthModal() { document.getElementById('auth-modal').style.display = 'none'; }

        async function handleAuth(ev) {
            ev.preventDefault();
            const btn = ev.target.querySelector('button');
            const ogText = btn.innerHTML;
            btn.innerHTML = 'A PROCESSAR...';
            
            const fd = new FormData();
            fd.append('api_action', 'auth');
            fd.append('email', document.getElementById('auth-email').value);
            fd.append('senha', document.getElementById('auth-senha').value);
            fd.append('nome', document.getElementById('auth-nome').value);

            try {
                const r = await fetch(window.location.href, { method: 'POST', body: fd });
                const d = await r.json();
                if(d.ok) {
                    isGuestLogged = true;
                    document.getElementById('auth-tag').innerText = "GUEST: " + d.nome.toUpperCase();
                    closeAuthModal();
                    fetchAllCardLikes();
                    showToast(d.msg);
                    
                    if(pendingLikeProjectId) {
                        let pid = pendingLikeProjectId;
                        pendingLikeProjectId = null;
                        toggleCardLike(pid);
                    } else if(currentOpenProjectId > 0) {
                        executeLike();
                    } else {
                        setTimeout(() => location.reload(), 800);
                    }
                } else {
                    const errBox = document.getElementById('auth-error');
                    errBox.innerText = d.msg;
                    errBox.style.display = 'block';
                }
            } catch(e) {
                showToast('Erro de conexão ao servidor.');
            }
            btn.innerHTML = ogText;
        }

        async function registerAccount(ev) {
            ev.preventDefault();
            const box = document.getElementById('sub-msg');
            const nome = document.getElementById('reg-nome').value.trim();
            const email = document.getElementById('reg-email').value.trim();
            const senha = document.getElementById('reg-senha').value.trim();

            box.className = ''; box.innerText = 'A CRIAR CONTA E A INICIAR SESSÃO...';
            try {
                const fd = new FormData();
                fd.append('api_action', 'auth');
                fd.append('nome', nome);
                fd.append('email', email);
                fd.append('senha', senha);
                
                const r = await fetch(window.location.href, { method: 'POST', body: fd });
                const d = await r.json();
                box.className = d.ok ? 'ok' : 'err';
                box.innerText = d.msg;
                if(d.ok) {
                    isGuestLogged = true;
                    setTimeout(() => location.reload(), 1200);
                }
            } catch (e) {
                box.className = 'err'; box.innerText = 'FALHA DE LIGAÇÃO AO SERVIDOR.';
            }
            return false;
        }

        async function fetchAllCardLikes() {
            try {
                const fd = new FormData();
                fd.append('api_action', 'get_all_likes');
                const r = await fetch(window.location.href, { method: 'POST', body: fd });
                const d = await r.json();
                if (d.ok) {
                    document.querySelectorAll('.project-card').forEach(card => {
                        const pid = card.getAttribute('data-id');
                        const countSpan = document.getElementById('card-like-count-' + pid);
                        const btn = document.getElementById('card-like-btn-' + pid);
                        if (countSpan) {
                            countSpan.innerText = d.counts[pid] || 0;
                        }
                        if (btn && d.user_likes && d.user_likes.includes(parseInt(pid))) {
                            btn.classList.add('liked');
                            btn.querySelector('i').classList.replace('fa-regular', 'fa-solid');
                        }
                    });
                }
            } catch(e) {}
        }

        async function toggleCardLike(projectId) {
            if(!isGuestLogged) {
                pendingLikeProjectId = projectId;
                openAuthModal();
                return;
            }
            
            const fd = new FormData();
            fd.append('api_action', 'toggle_like');
            fd.append('projeto_id', projectId);

            const r = await fetch(window.location.href, { method: 'POST', body: fd });
            const d = await r.json();
            
            if(d.req_auth) { 
                pendingLikeProjectId = projectId;
                openAuthModal(); 
                return; 
            }
            
            if(d.ok) {
                const btn = document.getElementById('card-like-btn-' + projectId);
                const countSpan = document.getElementById('card-like-count-' + projectId);
                let currentCount = parseInt(countSpan.innerText) || 0;
                
                if(d.liked) {
                    btn.classList.add('liked');
                    btn.querySelector('i').classList.replace('fa-regular', 'fa-solid');
                    countSpan.innerText = currentCount + 1;
                } else {
                    btn.classList.remove('liked');
                    btn.querySelector('i').classList.replace('fa-solid', 'fa-regular');
                    countSpan.innerText = currentCount > 0 ? currentCount - 1 : 0;
                }
                
                if(currentOpenProjectId == projectId) {
                    fetchLikes(projectId);
                }
            }
        }

        async function fetchLikes(projectId) {
            const btn = document.getElementById('v-like-btn');
            const count = document.getElementById('v-like-count');
            
            const fd = new FormData();
            fd.append('api_action', 'get_likes');
            fd.append('projeto_id', projectId);

            const r = await fetch(window.location.href, { method: 'POST', body: fd });
            const d = await r.json();
            if(d.ok) {
                count.innerText = d.likes;
                if(d.liked) {
                    btn.classList.add('liked');
                    btn.querySelector('i').classList.replace('fa-regular', 'fa-solid');
                } else {
                    btn.classList.remove('liked');
                    btn.querySelector('i').classList.replace('fa-solid', 'fa-regular');
                }
            }
        }

        async function executeLike() {
            if(!isGuestLogged) {
                openAuthModal();
                return;
            }
            if(currentOpenProjectId === 0) return;
            await toggleCardLike(currentOpenProjectId);
            fetchLikes(currentOpenProjectId);
        }

        function filterSelection(category) {
            const btns = document.querySelectorAll(".filter-btn");
            btns.forEach(btn => {
                btn.classList.remove('active');
                if(btn.dataset.filter === category) btn.classList.add('active');
            });
            let visibleItems = originalElements.filter(item => category === "all" || item.classList.contains(category));
            let newItems = visibleItems.filter(item => item.dataset.new === "1");
            let oldItems = visibleItems.filter(item => item.dataset.new === "0");
            if (category === "all") { oldItems.sort(() => Math.random() - 0.5); } 
            mural.innerHTML = '';
            newItems.forEach(item => { item.classList.remove("hidden"); mural.appendChild(item); });
            oldItems.forEach(item => { item.classList.remove("hidden"); mural.appendChild(item); });
            originalElements.forEach(item => { if (!visibleItems.includes(item)) item.classList.add("hidden"); });
        }

        const pixKey = "<?php echo defined('PIX_KEY') ? PIX_KEY : ''; ?>"; 
        const merchantName = "<?php echo defined('PIX_NAME') ? PIX_NAME : ''; ?>";
        const merchantCity = "<?php echo defined('PIX_CITY') ? PIX_CITY : ''; ?>";

        function openCoffeeModal() { document.getElementById('coffee-modal').style.display = 'flex'; }
        function closeCoffeeModal() { document.getElementById('coffee-modal').style.display = 'none'; }
        function hidePixDisplay() { document.getElementById('pix-display').style.display = 'none'; }

        function crc16(data) {
            let crc = 0xFFFF;
            for (let i = 0; i < data.length; i++) {
                let b = data.charCodeAt(i);
                for (let j = 0; j < 8; j++) {
                    let bit = ((b >> (7 - j) & 1) == 1);
                    let c15 = ((crc >> 15 & 1) == 1);
                    crc <<= 1;
                    if (c15 ^ bit) crc ^= 0x1021;
                }
            }
            return (crc & 0xFFFF).toString(16).toUpperCase().padStart(4, '0');
        }

        function generatePix() {
            let val = document.getElementById('pix-value').value;
            if(!val || val <= 0) { showToast("Valor inválido."); return; }
            let vf = parseFloat(val).toFixed(2);
            let p = "00020126330014BR.GOV.BCB.PIX0111"+pixKey+"52040000530398654"+vf.length.toString().padStart(2,'0')+vf+"5802BR59"+merchantName.length.toString().padStart(2,'0')+merchantName+"60"+merchantCity.length.toString().padStart(2,'0')+merchantCity+"62070503***6304";
            let code = p + crc16(p);
            document.getElementById('pix-string').innerText = code;
            document.getElementById('qr-code-img').src = "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" + encodeURIComponent(code);
            document.getElementById('pix-display').style.display = 'block';
        }

        function copyPixText() {
            const el = document.createElement('textarea');
            el.value = document.getElementById('pix-string').innerText;
            document.body.appendChild(el); el.select(); document.execCommand('copy'); document.body.removeChild(el);
            showToast("Código PIX copiado com sucesso!");
        }

        function openWork(element) {
            const url    = element.getAttribute('data-url');
            const titulo = element.getAttribute('data-titulo');
            const desc   = element.getAttribute('data-desc');
            const thumb  = element.getAttribute('data-thumb');
            const plat   = element.getAttribute('data-plat');
            const tipo   = element.getAttribute('data-tipo');
            currentOpenProjectId = element.getAttribute('data-id');
            let meta = {};
            try { meta = JSON.parse(element.getAttribute('data-meta') || '{}') || {}; } catch(e) { meta = {}; }

            const display = document.getElementById('media-display');
            const vSpecs  = document.getElementById('v-specs');
            const vLink   = document.getElementById('v-link');

            document.getElementById('v-title').innerText = titulo;
            document.getElementById('v-desc').innerText  = desc || 'sem descrição';

            display.innerHTML = '<div class="loader" id="loader"></div>';
            vSpecs.innerHTML = '';
            
            document.getElementById('v-like-count').innerText = '...';
            fetchLikes(currentOpenProjectId);

            const hideLoader = () => { const l = document.getElementById('loader'); if (l) l.style.display = 'none'; };
            let contentHTML = '';

            if (plat === 'instagram') {
                if (tipo === 'foto') {
                    const img = new Image();
                    img.src = thumb; img.alt = titulo;
                    img.onload  = () => { hideLoader(); display.appendChild(img); };
                    img.onerror = () => { hideLoader(); display.innerHTML = buildIgFrame(url); };
                } else {
                    contentHTML = buildIgFrame(url);
                }
            } else if (plat === 'tiktok') {
                const videoId = (url.split('/video/')[1] || '').split('?')[0];
                contentHTML = videoId
                    ? `<iframe src="https://www.tiktok.com/embed/v2/${videoId}" allowfullscreen scrolling="no" onload="document.getElementById('loader')&&(document.getElementById('loader').style.display='none')"></iframe>`
                    : `<iframe src="${url}" allowfullscreen onload="document.getElementById('loader')&&(document.getElementById('loader').style.display='none')"></iframe>`;
            } else if (plat === 'drive') {
                const dId = (url.match(/\/d\/([a-zA-Z0-9_-]+)/) || [])[1] || (url.match(/id=([a-zA-Z0-9_-]+)/) || [])[1];
                contentHTML = `<iframe src="https://drive.google.com/file/d/${dId}/preview" allow="autoplay" onload="document.getElementById('loader')&&(document.getElementById('loader').style.display='none')"></iframe>`;
            } else if (plat === 'youtube') {
                let id = '';
                if (url.includes('v=')) id = url.split('v=')[1].split('&')[0];
                else if (url.includes('shorts/')) id = url.split('shorts/')[1].split(/[?&]/)[0];
                else id = url.split('/').pop().split('?')[0];
                contentHTML = `<iframe src="https://www.youtube.com/embed/${id}?autoplay=1&rel=0" frameborder="0" allow="autoplay; encrypted-media" allowfullscreen onload="document.getElementById('loader')&&(document.getElementById('loader').style.display='none')"></iframe>`;
            } else if (plat === 'vimeo') {
                const vid = (url.match(/vimeo\.com\/(\d+)/) || [])[1] || '';
                contentHTML = `<iframe src="https://player.vimeo.com/video/${vid}?autoplay=1" allowfullscreen allow="autoplay" onload="document.getElementById('loader')&&(document.getElementById('loader').style.display='none')"></iframe>`;
            } else if (tipo === 'foto') {
                const img = new Image();
                img.src = url && url !== '#' ? url : thumb;
                img.alt = titulo;
                img.onload  = () => { hideLoader(); display.appendChild(img); };
                img.onerror = () => { hideLoader(); const f = new Image(); f.src = thumb; display.appendChild(f); };
            } else {
                contentHTML = `<video controls autoplay playsinline style="width:100%; max-height:75vh;" onloadeddata="document.getElementById('loader')&&(document.getElementById('loader').style.display='none')"><source src="${url}" type="video/mp4"></video>`;
            }

            if (contentHTML !== '') display.innerHTML += contentHTML;

            if (['instagram','tiktok','youtube','drive','vimeo'].includes(plat)) {
                vLink.href = url; vLink.style.display = 'flex';
            } else {
                vLink.style.display = 'none';
            }

            if (tipo === 'foto') {
                vSpecs.innerHTML = `<div class="spec-item"><span>HW_DEV</span> <b>${meta.camera || 'SMARTPHONE'}</b></div><div class="spec-item"><span>ISO_VAL</span> <b>${meta.iso || '200'}</b></div><div class="spec-item"><span>SHUTTER</span> <b>${meta.shutter || '1/120s'}</b></div><div class="spec-item"><span>OPTICS</span> <b>${meta.lens || 'principal'}</b></div>`;
            } else {
                vSpecs.innerHTML = `<div class="spec-item"><span>ENGINE</span> <b>${meta.software || 'Editor'}</b></div><div class="spec-item"><span>FRAME_RATE</span> <b>${meta.fps || '60fps'}</b></div><div class="spec-item"><span>RESOLUTION</span> <b>${meta.res || '4K / FHD'}</b></div>`;
            }

            document.getElementById('viewer').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function buildIgFrame(url) {
            let igUrl = url.split('?')[0];
            if (!igUrl.endsWith('/')) igUrl += '/';
            igUrl += 'embed/captioned/';
            return `<iframe src="${igUrl}" frameborder="0" scrolling="no" allowfullscreen onload="document.getElementById('loader')&&(document.getElementById('loader').style.display='none')"></iframe>`;
        }

        function closeWork() {
            document.getElementById('viewer').classList.remove('active');
            setTimeout(() => { document.getElementById('media-display').innerHTML = '<div class="loader" id="loader"></div>'; }, 300);
            document.body.style.overflow = 'auto';
            currentOpenProjectId = 0;
        }

        window.onclick = (e) => { 
            if (e.target == document.getElementById('coffee-modal')) closeCoffeeModal(); 
            if (e.target == document.getElementById('auth-modal')) closeAuthModal(); 
            if (e.target == document.getElementById('terms-modal')) closeTermsModal(); 
        };
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closeWork(); closeCoffeeModal(); closeAuthModal(); closeTermsModal(); } });
    </script>
</body>
</html>