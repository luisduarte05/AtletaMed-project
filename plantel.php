<?php
session_start();

if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 3) {
    header("Location: login.php");
    exit;
}
require 'conexao.php'; // Ligação à base de dados adicionada aqui!
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>O Meu Plantel | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li><a href="treinador.php"><span data-i18n="side_overview">👁️ Visão Geral</span></a></li>
            
            <li class="active"><a href="plantel.php"><span data-i18n="side_my_squad">📋 O meu plantel</span></a></li>
            
            <li><a href="registar_treino.php"><span data-i18n="side_reg_training">⚽ Registar treino</span></a></li>
            
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            
            <li><a href="estatisticas_treinador.php"><span data-i18n="side_stats">📊 Estatísticas</span></a></li>
            <li><a href="comparar_treinador.php"><span data-i18n="side_compare">⚖️ Comparar</span></a></li>
            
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

        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
            <h1 class="welcome-text" style="margin-bottom: 0;" data-i18n="h1_gestao_plantel">Gestão do Plantel</h1>
            <a href="adicionar_atleta.php" class="btn" style="color: white; display: flex; align-items: center; gap: 8px; text-decoration: none;">
            <button class="btn" style="background-color: var(--cor-azul-sidebar); color: white; display: flex; align-items: center; gap: 8px;">
                <span>➕</span> <span data-i18n="btn_adicionar_atleta">Adicionar Atleta</span>
            </button>
            </a>
        </div>

        <section class="atleta-table-container">
            
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 data-i18n="h3_lista_completa">Lista Completa de Atletas</h3>
                
                <div style="display: flex; gap: 15px;">
                    <select id="filtroPosicao" class="form-select" style="width: 200px; padding: 8px 15px;">
                        <option value="todos" selected data-i18n="opt_todas_posicoes">Todas as Posições</option>
                        <option value="Guarda-Redes" data-i18n="opt_guarda_redes">Guarda-Redes</option>
                        <option value="Defesa" data-i18n="opt_defesa">Defesa</option>
                        <option value="Médio" data-i18n="opt_medio">Médio</option>
                        <option value="Avançado" data-i18n="opt_avancado">Avançado</option>
                    </select>

                    <select id="filtroEstado" class="form-select" style="width: 200px; padding: 8px 15px;">
                        <option value="" disabled selected data-i18n="opt_estado_clinico">Estado Clínico</option>
                        <option value="apto" data-i18n="opt_aptos">Aptos</option>
                        <option value="inapto" data-i18n="opt_nao_aptos">Não Aptos</option>
                        <option value="condicionado" data-i18n="opt_condicionados">Condicionados</option>
                        <option value="todos" data-i18n="filter_all">Todos os Estados</option>
                    </select>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th style="text-align: center;" data-i18n="th_numero">Nº</th>
                        <th style="text-align: left;" data-i18n="th_nome_atleta">Nome do Atleta</th>
                        <th style="text-align: center;" data-i18n="th_posicao">Posição</th>
                        <th style="text-align: center;" data-i18n="opt_estado_clinico">Estado Clínico</th>
                        <th style="text-align: center;" data-i18n="th_carga_semanal">Carga Semanal</th>
                        <th style="text-align: center;" data-i18n="th_data_nascimento">Data de Nascimento</th>
                    </tr>
                </thead>
                <tbody id="tabelaAtletas">
                    <?php
                    try {
                        // 1. Descobrir a equipa do treinador
                        $stmt_equipa = $conn->prepare("SELECT id_equipa FROM Treinador WHERE id_utilizador = :id_treinador");
                        $stmt_equipa->bindParam(':id_treinador', $_SESSION['id_utilizador']);
                        $stmt_equipa->execute();
                        $treinador = $stmt_equipa->fetch(PDO::FETCH_ASSOC);


                        if ($treinador && $treinador['id_equipa']) {
                            $id_equipa = $treinador['id_equipa'];
                            
                            $_SESSION['id_equipa_atual'] = $id_equipa;
                            
                            // 2. Buscar os atletas da equipa E somar os minutos da Exposicao_Fisica!
                            $stmt_atletas = $conn->prepare("
                                SELECT u.id_utilizador, u.nome, a.estado_clinico, a.posicao, a.data_nascimento,
                                       COALESCE((SELECT SUM(minutos) FROM Exposicao_Fisica WHERE id_atleta = u.id_utilizador), 0) AS total_minutos
                                FROM Utilizador u
                                INNER JOIN Atleta a ON u.id_utilizador = a.id_utilizador
                                WHERE a.id_equipa = :id_equipa
                                ORDER BY u.nome ASC
                            ");
                            $stmt_atletas->bindParam(':id_equipa', $id_equipa);
                            $stmt_atletas->execute();
                            $atletas = $stmt_atletas->fetchAll(PDO::FETCH_ASSOC);

                            if (count($atletas) > 0) {
                                $contador = 1;
                                foreach ($atletas as $atleta) {
                                    echo '<tr class="linha-atleta" data-posicao="'.htmlspecialchars($atleta['posicao'] ?? 'Indefinido').'" style="border-bottom: 1px solid #eee;">';
                                    
                                    // Nº
                                    echo '<td style="text-align: center; color: var(--cor-texto-secundario);">' . $contador . '</td>';
                                    
                                    // Nome
                                    echo '<td style="text-align: left; font-weight: bold;">' . htmlspecialchars($atleta['nome']) . '</td>';
                                    
                                    // Posição mapeada para as chaves existentes do teu JSON
                                    $pos_traducao = '';
                                    if (($atleta['posicao'] ?? '') === 'Guarda-Redes') $pos_traducao = 'opt_guarda_redes';
                                    elseif (($atleta['posicao'] ?? '') === 'Defesa') $pos_traducao = 'opt_defesa';
                                    elseif (($atleta['posicao'] ?? '') === 'Médio') $pos_traducao = 'opt_medio';
                                    elseif (($atleta['posicao'] ?? '') === 'Avançado') $pos_traducao = 'opt_avancado';
                                    
                                    echo '<td style="text-align: center; color: var(--cor-texto-secundario);" data-i18n="' . $pos_traducao . '">' . htmlspecialchars($atleta['posicao'] ?? '--') . '</td>';
                                    
                                    // Estado Clínico mapeado para status_unfit / status_fit do teu JSON
                                    echo '<td style="text-align: center;">';
                                    if ($atleta['estado_clinico'] === 'Inapto') {
                                        echo '<span class="status-dot status-nao-apto" style="display:inline-block; margin-right:5px;"></span> <span data-i18n="status_unfit">Inapto</span>';
                                    } else {
                                        echo '<span class="status-dot status-apto" style="display:inline-block; margin-right:5px;"></span> <span data-i18n="status_fit">Apto</span>';
                                    }
                                    echo '</td>';
                                    
                                    // Carga Semanal
                                    echo '<td style="text-align: center; font-weight: bold; color: var(--cor-azul-sidebar);">' . $atleta['total_minutos'] . ' min</td>';
                                    
                                    // Data de Nascimento
                                    echo '<td style="text-align: center; color: var(--cor-texto-secundario);">';
                                    echo !empty($atleta['data_nascimento']) ? date('d/m/Y', strtotime($atleta['data_nascimento'])) : '--';
                                    echo '</td>';
                                    
                                    echo '</tr>';
                                    $contador++;
                                }
                            } else {
                                echo '<tr>
                                        <td colspan="6" style="text-align: center; padding: 40px; color: var(--cor-texto-secundario);">
                                            <em data-i18n="txt_sem_dados_atletas">Sem dados disponíveis. Os atletas serão carregados a partir da Base de Dados.</em>
                                        </td>
                                      </tr>';
                            }
                        } else {
                            echo '<tr>
                                    <td colspan="6" style="text-align: center; padding: 40px; color: var(--cor-texto-secundario);">
                                        <em>Ainda não lhe foi atribuída uma equipa na Base de Dados.</em>
                                    </td>
                                  </tr>';
                        }
                    } catch(PDOException $e) {
                        echo '<tr><td colspan="6" style="text-align: center; color: red; padding: 40px;">Erro na Base de Dados: ' . $e->getMessage() . '</td></tr>';
                    }
                    ?>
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
        // O Filtro original do Estado mantido igualzinho
        document.getElementById('filtroEstado').addEventListener('change', function() {
            const estadoSelecionado = this.value;
            const idEquipa = <?php echo isset($_SESSION['id_equipa_atual']) ? $_SESSION['id_equipa_atual'] : 0; ?>;
            const tbody = document.getElementById('tabelaAtletas');

            if (idEquipa === 0) return;

            tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 20px;">A filtrar atletas...</td></tr>';

            fetch(`filtrar_atletas.php?estado=${estadoSelecionado}&id_equipa=${idEquipa}`)
                .then(response => response.text())
                .then(html => {
                    tbody.innerHTML = html;
                })
                .catch(error => {
                    console.error('Erro ao filtrar:', error);
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: red;">Erro ao processar o filtro.</td></tr>';
                });
        });

        // O NOVO Filtro das Posições
        document.getElementById('filtroPosicao').addEventListener('change', function() {
            const posicaoSelecionada = this.value;
            const linhas = document.querySelectorAll('.linha-atleta');

            linhas.forEach(linha => {
                const posicaoAtleta = linha.getAttribute('data-posicao');
                
                if (posicaoSelecionada === 'todos') {
                    linha.style.display = ''; 
                } else if (posicaoAtleta === posicaoSelecionada) {
                    linha.style.display = ''; 
                } else {
                    linha.style.display = 'none'; 
                }
            });
        });
    </script>
    <script src="tradutor.js"></script>
</body>
</html>