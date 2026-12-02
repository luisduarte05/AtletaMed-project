<?php
session_start();
require 'conexao.php';

// Proteção da Página (Assumindo que o perfil do Clínico é 4)
if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 4) {
    header("Location: login.php");
    exit;
}

// 1. Descobrir qual é o clube deste Clínico
$id_clube = $_SESSION['id_clube'] ?? null;
if (!$id_clube) {
    $stmt_cl = $conn->prepare("SELECT id_clube FROM Utilizador WHERE id_utilizador = ?");
    $stmt_cl->execute([$_SESSION['id_utilizador']]);
    $id_clube = $stmt_cl->fetchColumn();
}

// 2. Preencher Dropdowns (Listas Padrão + Dados da BD)
$modalidades_padrao = ['Futebol', 'Futsal', 'Basquetebol', 'Andebol'];
$escaloes_padrao = ['Seniores', 'Equipa B', 'Sub-23', 'Sub-19', 'Sub-17', 'Sub-15', 'Sub-13'];

$modalidades = $modalidades_padrao;
$escaloes = $escaloes_padrao;

if ($id_clube) {
    $stmt_mod = $conn->prepare("SELECT DISTINCT modalidade FROM Equipa WHERE id_clube = ? AND modalidade IS NOT NULL");
    $stmt_mod->execute([$id_clube]);
    $modalidades = array_unique(array_merge($modalidades_padrao, $stmt_mod->fetchAll(PDO::FETCH_COLUMN)));

    $stmt_esc = $conn->prepare("SELECT DISTINCT escalao FROM Equipa WHERE id_clube = ? AND escalao IS NOT NULL");
    $stmt_esc->execute([$id_clube]);
    $escaloes = array_unique(array_merge($escaloes_padrao, $stmt_esc->fetchAll(PDO::FETCH_COLUMN)));
}

// 3. Receber Filtros do Formulário (Equipa 1 e Equipa 2)
$mod1 = $_GET['mod1'] ?? '';
$esc1 = $_GET['esc1'] ?? '';
$mod2 = $_GET['mod2'] ?? '';
$esc2 = $_GET['esc2'] ?? '';

