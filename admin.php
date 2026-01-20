<?php
/**
 * ADMIN - Upload de Projetos
 * Extração automática de EXIF para fotos
 */
require_once 'db.php';

$mensagem = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $titulo = $_POST['titulo'];
    $descricao = $_POST['descricao'];
    $tipo = $_POST['tipo'];
    $categoria = $_POST['categoria'];
    
    // Upload do Ficheiro
    $target_dir = "uploads/";
    if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
    
    $file_name = time() . "_" . basename($_FILES["arquivo"]["name"]);
    $target_file = $target_dir . $file_name;
    
    if (move_uploaded_file($_FILES["arquivo"]["tmp_name"], $target_file)) {
        
        $metadata = "";
        
        // Se for foto, extraímos os dados técnicos (A "mágica" da engenharia)
        if ($tipo == 'foto') {
            $exif = @exif_read_data($target_file);
            $meta_array = [
                'camera' => $exif['Model'] ?? 'N/A',
                'iso' => $exif['ISOSpeedRatings'] ?? 'N/A',
                'shutter' => $exif['ExposureTime'] ?? 'N/A',
                'lens' => $exif['FocalLength'] ?? 'N/A'
            ];
            $metadata = json_encode($meta_array);
        } else {
            // Se for vídeo, podes definir metadados manuais ou de software
            $meta_array = [
                'software' => 'Premiere Pro',
                'fps' => '24fps',
                'res' => '4K'
            ];
            $metadata = json_encode($meta_array);
        }

        // Guardar na Base de Dados
        $sql = "INSERT INTO projetos (titulo, descricao, tipo, url_arquivo, categoria, metadata) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([$titulo, $descricao, $tipo, $target_file, $categoria, $metadata])) {
            $mensagem = "Projeto enviado com sucesso!";
        }
    } else {
        $mensagem = "Erro ao carregar o ficheiro.";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-pt">
<head>
    <meta charset="UTF-8">
    <title>Admin | Upload de Memórias</title>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono&display=swap" rel="stylesheet">
    <style>
        body { background: #0a0a0a; color: #fff; font-family: 'JetBrains Mono', monospace; padding: 50px; }
        .form-container { max-width: 500px; margin: 0 auto; border: 1px solid #333; padding: 30px; }
        input, textarea, select { width: 100%; margin-bottom: 20px; background: #111; border: 1px solid #333; color: #fff; padding: 10px; box-sizing: border-box; }
        button { background: #00ffcc; color: #000; border: none; padding: 15px; width: 100%; cursor: pointer; font-weight: bold; }
        .msg { color: #00ffcc; margin-bottom: 20px; text-align: center; }
    </style>
</head>
<body>
    <div class="form-container">
        <h2>// novo_projeto.exe</h2>
        <?php if($mensagem) echo "<p class='msg'>$mensagem</p>"; ?>
        <form method="POST" enctype="multipart/form-data">
            <input type="text" name="titulo" placeholder="TÍTULO DO PROJETO" required>
            <textarea name="descricao" placeholder="FRASE NOSTÁLGICA / DESCRIÇÃO" rows="4"></textarea>
            <select name="tipo">
                <option value="foto">FOTOGRAFIA</option>
                <option value="video">VÍDEO</option>
            </select>
            <input type="text" name="categoria" placeholder="CATEGORIA (ex: Urbano, H2O)">
            <input type="file" name="arquivo" required>
            <button type="submit">EXECUTAR_UPLOAD_</button>
        </form>
        <br>
        <a href="index.php" style="color: #666; font-size: 0.8rem; text-decoration: none;">< VOLTAR AO SITE</a>
    </div>
</body>
</html>
