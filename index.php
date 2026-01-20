<?php
/**
 * PORTFÓLIO GABRIEL LACERDA
 * Conceito: Engenharia (Lógica) + Fotografia (Nostalgia)
 * Linguagem: PHP 8.x
 */

// 1. Configurações de Conexão (Descomenta quando tiveres o MySQL pronto)

$host = 'sql204.infinityfree.com';
$db   = 'if0_40949511_portfolio_db';
$user = 'if0_40949511';
$pass = 'Gdml22052007';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $user, $pass);
} catch (PDOException $e) {
    // Silencia o erro para a demo ou trata como preferires
}


// 2. Simulação de Dados (Mockup para o Preview funcionar)
$projetos = [
    [
        'id' => 1,
        'titulo' => 'Ruas de Cimento',
        'descricao' => 'A solidão urbana capturada em f/2.8.',
        'tipo' => 'foto',
        'url' => 'https://images.unsplash.com/photo-1514924013411-cbf25faa35bb?q=80&w=1000',
        'meta' => ['camera' => 'Canon EOS R6', 'iso' => '400', 'shutter' => '1/125s', 'lens' => '35mm']
    ],
    [
        'id' => 2,
        'titulo' => 'Equipe H2O - Highlights',
        'descricao' => 'Edição rítmica e color grade melancólico.',
        'tipo' => 'video',
        'url' => 'https://images.unsplash.com/photo-1492691527719-9d1e07e534b4?q=80&w=1000',
        'meta' => ['software' => 'Premiere Pro', 'fps' => '24fps', 'res' => '4K', 'audio' => 'Stereo']
    ],
    [
        'id' => 3,
        'titulo' => 'Luz de Outono',
        'descricao' => 'O que resta quando o sol se põe.',
        'tipo' => 'foto',
        'url' => 'https://images.unsplash.com/photo-1502672260266-1c1ef2d93688?q=80&w=1000',
        'meta' => ['camera' => 'Sony A7III', 'iso' => '800', 'shutter' => '1/60s', 'lens' => '50mm']
    ]
];
?>

<!DOCTYPE html>
<html lang="pt-pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gabriel Lacerda | Portfólio</title>
    
    <!-- Fontes: Serif para Nostalgia, Mono para Engenharia -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,600;1,400&family=JetBrains+Mono:wght@300;400&family=Inter:wght@300;400&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg: #0a0a0a;
            --grid-line: #1a1a1a;
            --text-main: #e0e0e0;
            --text-muted: #666;
            --accent: #00ffcc;
            --serif: 'Cormorant Garamond', serif;
            --mono: 'JetBrains Mono', monospace;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background-color: var(--bg);
            color: var(--text-main);
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* Ruído de Película (Grão) */
        body::before {
            content: "";
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: url('https://grainy-gradients.vercel.app/noise.svg');
            opacity: 0.04;
            pointer-events: none;
            z-index: 9999;
        }

        /* Cabeçalho Minimalista */
        header {
            padding: 40px;
            border-bottom: 1px solid var(--grid-line);
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
        }

        .logo h1 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 1.8rem;
            letter-spacing: -1px;
        }

        .status {
            font-family: var(--mono);
            font-size: 0.65rem;
            color: var(--text-muted);
            text-transform: uppercase;
        }

        /* Grid de Portfólio */
        .portfolio-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(450px, 1fr));
            gap: 1px;
            background-color: var(--grid-line);
            border-bottom: 1px solid var(--grid-line);
        }

        @media (max-width: 768px) {
            .portfolio-container { grid-template-columns: 1fr; }
        }

        .project-card {
            background-color: var(--bg);
            position: relative;
            padding: 30px;
            overflow: hidden;
            min-height: 500px;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            transition: all 0.4s ease;
        }

        .project-image {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            object-fit: cover;
            opacity: 0.5;
            filter: grayscale(100%);
            transition: all 0.6s cubic-bezier(0.23, 1, 0.32, 1);
            z-index: 1;
        }

        .project-card:hover .project-image {
            opacity: 0.8;
            filter: grayscale(0%);
            transform: scale(1.05);
        }

        .project-info {
            position: relative;
            z-index: 2;
            pointer-events: none;
        }

        .project-info h2 {
            font-family: var(--serif);
            font-size: 2.2rem;
            font-style: italic;
            margin-bottom: 10px;
        }

        .project-info p {
            font-size: 0.9rem;
            color: #aaa;
            max-width: 80%;
            margin-bottom: 20px;
        }

        /* Metadata (O lado da Engenharia) */
        .tech-debug {
            font-family: var(--mono);
            font-size: 0.65rem;
            color: var(--accent);
            border: 1px solid rgba(0, 255, 204, 0.2);
            padding: 10px;
            display: inline-block;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(5px);
        }

        .type-label {
            position: absolute;
            top: 30px; right: 30px;
            font-family: var(--mono);
            font-size: 0.6rem;
            letter-spacing: 2px;
            color: var(--text-muted);
            z-index: 2;
        }

        /* Footer */
        footer {
            padding: 60px 40px;
            text-align: center;
        }

        .footer-text {
            font-family: var(--serif);
            font-size: 1.2rem;
            color: var(--text-muted);
        }

        .contact-link {
            display: inline-block;
            margin-top: 20px;
            color: var(--text-main);
            text-decoration: none;
            font-family: var(--mono);
            font-size: 0.8rem;
            border-bottom: 1px solid var(--accent);
            padding-bottom: 5px;
        }
    </style>
</head>
<body>

    <header>
        <div class="logo">
            <p class="status">// gabriel_lacerda.dev.iso</p>
            <h1>Gabriel Lacerda</h1>
        </div>
        <nav>
            <span class="status">v1.0.4 // Jan 2026</span>
        </nav>
    </header>

    <main class="portfolio-container">
        <?php foreach ($projetos as $p): ?>
            <div class="project-card">
                <img src="<?php echo $p['url']; ?>" alt="<?php echo $p['titulo']; ?>" class="project-image">
                
                <span class="type-label">TYPE: <?php echo strtoupper($p['tipo']); ?></span>

                <div class="project-info">
                    <h2><?php echo $p['titulo']; ?></h2>
                    <p><?php echo $p['descricao']; ?></p>
                    
                    <div class="tech-debug">
                        <?php if ($p['tipo'] == 'foto'): ?>
                            [CAM: <?php echo $p['meta']['camera']; ?>] [ISO: <?php echo $p['meta']['iso']; ?>] [S: <?php echo $p['meta']['shutter']; ?>]
                        <?php else: ?>
                            [SOFT: <?php echo $p['meta']['software']; ?>] [FPS: <?php echo $p['meta']['fps']; ?>] [RES: <?php echo $p['meta']['res']; ?>]
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </main>

    <footer>
        <p class="footer-text">"As memórias são algoritmos que o tempo não consegue apagar."</p>
        <a href="mailto:contato@gabriellacerda.com" class="contact-link">INICIAR_CONVERSA_</a>
    </footer>

    <script>
        // Pequena interação de "glitch" no scroll ou hover pode ser adicionada aqui
        console.log("Sistema carregado. Estética nostálgica aplicada.");
    </script>
</body>
</html>