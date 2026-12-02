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

// 2. Receber Filtros (GET)
$filtro_modalidade = $_GET['modalidade'] ?? '';
$filtro_escalao = $_GET['escalao'] ?? '';

// 3. Preencher Dropdowns (Listas Padrão + Dados da BD)
$modalidades_padrao = ['Futebol', 'Futsal', 'Basquetebol', 'Andebol'];
$escaloes_padrao = ['Seniores', 'Equipa B', 'Sub-23', 'Sub-19', 'Sub-17', 'Sub-15', 'Sub-13'];

$modalidades = $modalidades_padrao;
$escaloes = $escaloes_padrao;

if ($id_clube) {
    // Procura modalidades extra na BD
    $stmt_mod = $conn->prepare("SELECT DISTINCT modalidade FROM Equipa WHERE id_clube = ? AND modalidade IS NOT NULL");
    $stmt_mod->execute([$id_clube]);
    $mod_bd = $stmt_mod->fetchAll(PDO::FETCH_COLUMN);
    $modalidades = array_unique(array_merge($modalidades_padrao, $mod_bd));

    // Procura escalões extra na BD
    $stmt_esc = $conn->prepare("SELECT DISTINCT escalao FROM Equipa WHERE id_clube = ? AND escalao IS NOT NULL");
    $stmt_esc->execute([$id_clube]);
    $esc_bd = $stmt_esc->fetchAll(PDO::FETCH_COLUMN);
    $escaloes = array_unique(array_merge($escaloes_padrao, $esc_bd));
}

// 4. Preparar Condições de Filtro para o SQL
$where_sql = "e.id_clube = :id_clube";
$params = [':id_clube' => $id_clube];

if ($filtro_modalidade) {
    $where_sql .= " AND e.modalidade = :mod";
    $params[':mod'] = $filtro_modalidade;
}
if ($filtro_escalao) {
    $where_sql .= " AND e.escalao = :esc";
    $params[':esc'] = $filtro_escalao;
}

