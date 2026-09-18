<?php
/** PROTOCOLO LACERDA v8.0 // CANCELAR AVISOS */
require_once __DIR__ . '/db.php';

$token = $_GET['t'] ?? '';
$ok = false; $email = '';

if ($token !== '') {
    try {
        $st = $pdo->prepare("SELECT email FROM subscribers WHERE token = ?");
        $st->execute([$token]);
        $email = $st->fetchColumn();
        if ($email) {
            $pdo->prepare("UPDATE subscribers SET ativo = 0 WHERE token = ?")->execute([$token]);
            $ok = true;
        }
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cancelar Avisos // <?php echo htmlspecialchars(SITE_NAME); ?></title>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@300;400;700&family=Cormorant+Garamond:ital,wght@1,500&display=swap" rel="stylesheet">
<style>
:root{--bg:#05070a;--border:#1a1f26;--highlight:#00ffcc;--accent:#ff3333}
*{margin:0;padding:0;box-sizing:border-box}
body{background:var(--bg);color:#e0e6ed;font-family:'JetBrains Mono',monospace;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:25px}
body::before{content:"";position:fixed;inset:0;background-image:radial-gradient(var(--border) 1px,transparent 1px);background-size:50px 50px;opacity:.3;z-index:-1}
.box{background:rgba(10,12,16,.9);border:1px solid var(--border);border-top:4px solid <?php echo $ok ? 'var(--accent)' : 'var(--highlight)'; ?>;padding:45px;max-width:520px;width:100%;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.7)}
h1{font-family:'Cormorant Garamond',serif;font-style:italic;font-size:2.2rem;color:#fff;margin-bottom:14px}
p{font-size:.78rem;color:#8b96a3;line-height:1.8;letter-spacing:1px}
.tag{font-size:.55rem;letter-spacing:4px;color:<?php echo $ok ? 'var(--accent)' : 'var(--highlight)'; ?>;text-transform:uppercase;margin-bottom:22px;border-bottom:1px dashed var(--border);padding-bottom:12px}
a.btn{display:inline-block;margin-top:28px;border:1px solid #333;color:#888;padding:13px 26px;text-decoration:none;font-size:.65rem;letter-spacing:2px;text-transform:uppercase;transition:.3s}
a.btn:hover{border-color:var(--highlight);color:var(--highlight)}
b{color:#fff;font-weight:400}
</style>
</head>
<body>
<div class="box">
  <div class="tag">SYS_SUBSCRIPTION // <?php echo $ok ? 'LINK_TERMINATED' : 'TOKEN_ERROR'; ?></div>
  <?php if ($ok): ?>
    <h1>Sinal desligado</h1>
    <p>O endereco <b><?php echo htmlspecialchars($email); ?></b> foi removido da lista de avisos.<br>Nao vais receber mais nenhuma transmissao.</p>
  <?php else: ?>
    <h1>Token invalido</h1>
    <p>Nao encontramos esta inscricao no sistema.<br>O link pode ter expirado ou ja foi usado.</p>
  <?php endif; ?>
  <a class="btn" href="<?php echo htmlspecialchars(SITE_URL); ?>">&laquo; Voltar ao portfolio</a>
</div>
</body>
</html>