// 4. Função principal para calcular estatísticas de uma equipa
function getEstatisticasEquipa($conn, $id_clube, $mod, $esc) {
    // Valores padrão caso não existam dados ou não tenha sido selecionado nada
    $stats = [
        'label' => 'A aguardar...',
        'taxa_treino' => '0,0',
        'taxa_jogo' => '0,0',
        'dias_medios' => '0',
        'zonas_labels' => ['Sem dados'],
        'zonas_data' => [1],
        'zonas_colors' => ['#E5E5E5'],
        'meses_labels' => ['Mês 1', 'Mês 2', 'Mês 3'],
        'lesoes_data' => [0, 0, 0]
    ];

    if (!$mod && !$esc) return $stats; // Se não selecionou nada, devolve vazio

    // Construir o Label (ex: "Futebol - Seniores")
    $partes_label = [];
    if ($mod) $partes_label[] = $mod;
    if ($esc) $partes_label[] = $esc;
    $stats['label'] = implode(' - ', $partes_label);

    $where_sql = "e.id_clube = :id_clube";
    $params = [':id_clube' => $id_clube];
    if ($mod) { $where_sql .= " AND e.modalidade = :mod"; $params[':mod'] = $mod; }
    if ($esc) { $where_sql .= " AND e.escalao = :esc"; $params[':esc'] = $esc; }

    try {
        // A. Dias de Paragem Médios
        $stmt_dias = $conn->prepare("SELECT AVG(rl.dias_paragem_estimados) FROM Registo_Lesao rl JOIN Atleta a ON rl.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE $where_sql");
        $stmt_dias->execute($params);
        $dias = round((float)$stmt_dias->fetchColumn(), 1);
        $stats['dias_medios'] = str_replace('.', ',', $dias);

        // B. Taxas de Incidência
        $stmt_lesoes = $conn->prepare("SELECT COUNT(*) FROM Registo_Lesao rl JOIN Atleta a ON rl.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE $where_sql");
        $stmt_lesoes->execute($params);
        $total_lesoes = $stmt_lesoes->fetchColumn();

        $stmt_treino = $conn->prepare("SELECT SUM(ef.minutos) FROM Exposicao_Fisica ef JOIN Atleta a ON ef.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE ef.tipo_sessao = 'Treino' AND $where_sql");
        $stmt_treino->execute($params);
        $min_treino = $stmt_treino->fetchColumn() ?: 0;

        $stmt_jogo = $conn->prepare("SELECT SUM(ef.minutos) FROM Exposicao_Fisica ef JOIN Atleta a ON ef.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE ef.tipo_sessao = 'Jogo' AND $where_sql");
        $stmt_jogo->execute($params);
        $min_jogo = $stmt_jogo->fetchColumn() ?: 0;

        if ($min_treino > 0) $stats['taxa_treino'] = str_replace('.', ',', round(($total_lesoes / ($min_treino / 60)) * 1000, 1));
        if ($min_jogo > 0) $stats['taxa_jogo'] = str_replace('.', ',', round(($total_lesoes / ($min_jogo / 60)) * 1000, 1));

        // C. Zonas do Corpo
        $stmt_zonas = $conn->prepare("SELECT rl.zona_corpo, COUNT(*) as qtd FROM Registo_Lesao rl JOIN Atleta a ON rl.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE $where_sql GROUP BY rl.zona_corpo");
        $stmt_zonas->execute($params);
        $zonas = $stmt_zonas->fetchAll(PDO::FETCH_ASSOC);

        if (count($zonas) > 0) {
            $stats['zonas_labels'] = [];
            $stats['zonas_data'] = [];
            $stats['zonas_colors'] = ['#42E2D3', '#1C295A', '#FF6B6B', '#F59E0B', '#3B82F6', '#8B5CF6'];
            foreach ($zonas as $z) {
                $stats['zonas_labels'][] = $z['zona_corpo'] ? ucfirst($z['zona_corpo']) : 'Não definida';
                $stats['zonas_data'][] = $z['qtd'];
            }
        }

        // D. Gráfico de Linha (Evolução de Lesões nos últimos 3 meses)
        $stats['meses_labels'] = [];
        $stats['lesoes_data'] = [];
        for ($i = 2; $i >= 0; $i--) {
            $data_mes_db = date('Y-m', strtotime("-$i months"));
            $stats['meses_labels'][] = date('M Y', strtotime("-$i months")); 
            $p = $params; $p[':mes'] = $data_mes_db;
            $stmt_l = $conn->prepare("SELECT COUNT(*) FROM Registo_Lesao rl JOIN Atleta a ON rl.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE DATE_FORMAT(rl.data_lesao, '%Y-%m') = :mes AND $where_sql");
            $stmt_l->execute($p);
            $stats['lesoes_data'][] = (int)$stmt_l->fetchColumn();
        }

    } catch (PDOException $e) {}

    return $stats;
}

