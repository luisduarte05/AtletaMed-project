<?php
session_start();
require 'conexao.php'; // Ligação à base de dados

if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 3) {
    header("Location: login.php");
    exit;
}

// 1. Descobrir qual é a equipa deste treinador
$id_equipa_treinador = null;
$total_aptos = 0;
$total_inaptos = 0;
$lista_atletas = [];

// Variáveis para os minutos
$minutos_treino = 0;
$minutos_jogo = 0;
$minutos_totais = 0;

try {
    // Puxa o ID da equipa do treinador logado
    $stmt_treinador = $conn->prepare("SELECT id_equipa FROM Treinador WHERE id_utilizador = :id_user");
    $stmt_treinador->execute([':id_user' => $_SESSION['id_utilizador']]);
    $result_treinador = $stmt_treinador->fetch(PDO::FETCH_ASSOC);
    
    if ($result_treinador && $result_treinador['id_equipa']) {
        $id_equipa_treinador = $result_treinador['id_equipa'];

        // 2. Contar os APTOS desta equipa
        $stmt_aptos = $conn->prepare("SELECT COUNT(*) FROM Atleta WHERE id_equipa = :id_equipa AND estado_clinico = 'Apto'");
        $stmt_aptos->execute([':id_equipa' => $id_equipa_treinador]);
        $total_aptos = $stmt_aptos->fetchColumn();

        // 3. Contar os INAPTOS desta equipa
        $stmt_inaptos = $conn->prepare("SELECT COUNT(*) FROM Atleta WHERE id_equipa = :id_equipa AND estado_clinico = 'Inapto'");
        $stmt_inaptos->execute([':id_equipa' => $id_equipa_treinador]);
        $total_inaptos = $stmt_inaptos->fetchColumn();

        // 4. Buscar a lista de atletas para a tabela
        $stmt_atletas = $conn->prepare("
            SELECT u.nome, a.estado_clinico, a.posicao
            FROM Atleta a
            JOIN Utilizador u ON a.id_utilizador = u.id_utilizador
            WHERE a.id_equipa = :id_equipa
            ORDER BY a.estado_clinico DESC, u.nome ASC
        ");
        $stmt_atletas->execute([':id_equipa' => $id_equipa_treinador]);
        $lista_atletas = $stmt_atletas->fetchAll(PDO::FETCH_ASSOC);
        
        // 5. Calcular os Minutos Totais da Época para este Treinador
        $stmt_minutos = $conn->prepare("
            SELECT tipo_sessao, SUM(minutos) as total_minutos 
            FROM Exposicao_Fisica 
            WHERE id_treinador = :id_user 
            GROUP BY tipo_sessao
        ");
        $stmt_minutos->execute([':id_user' => $_SESSION['id_utilizador']]);
        $resultados_minutos = $stmt_minutos->fetchAll(PDO::FETCH_ASSOC);

        foreach ($resultados_minutos as $row) {
            // Se for jogo, soma aos jogos. Tudo o resto (Treino, fisico, etc) soma aos treinos
            if (strtolower($row['tipo_sessao']) == 'jogo') {
                $minutos_jogo += $row['total_minutos'];
            } else {
                $minutos_treino += $row['total_minutos'];
            }
        }
        $minutos_totais = $minutos_treino + $minutos_jogo;

        // 6. Calcular a Carga Semanal (Duração das sessões das últimas 4 semanas)
        $carga_semanal = [0, 0, 0, 0]; // [Semana-3, Semana-2, Semana-1, Semana Atual]
        
        $stmt_carga = $conn->prepare("
            SELECT data_sessao, MAX(minutos) as minutos 
            FROM Exposicao_Fisica 
            WHERE id_treinador = :id_user AND data_sessao >= DATE_SUB(CURRENT_DATE, INTERVAL 28 DAY)
            GROUP BY data_sessao, tipo_sessao
        ");
        $stmt_carga->execute([':id_user' => $_SESSION['id_utilizador']]);
        $registos_carga = $stmt_carga->fetchAll(PDO::FETCH_ASSOC);

        $hoje = new DateTime();
        foreach ($registos_carga as $reg) {
            $data_sessao = new DateTime($reg['data_sessao']);
            $dias_diferenca = $hoje->diff($data_sessao)->days;

            if ($dias_diferenca <= 7) {
                $carga_semanal[3] += $reg['minutos']; 
            } elseif ($dias_diferenca <= 14) {
                $carga_semanal[2] += $reg['minutos']; 
            } elseif ($dias_diferenca <= 21) {
                $carga_semanal[1] += $reg['minutos']; 
            } elseif ($dias_diferenca <= 28) {
                $carga_semanal[0] += $reg['minutos']; 
            }
        }
    }
    

} catch (PDOException $e) {
    // Falha silenciosa para não quebrar o layout
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title data-i18n="title_page_treinador">Dashboard Treinador | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li class="active"><a href="treinador.php" data-i18n="side_overview">👁️ Visão Geral</a></li>
            <li><a href="plantel.php" data-i18n="side_my_squad">📋 O meu plantel</a></li>
            <li><a href="registar_treino.php" data-i18n="side_reg_training">⚽ Registar sessão</a></li>
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            <li><a href="estatisticas_treinador.php" data-i18n="side_stats">📊 Estatísticas</a></li>
            <li><a href="comparar_treinador.php" data-i18n="side_compare">⚖️ Comparar</a></li>
            <li style="margin-top: 60px;">
                <a href="logout.php" class="link-sair" data-i18n="side_logout">🚪 Sair</a>
            </li>
        </ul>
    </aside>

    <main class="main-dashboard">
        <header class="top-header" style="display: flex; justify-content: flex-end; position: relative;">
            <select id="language-select" style="margin-right: 25px; padding: 5px 10px; border-radius: 8px; background-color: #1e293b; color: #f8fafc; border: 1px solid #334155; cursor: pointer; font-weight: bold; outline: none;">
                <option value="pt">🇵🇹 PT</option>
                <option value="en">🇬🇧 EN</option>
            </select>
            <div class="user-profile-wrapper" style="position: relative;">
                <div class="user-icons" onclick="toggleMenu()" style="cursor: pointer; display: flex; align-items: center;">
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="perfil_treinador">Treinador</span>
                    <div class="icon-circle">👤</div>
                </div>
                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_treinador">Treinador</span>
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
                            <span style="font-weight: bold;" data-i18n="dropdown_logout">Logout</span>
                        </div>
                    </a>
                </div>
            </div>
        </header>
        
        <div class="welcome-section" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
            <h1 class="welcome-text">
                <span data-i18n="welcome_mister">Olá, Mister</span> <?php echo htmlspecialchars($_SESSION['nome']); ?>!
            </h1>
        
            <a href="registar_treino.php" class="btn" style="background-color: var(--cor-btn-registar); color: white; display: flex; align-items: center; gap: 8px; text-decoration: none;">
                <span>✎</span> <span data-i18n="btn_registar_treino">Registar nova sessão</span>
            </a>
        </div>
        
        <section class="stats-container">
            <div class="card">
                <h3 data-i18n="title_evolucao_carga">Evolução Semanal da Carga</h3>
                <div style="position: relative; height: 120px; width: 100%;">
                    <canvas id="chartCargaTreinador"></canvas>
                </div>
            </div>
            <div class="card">
                <h3 data-i18n="title_estado_plantel">Estado do Plantel</h3>
                <p>
                    <span class="status-dot status-apto"></span> 
                    <?php echo $total_aptos; ?> <span data-i18n="status_fit">Aptos</span>
                </p>
                <p>
                    <span class="status-dot status-nao-apto"></span> 
                    <?php echo $total_inaptos; ?> <span data-i18n="status_not_fit">Inaptos</span>
                </p>
            </div>
            <div class="card">
                <h3 style="margin-bottom: 10px;" data-i18n="title_minutos_totais">Minutos Totais da Época</h3>
                
                <span class="big-number" style="display: block; margin-bottom: 15px;"><?php echo $minutos_totais; ?></span>
                <div style="display: flex; justify-content: space-between; border-top: 1px solid #eee; padding-top: 15px;">
                    <div style="text-align: center; width: 50%; border-right: 1px solid #eee;">
                        <span style="font-size: 12px; color: gray; text-transform: uppercase; font-weight: bold;" data-i18n="label_treinos">Treinos</span>
                        <p style="font-weight: bold; color: var(--cor-azul-sidebar); font-size: 18px; margin-top: 5px;">
                            <?php echo $minutos_treino; ?> <span style="font-size: 12px; font-weight: normal;">min</span>
                        </p>
                    </div>
                    
                    <div style="text-align: center; width: 50%;">
                        <span style="font-size: 12px; color: gray; text-transform: uppercase; font-weight: bold;" data-i18n="label_jogos">Jogos</span>
                        <p style="font-weight: bold; color: var(--cor-btn-registar); font-size: 18px; margin-top: 5px;">
                            <?php echo $minutos_jogo; ?> <span style="font-size: 12px; font-weight: normal;">min</span>
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="atleta-table-container">
            <h3 data-i18n="title_lista_atletas">Lista de Atletas do Plantel</h3>
            <table>
                <thead>
                    <tr>
                        <th data-i18n="th_nome_atleta">Atleta</th>
                        <th style="text-align: center;" data-i18n="th_status">Status</th>
                        <th style="text-align: center;" data-i18n="th_posicao">Posição</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($lista_atletas) > 0): ?>
                        <?php foreach($lista_atletas as $atleta): ?>
                            <tr>
                                <td style="font-weight: bold;"><?php echo htmlspecialchars($atleta['nome']); ?></td>
                                <td style="text-align: center; color: <?php echo $atleta['estado_clinico'] === 'Apto' ? 'var(--cor-verde-status)' : 'var(--cor-vermelho-status)'; ?>; font-weight: bold;" 
                                    data-i18n="<?php echo $atleta['estado_clinico'] === 'Apto' ? 'status_fit' : 'status_not_fit'; ?>">
                                    <?php echo htmlspecialchars($atleta['estado_clinico']); ?>
                                </td>
                                <td style="text-align: center; color: #666;" 
                                    data-i18n="<?php 
                                        echo ($atleta['posicao'] === 'Avançado') ? 'opt_avancado' : 
                                             (($atleta['posicao'] === 'Médio') ? 'opt_medio' : 
                                             (($atleta['posicao'] === 'Defesa') ? 'opt_defesa' : 
                                             (($atleta['posicao'] === 'Guarda-Redes') ? 'opt_guarda_redes' : ''))); 
                                    ?>">
                                    <?php echo htmlspecialchars($atleta['posicao'] ?? '--'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" style="text-align: center; padding: 40px 20px; color: var(--cor-texto-secundario);">
                                <div style="font-size: 24px; margin-bottom: 10px;">📋</div>
                                <strong data-i18n="txt_aguardar_plantel">A aguardar dados do plantel</strong><br>
                                <span style="font-size: 14px;" data-i18n="txt_sub_aguardar_plantel">Os atletas associados a esta equipa aparecerão aqui.</span>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    </main>
    <script src="tradutor.js?v=2"></script>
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
    <script>
        // Inicialização do Gráfico de Carga Semanal (Treinador)
        document.addEventListener("DOMContentLoaded", function() {
            const ctxCarga = document.getElementById('chartCargaTreinador');
            
            if (ctxCarga) {
                new Chart(ctxCarga, {
                    type: 'line', 
                    data: {
                        labels: ['Semana 1', 'Semana 2', 'Semana 3', 'Semana 4'],
                        datasets: [{
                            label: 'Carga Total (Minutos)',
                            data: <?php echo json_encode($carga_semanal ?? [0, 0, 0, 0]); ?>, 
                            borderColor: '#42E2D3',
                            backgroundColor: 'rgba(66, 226, 211, 0.2)',
                            borderWidth: 3,
                            tension: 0.4, 
                            fill: true,   
                            pointBackgroundColor: '#1C295A', 
                            pointRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false 
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                suggestedMax: 100, 
                                grid: {
                                    color: '#f0f0f0'
                                }
                            },
                            x: {
                                grid: {
                                    display: false 
                                }
                            }
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>