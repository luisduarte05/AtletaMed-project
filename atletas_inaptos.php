<?php
session_start();
require 'conexao.php';

if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 4) {
    header("Location: login.php");
    exit;
}

$id_clube = $_SESSION['id_clube'];
$lista_inaptos = [];

try {
    $stmt = $conn->prepare("
        SELECT 
            u.nome,
            a.estado_clinico,
            rl.zona_corpo AS motivo,
            rl.data_lesao AS data_registo,
            -- A MAGIA AQUI: Soma os dias estimados à data da lesão!
            DATE_ADD(rl.data_lesao, INTERVAL rl.dias_paragem_estimados DAY) AS data_regresso,
            'Lesão' AS tipo
        FROM Atleta a
        JOIN Utilizador u ON a.id_utilizador = u.id_utilizador
        LEFT JOIN Registo_Lesao rl ON rl.id_atleta = a.id_utilizador AND rl.estado_lesao = 'Ativa'
        WHERE u.id_clube = :id_clube AND a.estado_clinico = 'Inapto' AND rl.id_registo IS NOT NULL

        UNION

        SELECT 
            u.nome,
            a.estado_clinico,
            rd.sistema_organico AS motivo,
            rd.data_doenca AS data_registo,
            -- A MAGIA AQUI: Soma os dias estimados à data da doença!
            DATE_ADD(rd.data_doenca, INTERVAL rd.dias_paragem_estimados DAY) AS data_regresso,
            'Doença' AS tipo
        FROM Atleta a
        JOIN Utilizador u ON a.id_utilizador = u.id_utilizador
        LEFT JOIN Registo_Doenca rd ON rd.id_atleta = a.id_utilizador AND rd.estado_doenca = 'Ativa'
        WHERE u.id_clube = :id_clube AND a.estado_clinico = 'Inapto' AND rd.id_registo IS NOT NULL

        ORDER BY data_regresso ASC
    ");
    $stmt->bindParam(':id_clube', $id_clube);
    $stmt->execute();
    $lista_inaptos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Atletas Inaptos | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li><a href="clinico.php" data-i18n="side_overview">👁️ Visão Geral</a></li>
            <li class="active"><a href="atletas_inaptos.php" data-i18n="side_unfit">🤕 Atletas Inaptos</a></li>
            <li><a href="registo_lesao.php" data-i18n="side_reg_injury">🦴 Registar lesão</a></li>
            <li><a href="registo_doenca.php" data-i18n="side_reg_illness">🦠 Registar doença</a></li>
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            <li><a href="estatisticas_globais.php" data-i18n="side_stats">📊 Estatísticas</a></li>
            <li><a href="comparar.php" data-i18n="side_compare">⚖️ Comparar</a></li>
            <li style="margin-top: 60px;">
                <a href="index.html" class="link-sair" data-i18n="side_logout">🚪 Sair</a>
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
                    <!-- AQUI ESTÁ A CORREÇÃO: Apenas a etiqueta perfil_clinico isolada! -->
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

        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
            <h1 class="welcome-text" style="margin-bottom: 0;" data-i18n="title_dept_unfit">Departamento Médico: Inaptos</h1>
        </div>

        <section class="atleta-table-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 data-i18n="subtitle_recovery">Atletas em Recuperação</h3>
                
                <select id="filtro-inaptos" onchange="filtrarTabelaInaptos()" class="form-select" style="width: 250px; padding: 8px 15px;">
                    <option value="todos" selected data-i18n="opt_todos">Todos</option>
                    <option value="lesoes" data-i18n="filter_injuries">Lesões</option>
                    <option value="doencas" data-i18n="filter_illnesses">Doenças</option>
                </select>
            </div>

            <table>
                <thead>
                    <tr>
                        <th data-i18n="table_athlete">Atleta</th>
                        <th data-i18n="table_reason">Motivo Clínico</th>
                        <th data-i18n="table_date">Data do Registo</th>
                        <th data-i18n="table_return">Previsão de Regresso</th>
                        </tr>
                </thead>
                <tbody>
                    <?php if (count($lista_inaptos) > 0): ?>
                        <?php foreach ($lista_inaptos as $atleta): ?>
                            <?php 
                                $tipo_filtro = ($atleta['tipo'] === 'Lesão') ? 'lesoes' : 'doencas'; 
                            ?>
                            <tr class="linha-inapto" data-tipo="<?php echo $tipo_filtro; ?>">
                                <td style="font-weight: bold;"><?php echo htmlspecialchars($atleta['nome']); ?></td>
                                <td>
                                    <?php if ($atleta['tipo'] === 'Lesão'): ?>
                                        🦴 Lesão — <?php echo htmlspecialchars($atleta['motivo'] ?? '--'); ?>
                                    <?php else: ?>
                                        🦠 Doença — <?php echo htmlspecialchars($atleta['motivo'] ?? '--'); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $atleta['data_registo'] ? date('d/m/Y', strtotime($atleta['data_registo'])) : '--'; ?></td>
                                <td><?php echo $atleta['data_regresso'] ? date('d/m/Y', strtotime($atleta['data_regresso'])) : '<span style="color:#94a3b8; font-style:italic;" data-i18n="txt_sem_previsao">Sem previsão</span>'; ?></td>
                                </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 40px; color: var(--cor-texto-secundario);" data-i18n="table_empty">
                                <em>Sem atletas inaptos de momento. 🎉</em>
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

        function filtrarTabelaInaptos() {
            const filtro = document.getElementById("filtro-inaptos").value;
            const linhas = document.querySelectorAll(".linha-inapto");

            linhas.forEach(linha => {
                if (filtro === "todos" || linha.getAttribute("data-tipo") === filtro) {
                    linha.style.display = ""; 
                } else {
                    linha.style.display = "none";
                }
            });
        }
    </script>
    <script src="tradutor.js"></script>
</body>
</html>