<?php
session_start();
require 'conexao.php';

// Proteção: Só deixa entrar se estiver logado e se for Diretor Técnico (Perfil 2)
if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 2) {
    header("Location: login.php");
    exit;
}

$id_clube = $_SESSION['id_clube'];
$total_atletas = 0;
$total_inaptos = 0;
$lista_equipas = [];
$equipa_maior_carga = "Sem dados";
$minutos_maior_carga = 0;

try {
    // 1. Contar Total de Atletas deste Clube
    $stmt_total = $conn->prepare("SELECT COUNT(*) FROM Atleta a JOIN Utilizador u ON a.id_utilizador = u.id_utilizador WHERE u.id_clube = :id_clube");
    $stmt_total->bindParam(':id_clube', $id_clube);
    $stmt_total->execute();
    $total_atletas = $stmt_total->fetchColumn();

    // 2. Contar Atletas Inaptos (Lesionados)
    $stmt_inaptos = $conn->prepare("SELECT COUNT(*) FROM Atleta a JOIN Utilizador u ON a.id_utilizador = u.id_utilizador WHERE u.id_clube = :id_clube AND a.estado_clinico != 'Apto'");
    $stmt_inaptos->bindParam(':id_clube', $id_clube);
    $stmt_inaptos->execute();
    $total_inaptos = $stmt_inaptos->fetchColumn();

    // 3. Puxar todas as Equipas do clube e cruzar dados
    $sql_equipas = "
        SELECT e.id_equipa, e.nome_equipa, e.escalao, e.modalidade,
               (SELECT COUNT(*) FROM Atleta WHERE id_equipa = e.id_equipa) as num_atletas,
               (SELECT COUNT(*) FROM Atleta WHERE id_equipa = e.id_equipa AND estado_clinico != 'Apto') as num_inaptos,
               (SELECT u.nome FROM Treinador t JOIN Utilizador u ON t.id_utilizador = u.id_utilizador WHERE t.id_equipa = e.id_equipa LIMIT 1) as nome_treinador
        FROM Equipa e
        WHERE e.id_clube = :id_clube
        ORDER BY e.modalidade ASC, e.escalao ASC
    ";
    $stmt_equipas = $conn->prepare($sql_equipas);
    $stmt_equipas->bindParam(':id_clube', $id_clube);
    $stmt_equipas->execute();
    $lista_equipas = $stmt_equipas->fetchAll(PDO::FETCH_ASSOC);

    // 3.1 Organizar equipas por modalidade para o filtro dinâmico
    $equipas_agrupadas = [];
    foreach ($lista_equipas as $eq) {
        $mod = $eq['modalidade'] ? $eq['modalidade'] : 'Sem Modalidade';
        if (!isset($equipas_agrupadas[$mod])) {
            $equipas_agrupadas[$mod] = [];
        }
        if (!in_array($eq['escalao'], $equipas_agrupadas[$mod])) {
            $equipas_agrupadas[$mod][] = $eq['escalao'];
        }
    }

    // 4. Descobrir a Equipa com Maior Carga (Soma de minutos na Exposicao_Fisica)
    $stmt_carga = $conn->prepare("
        SELECT e.nome_equipa, e.escalao, SUM(ef.minutos) as total_minutos
        FROM Exposicao_Fisica ef
        JOIN Atleta a ON ef.id_atleta = a.id_utilizador
        JOIN Equipa e ON a.id_equipa = e.id_equipa
        WHERE e.id_clube = :id_clube
        GROUP BY e.id_equipa
        ORDER BY total_minutos DESC
        LIMIT 1
    ");
    $stmt_carga->bindParam(':id_clube', $id_clube);
    $stmt_carga->execute();
    $resultado_carga = $stmt_carga->fetch(PDO::FETCH_ASSOC);

    if ($resultado_carga && $resultado_carga['total_minutos'] > 0) {
        $equipa_maior_carga = $resultado_carga['nome_equipa'] . ' (' . $resultado_carga['escalao'] . ')';
        $minutos_maior_carga = $resultado_carga['total_minutos'];
    }

} catch(PDOException $e) {
    die("Erro ao carregar dashboard: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visão Global Institucional | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li class="active"><a href="dashboard_diretor.php"><span data-i18n="side_visao_clube">📊 Visão Global (Clube)</span></a></li>
            <li style="margin-top: 60px;">
                <a href="logout.php" class="link-sair" data-i18n="side_logout" >🚪 Sair</a>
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
                    
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="perfil_diretor">Diretor Técnico</span>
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
        
        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 30px;">
            <div>
                <h1 class="welcome-text" style="margin-bottom: 5px;"><span data-i18n="hello">Olá, </span><?php echo htmlspecialchars($_SESSION['nome']); ?>!</h1>
                <h2 style="margin-bottom: 0; color: var(--cor-texto-secundario); font-size: 22px;" data-i18n="h1_visao_global">Visão global</h2>
            </div>
            
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 14px; color: var(--cor-texto-secundario); font-weight: bold;" data-i18n="label_filtrar_visao">Filtrar Visão:</span>
                <select id="filtro-escalao" onchange="filtrarTabela()" class="form-select" style="width: auto; margin-bottom: 0; padding-top: 8px; padding-bottom: 8px; font-weight: bold; color: var(--cor-azul-sidebar);">
                    <option value="todos" data-i18n="opt_todas_equipas">Todas as equipas</option>
                    
                    <?php foreach ($equipas_agrupadas as $mod => $escaloes_unicos): 
                        // Preparar etiqueta de tradução da modalidade
                        $key_mod = '';
                        $m_lower = strtolower($mod);
                        if (strpos($m_lower, 'futebol') !== false) $key_mod = 'opt_futebol';
                        elseif (strpos($m_lower, 'futsal') !== false) $key_mod = 'opt_futsal';
                        elseif (strpos($m_lower, 'basquetebol') !== false) $key_mod = 'opt_basket';
                        elseif (strpos($m_lower, 'andebol') !== false) $key_mod = 'opt_andebol';
                        elseif (strpos($m_lower, 'volei') !== false) $key_mod = 'opt_volei';
                        elseif (strpos($m_lower, 'patins') !== false) $key_mod = 'opt_hoquei';
                    ?>
                        <optgroup label="<?php echo htmlspecialchars($mod); ?>" <?php echo $key_mod ? 'data-i18n="'.$key_mod.'"' : ''; ?>>
                            <?php foreach ($escaloes_unicos as $esc): 
                                // Preparar etiqueta de tradução do escalão
                                $key_esc = '';
                                $e_lower = strtolower($esc);
                                if (strpos($e_lower, 'seniores') !== false) $key_esc = 'opt_seniores';
                                elseif (strpos($e_lower, 'equipa b') !== false || strpos($e_lower, 'sub-23') !== false) $key_esc = 'opt_equipa_b';
                                elseif (strpos($e_lower, 'sub-19') !== false) $key_esc = 'opt_sub19';
                                elseif (strpos($e_lower, 'sub-17') !== false) $key_esc = 'opt_sub17';
                                elseif (strpos($e_lower, 'sub-15') !== false) $key_esc = 'opt_sub15';
                                elseif (strpos($e_lower, 'sub-13') !== false) $key_esc = 'opt_sub13';
                                
                                // O valor do filtro vai ser a Modalidade + Escalão (Ex: Futebol_Seniores) para não haver confusão
                                $valor_filtro = htmlspecialchars($mod . '_' . $esc);
                            ?>
                                <option value="<?php echo $valor_filtro; ?>" <?php echo $key_esc ? 'data-i18n="'.$key_esc.'"' : ''; ?>>
                                    <?php echo htmlspecialchars($esc); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <section class="stats-container" style="grid-template-columns: repeat(3, 1fr);">
            <div class="card" style="border-top: 4px solid var(--cor-azul-sidebar);">
                <h3 data-i18n="stat_total_atletas">Total de Atletas Registados</h3>
                <span class="big-number" style="color: #333;"><?php echo $total_atletas; ?></span>
                <p style="color: #999;"><span data-i18n="no_teu_clube">No teu clube</span></p>
            </div>
            <div class="card" style="border-top: 4px solid var(--cor-vermelho-status);">
                <h3 data-i18n="stat_lesoes_clube">Lesões Ativas no Clube</h3>
                <span class="big-number" style="color: #333;"><?php echo $total_inaptos; ?></span>
                <p style="color: #999;" data-i18n="inaptos_atualmente">Atletas inaptos atualmente</p>
            </div>
            <div class="card" style="border-top: 4px solid var(--cor-btn-entrar);">
                <h3 data-i18n="stat_equipa_carga">Equipa com Maior Carga</h3>
                <?php if ($minutos_maior_carga > 0): ?>
                    <span class="big-number" style="font-size: 20px; color: var(--cor-azul-sidebar); padding-top: 10px;"><?php echo htmlspecialchars($equipa_maior_carga); ?></span>
                    <p style="color: #999; font-weight: bold; margin-top: 5px;"><?php echo $minutos_maior_carga; ?> <span data-i18n="minutos_totais">minutos totais</span></p>
                <?php else: ?>
                    <span class="big-number" style="font-size: 24px; padding-top: 10px; color: #ccc;">Sem dados</span>
                    <p style="color: #999;">Requer histórico de treinos</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="atleta-table-container">
            <h3 data-i18n="title_comparativo_escalao">Comparativo epidemiológico por escalão</h3>
            <p style="color: var(--cor-texto-secundario); font-size: 14px; margin-bottom: 20px;" data-i18n="desc_comparativo">Visão agregada do estado de saúde e exposição de todas as equipas registadas.</p>
            
            <table>
                <thead>
                    <tr>
                        <th data-i18n="th_escalao_equipa">Escalão / Equipa</th>
                        <th style="text-align: center;" data-i18n="th_num_atletas">Nº Atletas</th>
                        <th style="text-align: center;" data-i18n="th_atletas_inaptos">Atletas Inaptos</th>
                        <th data-i18n="th_treinador_resp">Treinador Responsável</th>
                    </tr>
                </thead>
                <tbody>
                    <tbody>
                    <?php if (count($lista_equipas) > 0): ?>
                        <?php foreach($lista_equipas as $equipa): ?>
                            <?php 
                                // Cria o ID único para o Javascript filtrar corretamente
                                $mod_atual = $equipa['modalidade'] ? $equipa['modalidade'] : 'Sem Modalidade';
                                $filtro_val = htmlspecialchars($mod_atual . '_' . $equipa['escalao']);
                            ?>
                            <tr class="linha-tabela-equipa" data-filtro="<?php echo $filtro_val; ?>">
                                <td style="font-weight: bold;"><?php echo htmlspecialchars($equipa['nome_equipa'] . ' (' . $equipa['escalao'] . ')'); ?></td>
                                <td style="text-align: center;"><?php echo $equipa['num_atletas']; ?></td>
                                <td style="text-align: center; color: <?php echo $equipa['num_inaptos'] > 0 ? 'var(--cor-vermelho-status)' : 'var(--cor-verde-status)'; ?>; font-weight: bold;">
                                    <?php echo $equipa['num_inaptos']; ?>
                                </td>
                                <td><?php echo $equipa['nome_treinador'] ? htmlspecialchars($equipa['nome_treinador']) : '<span style="color:#999; font-style:italic;" data-i18n="sem_treinador">Sem treinador</span>'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 40px 20px; color: var(--cor-texto-secundario);">
                                <div style="font-size: 24px; margin-bottom: 10px;">📊</div>
                                <strong><span data-i18n="n_existem_equipas">Ainda não existem equipas criadas no clube.</span></strong><br>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
        
    </main>
    <script>
        function filtrarTabela() {
            const filtro = document.getElementById("filtro-escalao").value;
            const linhas = document.querySelectorAll(".linha-tabela-equipa");
            
            linhas.forEach(linha => {
                if (filtro === "todos" || linha.getAttribute("data-filtro") === filtro) {
                    linha.style.display = "";
                } else {
                    linha.style.display = "none"; 
                }
            });
        }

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