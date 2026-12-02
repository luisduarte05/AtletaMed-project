<?php
session_start();
require 'conexao.php';

if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 3) {
    header("Location: login.php");
    exit;
}

$id_treinador = $_SESSION['id_utilizador'];

// 1. Obter a equipa do treinador e os atletas para a dropdown
$atletas_equipa = [];
$total_sessoes = 0;

try {
    $stmt_eq = $conn->prepare("SELECT id_equipa FROM Treinador WHERE id_utilizador = :id");
    $stmt_eq->execute([':id' => $id_treinador]);
    $equipa = $stmt_eq->fetch(PDO::FETCH_ASSOC);

    if ($equipa && $equipa['id_equipa']) {
        $id_equipa = $equipa['id_equipa'];
        
        // Atletas para a dropdown
        $stmt_atl = $conn->prepare("SELECT u.id_utilizador, u.nome FROM Utilizador u INNER JOIN Atleta a ON u.id_utilizador = a.id_utilizador WHERE a.id_equipa = :id_eq ORDER BY u.nome ASC");
        $stmt_atl->execute([':id_eq' => $id_equipa]);
        $atletas_equipa = $stmt_atl->fetchAll(PDO::FETCH_ASSOC);

        // Total de sessões do treinador para calcular a assiduidade
        $stmt_sessoes = $conn->prepare("SELECT COUNT(DISTINCT data_sessao) FROM Exposicao_Fisica WHERE id_treinador = :id");
        $stmt_sessoes->execute([':id' => $id_treinador]);
        $total_sessoes = $stmt_sessoes->fetchColumn() ?: 0;
    }
} catch (PDOException $e) {}

// 2. Receber os IDs selecionados
$atleta1_id = $_GET['atleta1'] ?? '';
$atleta2_id = $_GET['atleta2'] ?? '';

// 3. Função para buscar as estatísticas de um atleta específico
function getEstatisticasAtleta($conn, $id_atleta, $total_sessoes) {
    $stats = ['vol' => 0, 'rpe' => '0.0', 'assid' => '0', 'estado' => '--', 'nome' => 'Atleta'];
    if (!$id_atleta) return $stats;

    try {
        // Nome e Estado
        $stmt_user = $conn->prepare("SELECT u.nome, a.estado_clinico FROM Utilizador u JOIN Atleta a ON u.id_utilizador = a.id_utilizador WHERE u.id_utilizador = ?");
        $stmt_user->execute([$id_atleta]);
        $user = $stmt_user->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $stats['nome'] = $user['nome'];
            
            // Formatando o estado com cores
            if ($user['estado_clinico'] == 'Apto') $stats['estado'] = '<span style="color: var(--cor-verde-status);" data-i18n="status_fit">Apto</span>';
            elseif ($user['estado_clinico'] == 'Inapto') $stats['estado'] = '<span style="color: var(--cor-vermelho-status);" data-i18n="status_not_fit">Inapto</span>';
            elseif ($user['estado_clinico'] == 'Condicionado') $stats['estado'] = '<span style="color: #f59e0b;" data-i18n= "opt_condicionados">Condicionado</span>';
            else $stats['estado'] = $user['estado_clinico'];
        }

        // Minutos e RPE
        $stmt_expo = $conn->prepare("SELECT SUM(minutos) as vol, AVG(intensidade) as rpe, COUNT(DISTINCT data_sessao) as presencas FROM Exposicao_Fisica WHERE id_atleta = ?");
        $stmt_expo->execute([$id_atleta]);
        $expo = $stmt_expo->fetch(PDO::FETCH_ASSOC);

        if ($expo) {
            $stats['vol'] = $expo['vol'] ?? 0;
            $stats['rpe'] = $expo['rpe'] ? number_format((float)$expo['rpe'], 1) : '0.0';
            
            if ($total_sessoes > 0 && isset($expo['presencas'])) {
                $stats['assid'] = round(($expo['presencas'] / $total_sessoes) * 100);
            }
        }
    } catch (PDOException $e) {}
    
    return $stats;
}

// Calcular os dados finais para o Ecrã
$stats1 = getEstatisticasAtleta($conn, $atleta1_id, $total_sessoes);
$stats2 = getEstatisticasAtleta($conn, $atleta2_id, $total_sessoes);

