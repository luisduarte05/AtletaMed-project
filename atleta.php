<?php
session_start();
if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 6) {
    header("Location: login.php");
    exit;
}
require 'conexao.php'; // Adicionado para ligar à Base de Dados

$id_atleta = $_SESSION['id_utilizador'];

// Inicializar variáveis
$estado_clinico = 'Apto';
$min_treinos = 0;
$min_jogos = 0;
$ultimos_registos = [];

try {
    // 1. Obter o Estado Clínico do Atleta
    $stmt_estado = $conn->prepare("SELECT estado_clinico FROM Atleta WHERE id_utilizador = :id");
    $stmt_estado->execute([':id' => $id_atleta]);
    $resultado_estado = $stmt_estado->fetchColumn();
    if ($resultado_estado) {
        $estado_clinico = $resultado_estado;
    }

    // 2. Somar os Minutos de Treino
    $stmt_treino = $conn->prepare("SELECT SUM(minutos) FROM Exposicao_Fisica WHERE id_atleta = :id AND tipo_sessao != 'Jogo'");
    $stmt_treino->execute([':id' => $id_atleta]);
    $min_treinos = $stmt_treino->fetchColumn() ?: 0;

    // 3. Somar os Minutos de Jogo (caso venhas a ter 'Jogo' inserido)
    $stmt_jogo = $conn->prepare("SELECT SUM(minutos) FROM Exposicao_Fisica WHERE id_atleta = :id AND tipo_sessao = 'Jogo'");
    $stmt_jogo->execute([':id' => $id_atleta]);
    $min_jogos = $stmt_jogo->fetchColumn() ?: 0;

    $min_totais = $min_treinos + $min_jogos;

    // 4. Buscar os últimos 5 registos de atividade para a tabela
    $stmt_registos = $conn->prepare("SELECT data_sessao, tipo_sessao, minutos FROM Exposicao_Fisica WHERE id_atleta = :id ORDER BY data_sessao DESC LIMIT 5");
    $stmt_registos->execute([':id' => $id_atleta]);
    $ultimos_registos = $stmt_registos->fetchAll(PDO::FETCH_ASSOC);

    // 5. Calcular a Carga Semanal (Minutos das últimas 4 semanas)
    $carga_semanal = [0, 0, 0, 0]; // [Semana-3, Semana-2, Semana-1, Semana Atual]
    
    $stmt_carga = $conn->prepare("
        SELECT data_sessao, minutos 
        FROM Exposicao_Fisica 
        WHERE id_atleta = :id AND data_sessao >= DATE_SUB(CURRENT_DATE, INTERVAL 28 DAY)
    ");
    $stmt_carga->execute([':id' => $id_atleta]);
    $registos_carga = $stmt_carga->fetchAll(PDO::FETCH_ASSOC);

    $hoje = new DateTime();
    foreach ($registos_carga as $reg) {
        $data_sessao = new DateTime($reg['data_sessao']);
        $dias_diferenca = $hoje->diff($data_sessao)->days;

        // Agrupa os minutos dependendo de há quantos dias foi o treino
        if ($dias_diferenca <= 7) {
            $carga_semanal[3] += $reg['minutos']; // Semana Atual (Semana 4 no gráfico)
        } elseif ($dias_diferenca <= 14) {
            $carga_semanal[2] += $reg['minutos']; // Há 1 Semana (Semana 3)
        } elseif ($dias_diferenca <= 21) {
            $carga_semanal[1] += $reg['minutos']; // Há 2 Semanas (Semana 2)
        } elseif ($dias_diferenca <= 28) {
            $carga_semanal[0] += $reg['minutos']; // Há 3 Semanas (Semana 1)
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
    <title>O Meu Painel | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li class="active" data-i18n="side_overview"><a href="atleta.php">👁️ Visão Geral</a></li>
            
            <li style="margin-top: 60px;">
                <a href="logout.php" class="link-sair"><span data-i18n="side_logout">🚪 Sair</span></a>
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
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="table_athlete">Atleta</span>
                    <div class="icon-circle">🏃</div>
                </div>
                
                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_clinico">Atleta</span>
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
            <h1 class="welcome-text"><span data-i18n="hello">Olá,</span> <?php echo htmlspecialchars($_SESSION['nome']); ?>!</h1>
        </div>

        <section class="stats-container">
            <div class="card" style="display: flex; flex-direction: column; justify-content: center; align-items: center;">
                <h3 data-i18n="stat_estado_prontidao">O Meu Estado Clínico</h3>
                <div style="margin-top: 15px; padding: 10px 30px; background-color: #f8fafc; border-radius: 25px; border: 1px solid #e2e8f0;">
                    <p style="font-size: 22px; font-weight: bold; margin: 0; display: flex; align-items: center; gap: 10px;">
                        <?php if($estado_clinico === 'Inapto'): ?>
                            <span class="status-dot status-nao-apto" style="width: 18px; height: 18px; margin: 0;"></span> 
                            <span data-i18n="status_inapto">Inapto</span>
                        <?php else: ?>
                            <span class="status-dot status-apto" style="width: 18px; height: 18px; margin: 0;"></span> 
                            <span data-i18n="status_apto">Apto</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="card">
                <h3 style="margin-bottom: 10px;" data-i18n="title_minutos_totais">Os Meus Minutos (Época)</h3>
                <span class="big-number" style="display: block; margin-bottom: 15px;"><?php echo $min_totais; ?></span>
                <div style="display: flex; justify-content: space-between; border-top: 1px solid #eee; padding-top: 15px;">
                    <div style="text-align: center; width: 50%; border-right: 1px solid #eee;">
                        <span style="font-size: 12px; color: gray; text-transform: uppercase; font-weight: bold;" data-i18n="label_treinos">Treinos</span>
                        <p style="font-weight: bold; color: var(--cor-azul-sidebar); font-size: 18px; margin-top: 5px;"><?php echo $min_treinos; ?> <span style="font-size: 12px; font-weight: normal;">min</span></p>
                    </div>
                    
                    <div style="text-align: center; width: 50%;">
                        <span style="font-size: 12px; color: gray; text-transform: uppercase; font-weight: bold;" data-i18n="label_jogos">Jogos</span>
                        <p style="font-weight: bold; color: var(--cor-btn-registar); font-size: 18px; margin-top: 5px;"><?php echo $min_jogos; ?> <span style="font-size: 12px; font-weight: normal;">min</span></p>
                    </div>
                </div>
            </div>

            <div class="card">
                <h3 data-i18n="title_evolucao_carga">A Minha Carga Semanal</h3>
                <div style="position: relative; height: 120px; width: 100%;">
                    <canvas id="chartCargaAtleta"></canvas>
                </div>
            </div>
        </section>

        <section class="atleta-table-container">
            <h3 data-i18n="table_recent_followup">Últimos Registos de Atividade</h3>
            <table>
                <thead>
                    <tr>
                        <th data-i18n="table_date">Data</th>
                        <th data-i18n="opt_tipo_treino">Tipo (Treino/Jogo)</th>
                        <th data-i18n="th_minutes">Minutos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($ultimos_registos) > 0): ?>
                        <?php foreach ($ultimos_registos as $registo): ?>
                            <tr>
                                <td style="font-weight: bold;"><?php echo date('d/m/Y', strtotime($registo['data_sessao'])); ?></td>
                                <td><?php echo htmlspecialchars($registo['tipo_sessao']); ?></td>
                                <td style="font-weight: bold; color: var(--cor-azul-sidebar);"><?php echo htmlspecialchars($registo['minutos']); ?> min</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" style="text-align: center; padding: 40px 20px; color: var(--cor-texto-secundario);">
                                <div style="font-size: 24px; margin-bottom: 10px;">⏱️</div>
                                <strong data-i18n="stat_aguardar_bd">A aguardar dados</strong><br>
                                <span style="font-size: 14px;" data-i18n="txt_sem_dados_atletas">Os teus registos de minutos aparecerão aqui.</span>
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

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const ctxCarga = document.getElementById('chartCargaAtleta');
            
            if (ctxCarga) {
                new Chart(ctxCarga, {
                    type: 'line',
                    data: {
                        labels: ['Semana 1', 'Semana 2', 'Semana 3', 'Semana 4'],
                        datasets: [{
                            label: 'Meus Minutos',
                            data: <?php echo json_encode($carga_semanal); ?>, // Dados reais agrupados pelo PHP // Podes injetar dados de SQL aqui futuramente
                            borderColor: '#35882F', // Verde do botão entrar para destacar
                            backgroundColor: 'rgba(53, 136, 47, 0.2)',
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
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, suggestedMax: 100, grid: { color: '#f0f0f0' } },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }
        });
    </script>
    <script src="tradutor.js"></script>
</body>
</html>