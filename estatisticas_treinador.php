<?php
session_start();
require 'conexao.php';

if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 3) {
    header("Location: login.php");
    exit;
}

$id_treinador = $_SESSION['id_utilizador'];

// 1. Descobrir a equipa e buscar atletas para popular a dropdown
$atletas_equipa = [];
try {
    $stmt_equipa = $conn->prepare("SELECT id_equipa FROM Treinador WHERE id_utilizador = :id");
    $stmt_equipa->execute([':id' => $id_treinador]);
    $equipa = $stmt_equipa->fetch(PDO::FETCH_ASSOC);

    if ($equipa && $equipa['id_equipa']) {
        $stmt_atletas = $conn->prepare("
            SELECT u.id_utilizador, u.nome 
            FROM Utilizador u 
            INNER JOIN Atleta a ON u.id_utilizador = a.id_utilizador 
            WHERE a.id_equipa = :id_eq ORDER BY u.nome ASC
        ");
        $stmt_atletas->execute([':id_eq' => $equipa['id_equipa']]);
        $atletas_equipa = $stmt_atletas->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {}

// 2. Receber os Filtros (GET)
$filtro_periodo = $_GET['periodo'] ?? 'epoca';
$filtro_atleta = $_GET['id_atleta'] ?? 'todos';
// NOVO: Receber o filtro do tipo de treino
$filtro_tipo = $_GET['tipo_treino'] ?? 'todos'; 

$total_minutos = 0;
$assiduidade_media = 0;
$media_rpe = 0.0;
$rendimento = "A aguardar";

try {
    // Preparar as condições de Data
    $condicao_data = "";
    if ($filtro_periodo == '7dias') $condicao_data = " AND data_sessao >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
    elseif ($filtro_periodo == '14dias') $condicao_data = " AND data_sessao >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)";
    elseif ($filtro_periodo == '30dias') $condicao_data = " AND data_sessao >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";

    // Preparar a condição de Tipo de Treino
    $condicao_tipo = "";
    if ($filtro_tipo !== 'todos' && $filtro_tipo !== '') {
        $condicao_tipo = " AND tipo_sessao = " . $conn->quote($filtro_tipo); 
    }

    // 1. Contar as sessões únicas reais (Data + Tipo de Sessão) criadas pelo treinador
    $stmt_sessoes = $conn->prepare("SELECT COUNT(*) FROM (SELECT DISTINCT data_sessao, tipo_sessao FROM Exposicao_Fisica WHERE id_treinador = :id $condicao_data $condicao_tipo) as sub");
    $stmt_sessoes->execute([':id' => $id_treinador]);
    $total_sessoes = $stmt_sessoes->fetchColumn();

    if ($filtro_atleta === 'todos') {
        $stmt_min = $conn->prepare("SELECT SUM(duracao) FROM (SELECT MAX(minutos) as duracao FROM Exposicao_Fisica WHERE id_treinador = :id $condicao_data $condicao_tipo GROUP BY data_sessao, tipo_sessao) as sub");
        $stmt_min->execute([':id' => $id_treinador]);
        $total_minutos = $stmt_min->fetchColumn() ?: 0;

        // RPE: Média da intensidade de todas as sessões
        $stmt_rpe = $conn->prepare("SELECT AVG(intens) FROM (SELECT MAX(intensidade) as intens FROM Exposicao_Fisica WHERE id_treinador = :id $condicao_data $condicao_tipo GROUP BY data_sessao, tipo_sessao) as sub");
        $stmt_rpe->execute([':id' => $id_treinador]);
        $media_rpe = $stmt_rpe->fetchColumn() ? number_format((float)$stmt_rpe->fetchColumn(), 1) : "0.0";

        // Assiduidade: Presenças totais a dividir por (Total de Sessões * Nº de Atletas no plantel)
        $num_atletas = count($atletas_equipa);
        if ($total_sessoes > 0 && $num_atletas > 0) {
            $stmt_presencas = $conn->prepare("SELECT COUNT(*) FROM Exposicao_Fisica WHERE id_treinador = :id AND minutos > 0 $condicao_data $condicao_tipo");
            $stmt_presencas->execute([':id' => $id_treinador]);
            $todas_presencas = $stmt_presencas->fetchColumn();
            
            $assiduidade_media = min(100, round(($todas_presencas / ($total_sessoes * $num_atletas)) * 100));
        }

    } else {
        $stmt_dados = $conn->prepare("SELECT SUM(minutos) as total_min, AVG(intensidade) as rpe_medio FROM Exposicao_Fisica WHERE id_treinador = :id AND id_atleta = :id_atl $condicao_data $condicao_tipo");
        $stmt_dados->execute([':id' => $id_treinador, ':id_atl' => $filtro_atleta]);
        $res = $stmt_dados->fetch(PDO::FETCH_ASSOC);
        
        $total_minutos = $res['total_min'] ?: 0;
        $media_rpe = $res['rpe_medio'] ? number_format((float)$res['rpe_medio'], 1) : "0.0";

        // Assiduidade: Em quantas sessões únicas este atleta marcou presença com mais de 0 minutos
        if ($total_sessoes > 0) {
            $stmt_pres = $conn->prepare("SELECT COUNT(*) FROM (SELECT DISTINCT data_sessao, tipo_sessao FROM Exposicao_Fisica WHERE id_treinador = :id AND id_atleta = :id_atl AND minutos > 0 $condicao_data $condicao_tipo) as sub");
            $stmt_pres->execute([':id' => $id_treinador, ':id_atl' => $filtro_atleta]);
            $presencas = $stmt_pres->fetchColumn();
            
            $assiduidade_media = min(100, round(($presencas / $total_sessoes) * 100));
        }
    }

    // 4. Avaliação do Rendimento
    if ($total_minutos > 0) {
        if ($assiduidade_media >= 80) { $rendimento = '<span style="color: var(--cor-verde-status);">Excelente</span>'; }
        elseif ($assiduidade_media >= 50) { $rendimento = '<span style="color: #f59e0b;">Razoável</span>'; }
        else { $rendimento = '<span style="color: var(--cor-vermelho-status);" data-i18n="status_baixo">Baixo (Atenção)</span>'; }
    }
} catch (PDOException $e) {}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Estatísticas do Treinador | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li><a href="treinador.php"><span data-i18n="side_overview">👁️ Visão Geral</span></a></li>
            <li><a href="plantel.php"><span data-i18n="side_my_squad">📋 O meu plantel</span></a></li>
            <li><a href="registar_treino.php"><span data-i18n="side_reg_training">⚽ Registar Sessão</span></a></li>
            
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            
            <li class="active"><a href="estatisticas_treinador.php"><span data-i18n="side_stats">📊 Estatísticas</span></a></li>
            <li><a href="comparar_treinador.php"><span data-i18n="side_compare">⚖️ Comparar</span></a></li>
            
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
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="perfil_treinador">Treinador</span>
                    <div class="icon-circle">👤</div>
                </div>
                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div><span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_treinador">Treinador</span></div>
                        <span onclick="toggleMenu()" style="cursor: pointer; color: #94a3b8; font-size: 18px; line-height: 1;">✕</span>
                    </div>
                    <a href="info_conta.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
                        <div style="display: flex; align-items: center; gap: 12px;"><span style="font-size: 18px;">📋</span><span style="font-weight: bold;" data-i18n="dropdown_info_conta">Informação da conta</span></div>
                    </a>
                    <a href="alterar_pass.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
                        <div style="display: flex; align-items: center; gap: 12px;"><span style="font-size: 18px;">🔒</span><span style="font-weight: bold;" data-i18n="dropdown_alterar_pass">Alterar palavra passe</span></div>
                    </a>
                    <a href="logout.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #ef4444; font-size: 14px; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
                        <div style="display: flex; align-items: center; gap: 12px;"><span style="font-size: 18px;">🚪</span><span style="font-weight: bold;" data-i18n="dropdown_logout">Logout</span></div>
                    </a>
                </div>
            </div>
        </header>

        <form method="GET" action="estatisticas_treinador.php" id="formEstatisticas">
            <header class="estatisticas-header">
                <h1 data-i18n="h1_estatisticas_rendimento">Estatísticas de Rendimento</h1>
                <select name="periodo" class="form-select filtro-pequeno" onchange="document.getElementById('formEstatisticas').submit();">
                    <option value="epoca" <?php echo $filtro_periodo == 'epoca' ? 'selected' : ''; ?> data-i18n="opt_esta_epoca">Esta Época</option>
                    <option value="30dias" <?php echo $filtro_periodo == '30dias' ? 'selected' : ''; ?> data-i18n="opt_30_dias">Últimos 30 dias</option>
                    <option value="14dias" <?php echo $filtro_periodo == '14dias' ? 'selected' : ''; ?> data-i18n="opt_14_dias">Últimos 14 dias</option>
                    <option value="7dias" <?php echo $filtro_periodo == '7dias' ? 'selected' : ''; ?> data-i18n="opt_7_dias">Últimos 7 dias</option>
                </select>
            </header>

            <div class="filtros-row">
                <select name="id_atleta" class="form-select filtro-medio" onchange="document.getElementById('formEstatisticas').submit();">
                    <option value="todos" <?php echo $filtro_atleta == 'todos' ? 'selected' : ''; ?> data-i18n="opt_todos_atletas">Todos os Atletas</option>
                    <?php foreach($atletas_equipa as $atl): ?>
                        <option value="<?php echo $atl['id_utilizador']; ?>" <?php echo $filtro_atleta == $atl['id_utilizador'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($atl['nome']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="tipo_treino" class="form-select filtro-medio" onchange="document.getElementById('formEstatisticas').submit();">
                    <option value="todos" <?php echo $filtro_tipo == 'todos' ? 'selected' : ''; ?> data-i18n="opt_todas_sessoes">Todas as Sessões</option>
                    
                    <optgroup label="⚽ Treinos">
                        <option value="tecnico" <?php echo $filtro_tipo == 'tecnico' ? 'selected' : ''; ?> data-i18n="opt_tecnico_tatico">Técnico / Tático</option>
                        <option value="fisico" <?php echo $filtro_tipo == 'fisico' ? 'selected' : ''; ?> data-i18n="opt_condicionamento">Condicionamento Físico</option>
                        <option value="recuperacao" <?php echo $filtro_tipo == 'recuperacao' ? 'selected' : ''; ?> data-i18n="opt_recuperacao">Recuperação</option>
                        <option value="forca" <?php echo $filtro_tipo == 'forca' ? 'selected' : ''; ?> data-i18n="opt_forca">Força (Ginásio)</option>
                        <option value="misto" <?php echo $filtro_tipo == 'misto' ? 'selected' : ''; ?> data-i18n="opt_misto">Misto</option>
                    </optgroup>
                    
                    <optgroup label="🏆 Competição">
                        <option value="Jogo" <?php echo $filtro_tipo == 'Jogo' ? 'selected' : ''; ?>>Jogo Oficial / Amigável</option>
                    </optgroup>
                </select>
            </div>
        </form>

        <div class="estatisticas-grid">
            
            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_assiduidade_media">Assiduidade Média</h3>
                <div class="stat-single-content">
                    <span class="stat-number" style="color: var(--cor-azul-sidebar);"><?php echo $assiduidade_media; ?>%</span>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_media_esforco">Média de Esforço (RPE)</h3>
                <div class="stat-single-content">
                    <span class="stat-number" style="color: #42E2D3;"><?php echo $media_rpe; ?></span>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_minutos_totais_exposicao">Minutos Totais</h3>
                <div class="stat-single-content">
                    <span class="stat-number" style="color: var(--cor-azul-sidebar);"><?php echo $total_minutos; ?></span>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_rendimento_card">Rendimento</h3>
                <div class="stat-single-content">
                    <span class="stat-number" style="font-size: 35px;"><?php echo $rendimento; ?></span>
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