$stats1 = getEstatisticasEquipa($conn, $id_clube, $mod1, $esc1);
$stats2 = getEstatisticasEquipa($conn, $id_clube, $mod2, $esc2);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Comparação | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li><a href="clinico.php" data-i18n="side_overview">👁️ Visão Geral</a></li>
            <li><a href="atletas_inaptos.php" data-i18n="side_unfit">🤕 Atletas Inaptos</a></li>
            <li><a href="registo_lesao.php" data-i18n="side_reg_injury">🦴 Registar lesão</a></li>
            <li><a href="registo_doenca.php" data-i18n="side_reg_illness">🦠 Registar doença</a></li>
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            <li><a href="estatisticas_globais.php" data-i18n="side_stats">📊 Estatísticas</a></li>
            <li class="active"><a href="comparar.php" data-i18n="side_compare">⚖️ Comparar</a></li>
            <li style="margin-top: 60px;">
                <a href="index.html" class="link-sair" data-i18n="side_logout">🚪 Sair</a>
            </li>
        </ul>
    </aside>

    <main class="main-dashboard" style="background-color: #D6D6D6;"> 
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

        <header class="comparacao-header" style="margin-bottom: 30px;">
            <h1 style="margin: 0; font-family: var(--fonte-titulos);" data-i18n="h1_comparacao_epidemiologica">Comparação Epidemiológica</h1>
        </header>

        <form method="GET" action="comparar.php" class="filtros-comparacao-wrapper">
            <div class="filtros-linhas">
                <div class="filtro-row">
                    <span class="equipa-titulo" data-i18n="label_1_equipa">1º equipa</span>
                    
                    <select name="mod1" class="form-select filtro-custom filtro-pequeno">
                        <option value="" data-i18n="opt_desporto">Desporto</option>
                        <?php foreach($modalidades as $mod): 
                            $key_mod = '';
                            $m = strtolower($mod);
                            if (strpos($m, 'futebol') !== false) $key_mod = 'opt_futebol';
                            elseif (strpos($m, 'futsal') !== false) $key_mod = 'opt_futsal';
                            elseif (strpos($m, 'basquetebol') !== false) $key_mod = 'opt_basket';
                            elseif (strpos($m, 'andebol') !== false) $key_mod = 'opt_andebol';
                            elseif (strpos($m, 'volei') !== false) $key_mod = 'opt_volei';
                            elseif (strpos($m, 'patins') !== false) $key_mod = 'opt_hoquei';
                        ?>
                            <option value="<?php echo htmlspecialchars($mod); ?>" <?php echo $mod1 === $mod ? 'selected' : ''; ?> <?php echo !empty($key_mod) ? 'data-i18n="'.$key_mod.'"' : ''; ?>>
                                <?php echo htmlspecialchars($mod); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select name="esc1" class="form-select filtro-custom filtro-medio">
                        <option value="" data-i18n="opt_escalao">Escalão</option>
                        <?php 
                        $print_esc1 = []; 
                        foreach($escaloes as $esc): 
                            $key_esc = '';
                            $e = strtolower($esc);
                            if (strpos($e, 'seniores') !== false) $key_esc = 'opt_seniores';
                            elseif (strpos($e, 'equipa b') !== false || strpos($e, 'sub-23') !== false) $key_esc = 'opt_equipa_b';
                            elseif (strpos($e, 'sub-19') !== false) $key_esc = 'opt_sub19';
                            elseif (strpos($e, 'sub-17') !== false) $key_esc = 'opt_sub17';
                            elseif (strpos($e, 'sub-15') !== false) $key_esc = 'opt_sub15';
                            elseif (strpos($e, 'sub-13') !== false) $key_esc = 'opt_sub13';
                            
                           
                            if (!empty($key_esc) && in_array($key_esc, $print_esc1)) continue;
                            if (!empty($key_esc)) $print_esc1[] = $key_esc;
                        ?>
                            <option value="<?php echo htmlspecialchars($esc); ?>" <?php echo $esc1 === $esc ? 'selected' : ''; ?> <?php echo !empty($key_esc) ? 'data-i18n="'.$key_esc.'"' : ''; ?>>
                                <?php echo htmlspecialchars($esc); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filtro-row">
                    <span class="equipa-titulo" data-i18n="label_2_equipa">2º equipa</span>
                    
                    <select name="mod2" class="form-select filtro-custom filtro-pequeno">
                        <option value="" data-i18n="opt_desporto">Desporto</option>
                        <?php foreach($modalidades as $mod): 
                            $key_mod = '';
                            $m = strtolower($mod);
                            if (strpos($m, 'futebol') !== false) $key_mod = 'opt_futebol';
                            elseif (strpos($m, 'futsal') !== false) $key_mod = 'opt_futsal';
                            elseif (strpos($m, 'basquetebol') !== false) $key_mod = 'opt_basket';
                            elseif (strpos($m, 'andebol') !== false) $key_mod = 'opt_andebol';
                            elseif (strpos($m, 'volei') !== false) $key_mod = 'opt_volei';
                            elseif (strpos($m, 'patins') !== false) $key_mod = 'opt_hoquei';
                        ?>
                            <option value="<?php echo htmlspecialchars($mod); ?>" <?php echo $mod2 === $mod ? 'selected' : ''; ?> <?php echo !empty($key_mod) ? 'data-i18n="'.$key_mod.'"' : ''; ?>>
                                <?php echo htmlspecialchars($mod); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select name="esc2" class="form-select filtro-custom filtro-medio">
                        <option value="" data-i18n="opt_escalao">Escalão</option>
                        <?php 
                        $print_esc2 = [];
                        foreach($escaloes as $esc): 
                            $key_esc = '';
                            $e = strtolower($esc);
                            if (strpos($e, 'seniores') !== false) $key_esc = 'opt_seniores';
                            elseif (strpos($e, 'equipa b') !== false || strpos($e, 'sub-23') !== false) $key_esc = 'opt_equipa_b';
                            elseif (strpos($e, 'sub-19') !== false) $key_esc = 'opt_sub19';
                            elseif (strpos($e, 'sub-17') !== false) $key_esc = 'opt_sub17';
                            elseif (strpos($e, 'sub-15') !== false) $key_esc = 'opt_sub15';
                            elseif (strpos($e, 'sub-13') !== false) $key_esc = 'opt_sub13';
                            
                         
                            if (!empty($key_esc) && in_array($key_esc, $print_esc2)) continue;
                            if (!empty($key_esc)) $print_esc2[] = $key_esc;
                        ?>
                            <option value="<?php echo htmlspecialchars($esc); ?>" <?php echo $esc2 === $esc ? 'selected' : ''; ?> <?php echo !empty($key_esc) ? 'data-i18n="'.$key_esc.'"' : ''; ?>>
                                <?php echo htmlspecialchars($esc); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="comparar-btn-container">
                <button type="submit" class="btn-comparar" data-i18n="btn_comparar">Comparar</button>
            </div>
        </form>    

        <div class="estatisticas-grid">
            
            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_taxa_incidencia">Taxa de Incidência (Lesões/1000h)</h3>
                <div class="comparacao-split">
                    <div class="split-side">
                        <div style="display: flex; justify-content: space-around; width: 100%; margin-bottom: 15px;">
                            <div style="text-align: center;">
                                <span style="display: block; font-size: 14px; font-weight: bold; color: #1e293b; margin-bottom: 5px;" data-i18n="label_treinos">Treinos</span>
                                <span class="stat-number number-small" style="font-size: 28px;"><?php echo $stats1['taxa_treino']; ?></span>
                            </div>
                            <div style="width: 1px; background-color: #cbd5e1;"></div>
                            <div style="text-align: center;">
                                <span style="display: block; font-size: 14px; font-weight: bold; color: #1e293b; margin-bottom: 5px;" data-i18n="label_jogos">Jogos</span>
                                <span class="stat-number number-small" style="font-size: 28px;"><?php echo $stats1['taxa_jogo']; ?></span>
                            </div>
                        </div>
                        <div class="equipa-label-box" <?php echo !empty($stats1['label_key']) ? 'data-i18n="'.$stats1['label_key'].'"' : ''; ?>><?php echo htmlspecialchars($stats1['label']); ?></div>
                    </div>
                    
                    <div class="divider-black"></div>
                    
                    <div class="split-side">
                        <div style="display: flex; justify-content: space-around; width: 100%; margin-bottom: 15px;">
                            <div style="text-align: center;">
                                <span style="display: block; font-size: 14px; font-weight: bold; color: #1e293b; margin-bottom: 5px;" data-i18n="label_treinos">Treinos</span>
                                <span class="stat-number number-small" style="font-size: 28px;"><?php echo $stats2['taxa_treino']; ?></span>
                            </div>
                            <div style="width: 1px; background-color: #cbd5e1;"></div>
                            <div style="text-align: center;">
                                <span style="display: block; font-size: 14px; font-weight: bold; color: #1e293b; margin-bottom: 5px;" data-i18n="label_jogos">Jogos</span>
                                <span class="stat-number number-small" style="font-size: 28px;"><?php echo $stats2['taxa_jogo']; ?></span>
                            </div>
                        </div>
                        <div class="equipa-label-box" <?php echo !empty($stats2['label_key']) ? 'data-i18n="'.$stats2['label_key'].'"' : ''; ?>><?php echo htmlspecialchars($stats2['label']); ?></div>
                    </div>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_dias_paragem">Dias de Paragem Médios</h3>
                <div class="comparacao-split">
                    <div class="split-side">
                        <span class="stat-number"><?php echo $stats1['dias_medios']; ?></span>
                        <div class="equipa-label-box" <?php echo !empty($stats1['label_key']) ? 'data-i18n="'.$stats1['label_key'].'"' : ''; ?>><?php echo htmlspecialchars($stats1['label']); ?></div>
                    </div>
                    <div class="divider-black"></div>
                    <div class="split-side">
                        <span class="stat-number"><?php echo $stats2['dias_medios']; ?></span>
                        <div class="equipa-label-box" <?php echo !empty($stats2['label_key']) ? 'data-i18n="'.$stats2['label_key'].'"' : ''; ?>><?php echo htmlspecialchars($stats2['label']); ?></div>
                    </div>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_dist_lesoes">Distribuição de Lesões por Zona Corporal</h3>
                <div class="comparacao-split">
                    <div class="split-side" style="width: 100%; position: relative;">
                        <canvas id="compDist1" style="max-height: 180px;"></canvas>
                    </div>
                    <div class="divider-black"></div>
                    <div class="split-side" style="width: 100%; position: relative;">
                        <canvas id="compDist2" style="max-height: 180px;"></canvas>
                    </div>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="graph_injury_evolution_3m">Evolução do Número de Lesões (3 meses)</h3>
                <div class="comparacao-split">
                    <div class="split-side" style="width: 100%; position: relative;">
                        <canvas id="compCarga1" style="max-height: 180px;"></canvas>
                    </div>
                    <div class="divider-black"></div>
                    <div class="split-side" style="width: 100%; position: relative;">
                        <canvas id="compCarga2" style="max-height: 180px;"></canvas>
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
    <script>
        // Configuração dos Gráficos com Dados PHP
        
        // --- Gráficos Circulares (Distribuição) ---
        new Chart(document.getElementById('compDist1'), { 
            type: 'doughnut', 
            data: { labels: <?php echo json_encode($stats1['zonas_labels']); ?>, datasets: [{ data: <?php echo json_encode($stats1['zonas_data']); ?>, backgroundColor: <?php echo json_encode($stats1['zonas_colors']); ?> }] }, 
            options: { plugins: { legend: { display: false } }, maintainAspectRatio: false } 
        });

        new Chart(document.getElementById('compDist2'), { 
            type: 'doughnut', 
            data: { labels: <?php echo json_encode($stats2['zonas_labels']); ?>, datasets: [{ data: <?php echo json_encode($stats2['zonas_data']); ?>, backgroundColor: <?php echo json_encode($stats2['zonas_colors']); ?> }] }, 
            options: { plugins: { legend: { display: false } }, maintainAspectRatio: false } 
        });

        // --- Gráficos de Linha (Evolução de Lesões) ---
        new Chart(document.getElementById('compCarga1'), { 
            type: 'line', 
            data: { labels: <?php echo json_encode($stats1['meses_labels']); ?>, datasets: [{ label: 'Lesões', data: <?php echo json_encode($stats1['lesoes_data']); ?>, borderColor: '#42E2D3', backgroundColor: '#42E2D3', tension: 0.3 }] }, 
            options: { scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, maintainAspectRatio: false, plugins: { legend: { display: false } } } 
        });

        new Chart(document.getElementById('compCarga2'), { 
            type: 'line', 
            data: { labels: <?php echo json_encode($stats2['meses_labels']); ?>, datasets: [{ label: 'Lesões', data: <?php echo json_encode($stats2['lesoes_data']); ?>, borderColor: '#1C295A', backgroundColor: '#1C295A', tension: 0.3 }] }, 
            options: { scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, maintainAspectRatio: false, plugins: { legend: { display: false } } } 
        });
    </script>
    <script src="tradutor.js"></script>
</body>
</html>