try {
    //DIAS DE PARAGEM MÉDIOS (Lesões)
    $stmt_dias = $conn->prepare("
        SELECT AVG(rl.dias_paragem_estimados) 
        FROM Registo_Lesao rl 
        JOIN Atleta a ON rl.id_atleta = a.id_utilizador 
        JOIN Equipa e ON a.id_equipa = e.id_equipa 
        WHERE $where_sql
    ");
    $stmt_dias->execute($params);
    $dias_medios = round((float)$stmt_dias->fetchColumn(), 1);

    // B. TAXA DE INCIDÊNCIA (Lesões por 1000h)
    $stmt_lesoes = $conn->prepare("
        SELECT COUNT(*) 
        FROM Registo_Lesao rl 
        JOIN Atleta a ON rl.id_atleta = a.id_utilizador 
        JOIN Equipa e ON a.id_equipa = e.id_equipa 
        WHERE $where_sql
    ");
    $stmt_lesoes->execute($params);
    $total_lesoes = $stmt_lesoes->fetchColumn();

// Minutos Treino (Soma de tudo o que NÃO é 'Jogo': tecnico, fisico, forca, etc)
    $stmt_exp_treino = $conn->prepare("
        SELECT SUM(ef.minutos) 
        FROM Exposicao_Fisica ef 
        JOIN Atleta a ON ef.id_atleta = a.id_utilizador 
        JOIN Equipa e ON a.id_equipa = e.id_equipa 
        WHERE ef.tipo_sessao != 'Jogo' AND $where_sql
    ");
    $stmt_exp_treino->execute($params);
    $minutos_treino = $stmt_exp_treino->fetchColumn() ?: 0;

    // Minutos Jogo (Apenas 'Jogo')
    $stmt_exp_jogo = $conn->prepare("
        SELECT SUM(ef.minutos) 
        FROM Exposicao_Fisica ef 
        JOIN Atleta a ON ef.id_atleta = a.id_utilizador 
        JOIN Equipa e ON a.id_equipa = e.id_equipa 
        WHERE ef.tipo_sessao = 'Jogo' AND $where_sql
    ");
    $stmt_exp_jogo->execute($params);
    $minutos_jogo = $stmt_exp_jogo->fetchColumn() ?: 0;

    // Cálculo Treino
    $taxa_treino = 0.0;
    if ($minutos_treino > 0) {
        $horas_treino = $minutos_treino / 60;
        $taxa_treino = round(($total_lesoes / $horas_treino) * 1000, 1);
    }
    // Cálculo Jogo
    $taxa_jogo = 0.0;
    if ($minutos_jogo > 0) {
        $horas_jogo = $minutos_jogo / 60;
        $taxa_jogo = round(($total_lesoes / $horas_jogo) * 1000, 1);
    }

    $taxa_treino_fmt = str_replace('.', ',', $taxa_treino);
    $taxa_jogo_fmt = str_replace('.', ',', $taxa_jogo);

    // ----------------------------------------------------
    // C. DADOS PARA O GRÁFICO CIRCULAR (Zonas do Corpo)
    // ----------------------------------------------------
    $stmt_zonas = $conn->prepare("
        SELECT rl.zona_corpo, COUNT(*) as qtd 
        FROM Registo_Lesao rl 
        JOIN Atleta a ON rl.id_atleta = a.id_utilizador 
        JOIN Equipa e ON a.id_equipa = e.id_equipa 
        WHERE $where_sql 
        GROUP BY rl.zona_corpo
    ");
    $stmt_zonas->execute($params);
    $zonas = $stmt_zonas->fetchAll(PDO::FETCH_ASSOC);

    $zonas_labels = [];
    $zonas_data = [];
    foreach ($zonas as $z) {
        $zonas_labels[] = $z['zona_corpo'] ? ucfirst($z['zona_corpo']) : 'Não definida';
        $zonas_data[] = $z['qtd'];
    }

    if (empty($zonas_data)) {
        $zonas_labels = ['Sem dados registados'];
        $zonas_data = [1];
        $zonas_colors = ['#E5E5E5'];
    } else {
        $zonas_colors = ['#42E2D3', '#1C295A', '#FF6B6B', '#F59E0B', '#3B82F6', '#8B5CF6'];
    }

    // ----------------------------------------------------
    // D. DADOS PARA GRÁFICO BARRAS (Últimos 3 meses)
    // ----------------------------------------------------
    $meses_labels = [];
    $carga_data = [];
    $lesoes_data = [];

    for ($i = 2; $i >= 0; $i--) {
        $data_mes_db = date('Y-m', strtotime("-$i months"));
        $meses_labels[] = date('M Y', strtotime("-$i months")); 

        $p = $params;
        $p[':mes'] = $data_mes_db;

        // Minutos Mês Atual
        $stmt_c = $conn->prepare("SELECT SUM(ef.minutos) FROM Exposicao_Fisica ef JOIN Atleta a ON ef.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE DATE_FORMAT(ef.data_sessao, '%Y-%m') = :mes AND $where_sql");
        $stmt_c->execute($p);
        $carga_data[] = (int)$stmt_c->fetchColumn();

        // Lesões Mês Atual
        $stmt_l = $conn->prepare("SELECT COUNT(*) FROM Registo_Lesao rl JOIN Atleta a ON rl.id_atleta = a.id_utilizador JOIN Equipa e ON a.id_equipa = e.id_equipa WHERE DATE_FORMAT(rl.data_lesao, '%Y-%m') = :mes AND $where_sql");
        $stmt_l->execute($p);
        $lesoes_data[] = (int)$stmt_l->fetchColumn();
    }

} catch(PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Estatísticas Globais | AtletaMed</title>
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
            
            <li class="active"><a href="estatisticas_globais.php" data-i18n="side_stats">📊 Estatísticas</a></li>
            <li><a href="comparar.php" data-i18n="side_compare">⚖️ Comparar</a></li>
            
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
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="perfil_clinico">Clínico</span>
                    <div class="icon-circle">👤</div>
                </div>

                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_professional_saude">Profissional de Saúde</span>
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
                    
                    <a href="alterar_password.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b; transition: background 0.2s;" onmouseover="this.style.backgroundColor='#1e293b'" onmouseout="this.style.backgroundColor='transparent'">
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

        <form method="GET" action="estatisticas_globais.php" id="formFiltrosGlobal">
            <header class="estatisticas-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
                <h1 style="margin: 0; font-family: var(--fonte-titulos);" data-i18n="h1_estatisticas_globais">Estatísticas Epidemiológicas Globais</h1>
                 <select name="modalidade" class="form-select filtro-custom filtro-pequeno" style="margin: 0;" onchange="document.getElementById('formFiltrosGlobal').submit();">
        <option value="" data-i18n="opt_todos_desportos">Todos os Desportos</option>
        
        <?php foreach($modalidades as $mod): ?>
            <option value="<?php echo htmlspecialchars($mod); ?>" <?php echo $filtro_modalidade === $mod ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($mod); ?>
            </option>
        <?php endforeach; ?>
    </select>   
            </header>

            <div class="filtros-row">
                <select name="escalao" class="form-select filtro-custom filtro-medio" onchange="document.getElementById('formFiltrosGlobal').submit();">
                    <option value="" data-i18n="filter_all">Todos os Escalões</option>
                    <?php 
                    $impresso_esc = []; 
                    foreach($escaloes as $esc): 
                        $key_esc = '';
                        $esc_lower = strtolower($esc);
                        if (strpos($esc_lower, 'seniores') !== false) $key_esc = 'opt_seniores';
                        elseif (strpos($esc_lower, 'equipa b') !== false || strpos($esc_lower, 'sub-23') !== false) $key_esc = 'opt_equipa_b';
                        elseif (strpos($esc_lower, 'sub-19') !== false) $key_esc = 'opt_sub19';
                        elseif (strpos($esc_lower, 'sub-17') !== false) $key_esc = 'opt_sub17';
                        elseif (strpos($esc_lower, 'sub-15') !== false) $key_esc = 'opt_sub15';
                        elseif (strpos($esc_lower, 'sub-13') !== false) $key_esc = 'opt_sub13';

                
                        if (!empty($key_esc) && in_array($key_esc, $impresso_esc)) continue;
                        if (!empty($key_esc)) $impresso_esc[] = $key_esc;
                    ?>
                        <option value="<?php echo htmlspecialchars($esc); ?>" <?php echo $filtro_escalao === $esc ? 'selected' : ''; ?> <?php echo !empty($key_esc) ? 'data-i18n="'.$key_esc.'"' : ''; ?>>
                            <?php echo htmlspecialchars($esc); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <div class="estatisticas-grid">
            
            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_taxa_incidencia">Taxa de Incidência (Lesões/1000h)</h3>
                <div class="taxa-incidencia-content">
                    <div class="taxa-col">
                        <span class="taxa-label" data-i18n="label_treinos">Treinos</span>
                        <span class="stat-number"><?php echo $taxa_treino_fmt; ?></span>
                    </div>
                    <div class="taxa-divider"></div>
                    <div class="taxa-col">
                        <span class="taxa-label" data-i18n="label_jogos">Jogos</span>
                        <span class="stat-number"><?php echo $taxa_jogo_fmt; ?></span>
                    </div>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_dias_paragem">Dias de Paragem Médios</h3>
                <div class="stat-single-content">
                    <span class="stat-number"><?php echo str_replace('.', ',', $dias_medios); ?></span>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_dist_lesoes">Distribuição de Lesões por Zona Corporal</h3>
                <div style="position: relative; height: 280px; width: 100%;">
                    <canvas id="chartDistGlobal"></canvas>
                </div>
            </div>

            <div class="card stat-card">
                <h3 class="stat-title" data-i18n="stat_carga_vs_lesoes">Carga Física (min) vs Número de Lesões</h3>
                <div style="position: relative; height: 280px; width: 100%;">
                    <canvas id="chartCargaGlobal"></canvas>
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

        // Guardamos o gráfico numa variável (chartDist) para o podermos atualizar depois!
        const chartDist = new Chart(document.getElementById('chartDistGlobal'), {
            type: 'pie',
            data: { 
                labels: <?php echo json_encode($zonas_labels); ?>, 
                datasets: [{ 
                    data: <?php echo json_encode($zonas_data); ?>, 
                    backgroundColor: <?php echo json_encode($zonas_colors); ?> 
                }] 
            },
            options: { responsive: true, maintainAspectRatio: false }
        });

        // Gráfico de Barras Duplo (Carga Mês vs Lesões Mês)
        const chartCarga = new Chart(document.getElementById('chartCargaGlobal'), {
            type: 'bar',
            data: { 
                labels: <?php echo json_encode($meses_labels); ?>, 
                datasets: [
                    { 
                        type: 'bar',
                        label: 'Carga Física (min)', 
                        data: <?php echo json_encode($carga_data); ?>, 
                        backgroundColor: '#42E2D3',
                        yAxisID: 'y'
                    },
                    { 
                        type: 'line',
                        label: 'Número de Lesões', 
                        data: <?php echo json_encode($lesoes_data); ?>, 
                        borderColor: '#FF6B6B',
                        backgroundColor: '#FF6B6B',
                        borderWidth: 3,
                        tension: 0.3,
                        yAxisID: 'y1'
                    }
                ] 
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                scales: { 
                    y: { 
                        beginAtZero: true, 
                        type: 'linear', 
                        position: 'left', 
                        title: { display: true, text: 'Minutos de Sessão' } 
                    },
                    y1: { 
                        beginAtZero: true, 
                        type: 'linear', 
                        position: 'right', 
                        grid: { drawOnChartArea: false }, 
                        title: { display: true, text: 'Qtd. Lesões' }, 
                        ticks: { stepSize: 1 } 
                    }
                } 
            }
        });

        async function atualizarGraficosTraduzidos(lang) {
            try {
                // Vai buscar o ficheiro JSON
                const response = await fetch('traducoes.json');
                const traducoes = await response.json();
                
                if (traducoes[lang]) {
                    const dic = traducoes[lang];

                    // Traduzir Gráfico de Barras
                    // Legendas (Topo)
                    chartCarga.data.datasets[0].label = dic['label_carga_fisica'] || 'Carga Física (min)';
                    chartCarga.data.datasets[1].label = dic['label_num_lesoes'] || 'Número de Lesões';
                    // Eixos Laterais (Esquerda e Direita)
                    chartCarga.options.scales.y.title.text = dic['label_minutos_treino'] || 'Minutos de Sessão';
                    chartCarga.options.scales.y1.title.text = dic['label_qtd_lesoes'] || 'Qtd. Lesões';
                    
                    // Traduzir Gráfico Circular 
                    // Percorremos as labels (nomes das partes do corpo) do gráfico
                    const novasLabelsCircular = chartDist.data.labels.map(labelPt => {
                        if (labelPt === 'Sem dados registados') return dic['txt_sem_dados'] || 'No records';
                        if (labelPt === 'Não definida') return dic['txt_desconhecida'] || 'Unknown';
                        
                        // Criamos a chave JSON exata: DB_Anca_coxa, DB_Joelho, etc.
                        const chaveMapeamento = 'DB_' + labelPt; 
                        return dic[chaveMapeamento] || labelPt; // Se não encontrar no JSON, mantém o original Pt
                    });
                    
                    // Injetamos as novas labels traduzidas
                    chartDist.data.labels = novasLabelsCircular;

                    // --- Manda ambos os gráficos redesenharem-se! ---
                    chartCarga.update();
                    chartDist.update();
                }
            } catch(e) {
                console.error("Erro ao traduzir os gráficos:", e);
            }
        }

        // Traduz o gráfico logo ao abrir a página (se a pessoa já tiver o Inglês guardado)
        const linguaGuardadaGlobais = localStorage.getItem('preferredLang') || 'pt';
        atualizarGraficosTraduzidos(linguaGuardadaGlobais);

        // Traduz o gráfico sempre que a pessoa muda a língua no dropdown do menu
        const seletorLinguaGlobais = document.getElementById('language-select');
        if (seletorLinguaGlobais) {
            seletorLinguaGlobais.addEventListener('change', function(e) {
                atualizarGraficosTraduzidos(e.target.value);
            });
        }
    </script>
    <script src="tradutor.js"></script>
</body>
</html>