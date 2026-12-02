<?php
$host = 'estga-dev.ua.pt';
$dbname = 'paw-2026-grc';
$username = 'paw-2026-grc';
$password = 'EvyU9Bgpf5NUYjZ$'; 

try {

    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
} catch(PDOException $e) {
    echo "Erro na ligação à base de dados: " . $e->getMessage();
}
?>