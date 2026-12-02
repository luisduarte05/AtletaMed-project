<?php
session_start();
require 'conexao.php';

// Proteção: Só entra se for Diretor Técnico
if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 2) {
    header("Location: login.php");
    exit;
}

// Se não houver ID da equipa no URL, recambiá-lo para trás
if (!isset($_GET['id'])) {
    header("Location: dashboard_diretor.php");
    exit;
}

$id_equipa = $_GET['id'];
$id_clube = $_SESSION['id_clube'];

try {
    // 1. Ir buscar os dados da Equipa (com segurança para garantir que pertence ao clube dele)
    $stmt_equipa = $conn->prepare("
        SELECT e.nome_equipa, e.escalao,
               (SELECT u.nome FROM Treinador t JOIN Utilizador u ON t.id_utilizador = u.id_utilizador WHERE t.id_equipa = e.id_equipa LIMIT 1) as nome_treinador
        FROM Equipa e
        WHERE e.id_equipa = :id_equipa AND e.id_clube = :id_clube
    ");
    $stmt_equipa->bindParam(':id_equipa', $id_equipa);
    $stmt_equipa->bindParam(':id_clube', $id_clube);
    $stmt_equipa->execute();
    $equipa_info = $stmt_equipa->fetch(PDO::FETCH_ASSOC);

    // Se o diretor tentar cuscar o ID de uma equipa de outro clube, dá erro
    if (!$equipa_info) {
        die("Erro de Segurança: Esta equipa não existe ou não pertence à sua instituição.");
    }

    // 2. Buscar os atletas que pertencem a esta equipa
    $stmt_atletas = $conn->prepare("
        SELECT u.nome, a.posicao, a.estado_clinico
        FROM Atleta a
        JOIN Utilizador u ON a.id_utilizador = u.id_utilizador
        WHERE a.id_equipa = :id_equipa
        ORDER BY u.nome ASC
    ");
    $stmt_atletas->bindParam(':id_equipa', $id_equipa);
    $stmt_atletas->execute();
    $lista_atletas = $stmt_atletas->fetchAll(PDO::FETCH_ASSOC);

} catch(PDOException $e) {
    die("Erro na base de dados: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plantel | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li class="active"><a href="dashboard_diretor.php">📊 Visão Global (Clube)</a></li>
            <li style="margin-top: 60px;">
                <a href="logout.php" class="link-sair">🚪 Sair</a>
            </li>
        </ul>
    </aside>

    <main class="main-dashboard">
    <header class="top-header" style="display: flex; justify-content: flex-end; align-items: center; position: relative;">
            
            <select id="language-select" style="margin-right: 25px; padding: 5px 10px; border-radius: 8px; background-color: #1e293b; color: #f8fafc; border: 1px solid #334155; cursor: pointer; font-weight: bold; outline: none;">
                <option value="pt">🇵🇹 PT</option>
                <option value="en">🇬🇧 EN</option>
            </select>

            <div class="user-profile-wrapper" style="position: relative;">
                <div class="user-icons" onclick="toggleMenu()" style="cursor: pointer; display: flex; align-items: center;">
                    <span style="font-weight: bold; margin-right: 15px;">Olá, <?php echo htmlspecialchars($_SESSION['nome']); ?></span>
                    <div class="icon-circle">👤</div>
                </div>
                
                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_diretor">Diretor Técnico</span>
                        </div>
                        <span onclick="toggleMenu()" style="cursor: pointer; color: #94a3b8; font-size: 18px; line-height: 1;">✕</span>
                    </div>
                    
                    <a href="info_conta.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span style="font-size: 18px;">📋</span>
                            <span style="font-weight: bold;" data-i18n="dropdown_info_conta">Informação da conta</span>
                        </div>
                        <span style="color: #64748b;">></span>
                    </a>
                    
                    <a href="alterar_pass.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span style="font-size: 18px;">🔒</span>
                            <span style="font-weight: bold;" data-i18n="dropdown_alterar_pass">Alterar palavra passe</span>
                        </div>
                        <span style="color: #64748b;">></span>
                    </a>
                    
                    <a href="logout.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #ef4444; font-size: 14px; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span style="font-size: 18px;">🚪</span>
                            <span style="font-weight: bold;" data-i18n="dropdown_logout">Sair</span>
                        </div>
                    </a>
                </div>
            </div>
        </header>
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div>
                <h1 class="welcome-text" style="margin-bottom: 5px;">
                    Plantel: <?php echo htmlspecialchars($equipa_info['nome_equipa'] . ' (' . $equipa_info['escalao'] . ')'); ?>
                </h1>
                <p style="color: var(--cor-texto-secundario); font-size: 14px;">
                    Treinador Responsável: <strong><?php echo $equipa_info['nome_treinador'] ? htmlspecialchars($equipa_info['nome_treinador']) : 'Sem treinador atribuído'; ?></strong>
                </p>
            </div>
            
            <a href="dashboard_diretor.php" class="btn" style="background-color: var(--cor-cinza-fundo); color: #333; border: 1px solid #ddd; text-decoration: none;">← Voltar à Visão Global</a>
        </div>

        <section class="atleta-table-container">
            <h3>Lista de Atletas do Plantel</h3>
            
            <table>
                <thead>
                    <tr>
                        <th style="width: 50px;">Nº</th>
                        <th>Nome do Atleta</th>
                        <th>Posição</th>
                        <th style="text-align: center;">Estado Clínico</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($lista_atletas) > 0): ?>
                        <?php foreach($lista_atletas as $index => $atleta): ?>
                            <tr>
                                <td style="color: #999;"><?php echo $index + 1; ?></td>
                                <td style="font-weight: bold;"><?php echo htmlspecialchars($atleta['nome']); ?></td>
                                <td><?php echo $atleta['posicao'] ? htmlspecialchars($atleta['posicao']) : '--'; ?></td>
                                <td style="text-align: center; color: <?php echo $atleta['estado_clinico'] == 'Apto' ? 'var(--cor-verde-status)' : 'var(--cor-vermelho-status)'; ?>; font-weight: bold;">
                                    <?php echo htmlspecialchars($atleta['estado_clinico']); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 40px 20px; color: var(--cor-texto-secundario);">
                                <div style="font-size: 24px; margin-bottom: 10px;">📋</div>
                                <strong>Esta equipa ainda não tem atletas associados.</strong>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
        
        </main>
    <script>
        function toggleMenu() {
            const menu = document.getElementById("perfilDropdown");
            if (menu.style.display === "block") {
                menu.style.display = "none";
            } else {
                menu.style.display = "block";
            }
        }
        window.onclick = function(event) {
            if (!event.target.closest('.user-profile-wrapper')) {
                const dropdown = document.getElementById("perfilDropdown");
                if (dropdown && dropdown.style.display === "block") {
                    dropdown.style.display = "none";
                }
            }
        }
    </script>
    <script src="tradutor.js"></script>
</body>
</html>