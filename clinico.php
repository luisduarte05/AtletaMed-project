<?php
session_start();
require 'conexao.php'; 

// Verifica se o utilizador não está logado ou se não é um Clínico (perfil 4)
if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 4) {
    header("Location: login.php");
    exit;
}

$id_clube = $_SESSION['id_clube'];

$total_aptos = 0;
$total_inaptos = 0;
$registos_recentes = [];

try {
    // 1. Contar Aptos no clube
    $stmt_aptos = $conn->prepare("SELECT COUNT(*) FROM Atleta a JOIN Utilizador u ON a.id_utilizador = u.id_utilizador WHERE u.id_clube = :id_clube AND a.estado_clinico = 'Apto'");
    $stmt_aptos->execute([':id_clube' => $id_clube]);
    $total_aptos = $stmt_aptos->fetchColumn();

    // 2. Contar Inaptos no clube
    $stmt_inaptos = $conn->prepare("SELECT COUNT(*) FROM Atleta a JOIN Utilizador u ON a.id_utilizador = u.id_utilizador WHERE u.id_clube = :id_clube AND a.estado_clinico = 'Inapto'");
    $stmt_inaptos->execute([':id_clube' => $id_clube]);
    $total_inaptos = $stmt_inaptos->fetchColumn();

    // 3. Buscar os registos clínicos recentes (Lesões + Doenças ordenados por data mais recente)
    $stmt_recentes = $conn->prepare("
        SELECT u.nome, a.estado_clinico, rl.data_lesao AS data_registo, 'Lesão' AS tipo
        FROM Registo_Lesao rl
        JOIN Utilizador u ON rl.id_atleta = u.id_utilizador
        JOIN Atleta a ON a.id_utilizador = u.id_utilizador
        WHERE u.id_clube = :id_clube

        UNION

        SELECT u.nome, a.estado_clinico, rd.data_doenca AS data_registo, 'Doença' AS tipo
        FROM Registo_Doenca rd
        JOIN Utilizador u ON rd.id_atleta = u.id_utilizador
        JOIN Atleta a ON a.id_utilizador = u.id_utilizador
        WHERE u.id_clube = :id_clube

        ORDER BY data_registo DESC
        LIMIT 10
    ");
    $stmt_recentes->execute([':id_clube' => $id_clube]);
    $registos_recentes = $stmt_recentes->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Visão Geral Clínico | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li class="active"><a href="clinico.php" data-i18n="side_overview">👁️ Visão Geral</a></li>
            <li><a href="atletas_inaptos.php" data-i18n="side_unfit">🤕 Atletas Inaptos</a></li>
            <li><a href="registo_lesao.php" data-i18n="side_reg_injury">🦴 Registar lesão</a></li>
            <li><a href="registo_doenca.php" data-i18n="side_reg_illness">🦠 Registar doença</a></li>
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            <li><a href="estatisticas_globais.php" data-i18n="side_stats">📊 Estatísticas</a></li>
            <li><a href="comparar.php" data-i18n="side_compare">⚖️ Comparar</a></li>
            <li style="margin-top: 60px;">
                <a href="logout.php" class="link-sair" data-i18n="side_logout">🚪 Sair</a>
            </li>
        </ul>
    </aside>

    <main class="main-dashboard">
        <header class="top-header" style="display: flex; justify-content: flex-end; position: relative; margin-bottom: 20px;">
            
            <select id="language-select" style="margin-right: 25px; padding: 5px 10px; border-radius: 8px; background-color: #1e293b; color: #f8fafc; border: 1px solid #334155; cursor: pointer; font-weight: bold; outline: none;">
                <option value="pt">🇵🇹 PT</option>
                <option value="en">🇬🇧 EN</option>
            </select>
            
            <div class="user-profile-wrapper" style="position: relative;">
                <div class="user-icons" onclick="toggleMenu()" style="cursor: pointer; display: flex; align-items: center;">
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="perfil_clinico">Clínico</span>
                    <div class="icon-circle">👤</div>
                </div>

                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_profissional_saude">Profissional de saúde</span>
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
        
        <div class="welcome-section" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
            <h1 class="welcome-text">
                <span data-i18n="hello">Olá, </span>Dr(a). <?php echo htmlspecialchars($_SESSION['nome']); ?>!
            </h1>
        
            <div style="display: flex; gap: 15px;">
                <a href="registo_lesao.php" class="btn" style="background-color: var(--cor-vermelho-status); color: white; display: flex; align-items: center; gap: 8px; text-decoration: none;">
                    <span>➕</span> <span data-i18n="btn_new_injury">Nova Lesão</span>
                </a>
                <a href="registo_doenca.php" class="btn" style="background-color: var(--cor-btn-registar); color: white; display: flex; align-items: center; gap: 8px; text-decoration: none;">
                    <span>➕</span> <span data-i18n="btn_new_illness">Nova Doença</span>
                </a>
            </div>
        </div>
        
        <section class="stats-container">
            <div class="card">
                <h3 data-i18n="card_status_squad">Estado Geral do Plantel</h3>
                
                <p>
                    <span class="status-dot status-apto"></span> 
                    <strong style="font-size: 16px;"><?php echo $total_aptos; ?></strong> 
                    <span data-i18n="opt_aptos">Aptos</span>
                </p>
                
                <p>
                    <span class="status-dot status-nao-apto"></span> 
                    <strong style="font-size: 16px;"><?php echo $total_inaptos; ?></strong> 
                    <span data-i18n="opt_nao_aptos">Inaptos</span>
                </p>
                
            </div>
        </section>

        <section class="atleta-table-container">
            <h3 data-i18n="table_recent_followup">Acompanhamento Clínico Recente</h3>
            <table>
                <thead>
                    <tr>
                        <th data-i18n="table_athlete">Atleta</th>
                        <th data-i18n="table_status">Estado Clínico</th>
                        <th data-i18n="table_last_reg">Último Registo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($registos_recentes) > 0): ?>
                        <?php foreach ($registos_recentes as $registo): ?>
                            <?php 
                                $chave_estado = ($registo['estado_clinico'] === 'Apto') ? 'status_fit' : 'status_unfit';
                                $chave_tipo = ($registo['tipo'] === 'Lesão') ? 'status_injury' : 'status_illness';
                            ?>
                            <tr>
                                <td style="font-weight: bold;"><?php echo htmlspecialchars($registo['nome']); ?></td>
                                <td>
                                    <span style="color: <?php echo $registo['estado_clinico'] === 'Apto' ? 'var(--cor-verde-status)' : 'var(--cor-vermelho-status)'; ?>; font-weight: bold;" data-i18n="<?php echo $chave_estado; ?>">
                                        <?php echo htmlspecialchars($registo['estado_clinico']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo $registo['data_registo'] ? date('d/m/Y', strtotime($registo['data_registo'])) : '--'; ?> 
                                    <span style="color: var(--cor-texto-secundario); font-size: 13px;">
                                        (<span data-i18n="<?php echo $chave_tipo; ?>"><?php echo $registo['tipo']; ?></span>)
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                         <?php else: ?>
                        <tr>
                            <td colspan="3" style="text-align: center; padding: 30px; color: var(--cor-texto-secundario);">
                                <em data-i18n="no_records">Ainda não efetuou nenhum registo clínico.</em>
                            </td>
                        </tr>
                    <?php endif; ?>   
                </tbody>
            </table>
        </section>
    </main>
    <script src="tradutor.js"></script>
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