// Se os nomes não existirem (porque não foram selecionados ainda), forçamos os placeholders
$nome1 = $atleta1_id ? htmlspecialchars($stats1['nome']) : '<span data-i18n="fallback_atleta1">Atleta 1</span>';
$nome2 = $atleta2_id ? htmlspecialchars($stats2['nome']) : '<span data-i18n="fallback_atleta2">Atleta 2</span>';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Comparar Atletas | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li><a href="treinador.php"><span data-i18n="side_overview">👁️ Visão Geral</span></a></li>
            <li><a href="plantel.php"><span data-i18n="side_my_squad">📋 O meu plantel</span></a></li>
            <li><a href="registar_treino.php"><span data-i18n="side_reg_training">⚽ Registar treino</span></a></li>
            
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            
            <li><a href="estatisticas_treinador.php"><span data-i18n="side_stats">📊 Estatísticas</span></a></li>
            <li class="active"><a href="comparar_treinador.php"><span data-i18n="side_compare">⚖️ Comparar</span></a></li>
            
            <li style="margin-top: 60px;">
                <a href="index.html" class="link-sair"><span data-i18n="side_logout">🚪 Sair</span></a>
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
                    <a href="#" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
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
                    <a href="index.html" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #ef4444; font-size: 14px; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span style="font-size: 18px;">🚪</span>
                            <span style="font-weight: bold;" data-i18n="dropdown_logout">Logout</span>
                        </div>
                    </a>
                </div>
            </div>
        </header>

        <header class="comparacao-header">
            <h1 data-i18n="h1_comparar_atletas">Comparar Atletas</h1>
        </header>

        <form method="GET" action="comparar_treinador.php" class="filtros-comparacao-wrapper">
            <div class="filtros-linhas"> 
                <div class="filtro-row">
                    <span class="equipa-titulo" data-i18n="fallback_atleta1">Atleta 1</span>
                    <select name="atleta1" class="form-select filtro-medio">
                        <option value="" disabled <?php echo !$atleta1_id ? 'selected' : ''; ?> data-i18n="opt_selecione_atleta1">Selecione o Atleta 1...</option>
                        <?php foreach($atletas_equipa as $atl): ?>
                            <option value="<?php echo $atl['id_utilizador']; ?>" <?php echo $atleta1_id == $atl['id_utilizador'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($atl['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filtro-row">
                    <span class="equipa-titulo" data-i18n="fallback_atleta2">Atleta 2</span>
                    <select name="atleta2" class="form-select filtro-medio">
                        <option value="" disabled <?php echo !$atleta2_id ? 'selected' : ''; ?> data-i18n="opt_selecione_atleta2">Selecione o Atleta 2...</option>
                        <?php foreach($atletas_equipa as $atl): ?>
                            <option value="<?php echo $atl['id_utilizador']; ?>" <?php echo $atleta2_id == $atl['id_utilizador'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($atl['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="comparar-btn-container">
                <button type="submit" class="btn-comparar" data-i18n="btn_comparar_performance">Comparar Performance</button>
            </div>
        </form>

        <div class="estatisticas-grid">
            
            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_volume_treino">Volume de Treino (Minutos Totais)</h3>
                <div class="comparacao-split">
                    <div class="split-side">
                        <span class="stat-number number-small"><?php echo $stats1['vol']; ?></span>
                        <div class="equipa-label-box"><?php echo $nome1; ?></div>
                    </div>
                    <div class="divider-black"></div>
                    <div class="split-side">
                        <span class="stat-number number-small"><?php echo $stats2['vol']; ?></span>
                        <div class="equipa-label-box"><?php echo $nome2; ?></div>
                    </div>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_intensidade_media">Intensidade Média (RPE Época)</h3>
                <div class="comparacao-split">
                    <div class="split-side">
                        <span class="stat-number number-small"><?php echo $stats1['rpe']; ?></span>
                        <div class="equipa-label-box"><?php echo $nome1; ?></div>
                    </div>
                    <div class="divider-black"></div>
                    <div class="split-side">
                        <span class="stat-number number-small"><?php echo $stats2['rpe']; ?></span>
                        <div class="equipa-label-box"><?php echo $nome2; ?></div>
                    </div>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_taxa_assiduidade">Taxa de Assiduidade (%)</h3>
                <div class="comparacao-split">
                    <div class="split-side">
                        <span class="stat-number number-small"><?php echo $stats1['assid']; ?>%</span>
                        <div class="equipa-label-box"><?php echo $nome1; ?></div>
                    </div>
                    <div class="divider-black"></div>
                    <div class="split-side">
                        <span class="stat-number number-small"><?php echo $stats2['assid']; ?>%</span>
                        <div class="equipa-label-box"><?php echo $nome2; ?></div>
                    </div>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_estado_prontidao">Estado de Prontidão</h3>
                <div class="comparacao-split">
                    <div class="split-side">
                        <span class="stat-number number-small" style="color: #ccc;"><?php echo $stats1['estado']; ?></span>
                        <div class="equipa-label-box"><?php echo $nome1; ?></div>
                    </div>
                    <div class="divider-black"></div>
                    <div class="split-side">
                        <span class="stat-number number-small" style="color: #ccc;"><?php echo $stats2['estado']; ?></span>
                        <div class="equipa-label-box"><?php echo $nome2; ?></div>
                    </div>
                </div>
            </div>

        </div>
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