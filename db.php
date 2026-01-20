<?php
/**
 * Configuração de Conexão MySQL
 */
$host = 'sql204.infinityfree.com';
$db   = 'if0_40949511_portfolio_db';
$user = 'if0_40949511';
$pass = 'Gdml22052007';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $user, $pass);
    // Configura para lançar exceções em caso de erro
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Erro na ligação ao banco de dados: " . $e->getMessage());
}
?>