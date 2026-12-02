<?php
session_start();
require_once 'conexao.php'; // Garante a ligação à BD

// --- AJAX: Carregar apenas os Atletas APTOS ---
if (isset($_GET['ajax_escalao'])) {
    header('Content-Type: application/json; charset=utf-8');
    $escalao_slug = $_GET['ajax_escalao'];

    try {
        if ($escalao_slug === 'todos') {
            $query = "SELECT a.id_utilizador, a.posicao, u.nome 
                      FROM Atleta a
                      INNER JOIN Utilizador u ON a.id_utilizador = u.id_utilizador
                      WHERE a.estado_clinico = 'Apto'";
            $stmt = $conn->query($query);
            $atletas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $mapeamento_equipas = [
                'm_seniores' => 1, 'm_b' => 2, 'm_sub19' => 3, 'm_sub17' => 4,
                'm_sub15' => 5, 'm_sub13' => 6, 'f_seniores' => 7, 'f_sub19' => 8, 'f_sub15' => 9
            ];

            if (!array_key_exists($escalao_slug, $mapeamento_equipas)) {
                echo json_encode([]);
                exit;
            }

            $id_equipa_alvo = $mapeamento_equipas[$escalao_slug];

            $query = "SELECT a.id_utilizador, a.posicao, u.nome 
                      FROM Atleta a
                      INNER JOIN Utilizador u ON a.id_utilizador = u.id_utilizador
                      WHERE a.id_equipa = :id_equipa AND a.estado_clinico = 'Apto'";
            $stmt = $conn->prepare($query);
            $stmt->execute([':id_equipa' => $id_equipa_alvo]);
            $atletas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        echo json_encode($atletas);
        exit;
    } catch (PDOException $e) {
        echo json_encode(["erro" => "Erro na BD: " . $e->getMessage()]);
        exit;
    }
}

$mensagem_sucesso = "";
$mensagem_erro = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['id_atleta'])) {
    try {
        $id_medico_real = $_SESSION['id_utilizador']; 
        $id_atleta_real = $_POST['id_atleta']; 

        // Cálculo dos dias de paragem
        $dias_paragem = null;
        if (!empty($_POST['data_lesao']) && !empty($_POST['data_regresso'])) {
            $data_inicio = new DateTime($_POST['data_lesao']);
            $data_fim = new DateTime($_POST['data_regresso']);
            if ($data_fim > $data_inicio) {
                $dias_paragem = $data_fim->diff($data_inicio)->days;
            }
        }

        // Inserir na tabela (Com a coluna dos dias calculados!)
        $sql_insert = "INSERT INTO Registo_Lesao 
            (id_atleta, id_medico, data_lesao, zona_corpo, mecanismo_lesao, tipo_lesao, dias_paragem_estimados, estado_lesao) 
            VALUES 
            (:id_atleta, :id_medico, :dl, :zc, :ml, :tl, :dpe, 'Ativa')";
        
        $stmt = $conn->prepare($sql_insert);
        $stmt->execute([
            ':id_atleta' => $id_atleta_real,
            ':id_medico' => $id_medico_real,
            ':dl' => empty($_POST['data_lesao']) ? null : $_POST['data_lesao'],
            ':zc' => $_POST['zona_corpo'] ?? null,
            ':ml' => $_POST['mecanismo_lesao'] ?? null,
            ':tl' => $_POST['tipo_lesao'] ?? null,
            ':dpe' => $dias_paragem
        ]);

        // Atualizar para Inapto
        $sql_update = "UPDATE Atleta SET estado_clinico = 'Inapto' WHERE id_utilizador = :id_atleta";
        $stmt_up = $conn->prepare($sql_update);
        $stmt_up->execute([':id_atleta' => $id_atleta_real]);

        $mensagem_sucesso = '<span data-i18n="msg_lesao_sucesso">Registo Clínico guardado com sucesso! O Atleta está agora INAPTO.</span>';

    } catch (PDOException $e) {
        $mensagem_erro = '<span data-i18n="msg_erro_bd">Erro na base de dados: </span>' . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title data-i18n="title_reg_injury">Registo de Lesão | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

<aside class="sidebar">
    <div class="logo">AtletaMed</div>
    <ul class="sidebar-menu">
        <li><a href="clinico.php"><span data-i18n="side_overview">👁️ Visão Geral</span></a></li>
        <li><a href="atletas_inaptos.php"><span data-i18n="side_unfit">🤕 Atletas Inaptos</span></a></li>
        <li class="active"><a href="registo_lesao.php"><span data-i18n="side_reg_injury">🦴 Registar lesão</span></a></li>
        <li><a href="registo_doenca.php"><span data-i18n="side_reg_illness">🦠 Registar doença</span></a></li>
        <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
        <li><a href="estatisticas_globais.php"><span data-i18n="side_stats">📊 Estatísticas</span></a></li>
        <li><a href="comparar.php"><span data-i18n="side_compare">⚖️ Comparar</span></a></li>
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
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="perfil_clinico">Clínico</span>
                    <div class="icon-circle">👤</div>
                </div>
                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_clinico">Clínico</span>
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

        <h1 class="welcome-text" data-i18n="h1_registar_nova_lesao">Registar nova lesão</h1>

        <?php if(!empty($mensagem_sucesso)): ?>
            <div style="background-color: #d4edda; color: #155724; padding: 15px; margin-bottom: 20px; border-radius: 5px; border-left: 5px solid #28a745;">
                <?php echo $mensagem_sucesso; ?>
            </div>
        <?php endif; ?>
        <?php if(!empty($mensagem_erro)): ?>
            <div style="background-color: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border-radius: 5px; border-left: 5px solid #dc3545;">
                <?php echo $mensagem_erro; ?>
            </div>
        <?php endif; ?>

        <form action="registo_lesao.php" method="POST" class="form-container form-premium borda-lesao">
            
            <div class="form-grid-2x2">
                
                <div class="form-grid-quadrado">
                    <h3 class="section-title" data-i18n="sec_identificacao_datas">1. Identificação e Datas</h3>
                    
                    <div class="form-col">
                        <label data-i18n="lbl_escalao">Escalão</label>
                        <select onchange="carregarAtletasPorEscalao()" id="equipa-select" class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione_escalao">Selecione o escalão...</option>
                            
                            
                            <optgroup label="Futebol Masculino" data-i18n-label="group_futebol_masc">
                                <option value="m_seniores" data-i18n="opt_seniores">Seniores</option>
                                <option value="m_b" data-i18n="opt_equipa_b">Equipa B / Sub-23</option>
                                <option value="m_sub19" data-i18n="opt_sub19">Sub-19 (Juniores)</option>
                                <option value="m_sub17" data-i18n="opt_sub17">Sub-17 (Juvenis)</option>
                                <option value="m_sub15" data-i18n="opt_sub15">Sub-15 (Iniciados)</option>
                                <option value="m_sub13" data-i18n="opt_sub13">Sub-13 (Infantis)</option>
                            </optgroup>
                            
                            <optgroup label="Futebol Feminino" data-i18n-label="group_futebol_fem">
                                <option value="f_seniores" data-i18n="opt_seniores">Seniores</option>
                                <option value="f_sub19" data-i18n="opt_sub19_fem">Sub-19</option>
                                <option value="f_sub15" data-i18n="opt_sub15_fem">Sub-15</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="form-col">
                        <label data-i18n="lbl_identificacao_atleta">Identificação do atleta</label>
                        <select name="id_atleta" id="atleta-select" class="form-select" required>
                            <option value="" disabled selected data-i18n="opt_selecione_atleta">Selecione o atleta...</option>
                        </select>
                    </div>
                    <div style="display: flex; gap: 15px;">
                        <div class="form-col" style="flex: 1;">
                            <label class="calendar-label" data-i18n="lbl_data_lesao">📅 Data lesão</label>
                            <input type="date" name="data_lesao" class="form-date-picker" min="2010-01-01" max="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-col" style="flex: 1;">
                            <label class="calendar-label" data-i18n="lbl_data_registo">📅 Data registo</label>
                            <input type="date" class="form-date-picker" min="2010-01-01" max="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                </div>

                <div class="form-grid-quadrado">
                    <h3 class="section-title" data-i18n="sec_contexto_mecanismo">2. Contexto e Mecanismo</h3>
                    
                    <div class="form-col">
                        <label data-i18n="lbl_competicao_treino">Competição ou treino</label>
                        <select class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                            <option value="competicao" data-i18n="opt_competicao">Competição</option>
                            <option value="treino" data-i18n="opt_treino">Treino</option>
                            <option value="peri" data-i18n="opt_peri_competicao">Atividades peri-competição</option>
                        </select>
                    </div>
                    <div class="form-col">
                        <label data-i18n="lbl_modo_surgimento">Modo de surgimento</label>
                        <select class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                            <option value="agudo_trauma" data-i18n="opt_agudo_trauma">Imediato após trauma agudo</option>
                            <option value="agudo_sem_trauma" data-i18n="opt_agudo_sem_trauma">Imediato mas sem trauma agudo</option>
                            <option value="gradual" data-i18n="opt_gradual">Gradual</option>
                            <option value="misto" data-i18n="opt_misto">Misto</option>
                        </select>
                    </div>
                    <div class="form-col">
                        <label data-i18n="lbl_mecanismo_lesao">Mecanismo de lesão</label>
                        <select name="mecanismo_lesao" class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                            <option value="sem_evento" data-i18n="opt_sem_evento">Sem evento identificável</option>
                            <option value="sem_contacto" data-i18n="opt_sem_contacto">Trauma sem contacto</option>
                            <option value="contacto_atleta" data-i18n="opt_contacto_atleta">Contacto direto com outro atleta</option>
                            <option value="contacto_objeto" data-i18n="opt_contacto_objeto">Contacto direto com um objeto</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-quadrado">
                    <h3 class="section-title" data-i18n="sec_detalhes_lesao">3. Detalhes da Lesão</h3>
                    
                    <div class="form-col">
                        <label data-i18n="lbl_regiao_afetada">Região corporal afetada</label>
                        <select name="zona_corpo" class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione_regiao">Selecione a região...</option>
                            <option value="cabeca" data-i18n="opt_cabeca">Cabeça / Pescoço / Coluna</option>
                            <option value="tronco" data-i18n="opt_tronco">Tronco / Abdómen</option>
                            <option value="ombro_braco" data-i18n="opt_ombro_braco">Ombro / Braço / Cotovelo</option>
                            <option value="mao_punho" data-i18n="opt_mao_punho">Mão / Punho</option>
                            <option value="anca_coxa" data-i18n="opt_anca_coxa">Anca / Virilha / Coxa</option>
                            <option value="joelho" data-i18n="opt_joelho">Joelho</option>
                            <option value="perna_pe" data-i18n="opt_perna_pe">Perna / Tornozelo / Pé</option>
                        </select>
                    </div>
                    <div class="form-col">
                        <label data-i18n="lbl_tipo_lesao">Tipo de lesão</label>
                        <select name="tipo_lesao" class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione_tipo">Selecione o tipo...</option>
                            <option value="concussao" data-i18n="opt_concussao">Concussão / lesão cerebral</option>
                            <option value="fratura" data-i18n="opt_fratura">Fratura óssea / Stress</option>
                            <option value="entorse" data-i18n="opt_entorse">Entorse / Rotura de ligamento</option>
                            <option value="distensao_muscular" data-i18n="opt_distensao_muscular">Distensão / Rotura muscular</option>
                            <option value="contusao_muscular" data-i18n="opt_contusao_muscular">Contusão muscular</option>
                            <option value="tendinopatia" data-i18n="opt_tendinopatia">Tendinopatia / Rotura de tendão</option>
                            <option value="outra" data-i18n="opt_outra_lesao">Outra / Não especificada</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-quadrado">
                    <h3 class="section-title" data-i18n="sec_evolucao_gravidade">4. Evolução e Gravidade</h3>
                    
                    <div class="form-col">
                        <label data-i18n="lbl_historico_lesao">Histórico da Lesão</label>
                        <select class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                            <option value="nova" data-i18n="opt_nova_lesao">Nova lesão</option>
                            <option value="recorrencia" data-i18n="opt_recorrencia">Recorrência após recuperação</option>
                            <option value="exacerbacao" data-i18n="opt_exacerbação">Exacerbação de condição estável</option>
                        </select>
                    </div>
                    <div style="display: flex; gap: 15px;">
                        <div class="form-col" style="flex: 1;">
                            <label data-i18n="lbl_tempo_perdido">Tempo perdido?</label>
                            <select class="form-select">
                                <option value="sim" data-i18n="opt_sim">Sim</option>
                                <option value="nao" data-i18n="opt_nao">Não</option>
                            </select>
                        </div>
                        <div class="form-col" style="flex: 1;">
                            <label class="calendar-label" data-i18n="lbl_regresso">📅 Regresso</label>
                            <input type="date" name="data_regresso" class="form-date-picker" min="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y', strtotime('+2 years')) . '-12-31'; ?>">
                        </div>
                    </div>
                    <div class="form-col">
                        <label data-i18n="lbl_motivo_sem_regresso">Motivo sem regresso (Opcional)</label>
                        <select class="form-select">
                            <option value="" selected data-i18n="opt_nao_aplicavel">Não aplicável (vai regressar)</option>
                            <option value="incapacidade" data-i18n="opt_incapacidade">Incapacidade permanente</option>
                            <option value="outras" data-i18n="opt_outras_razoes">Outras razões</option>
                        </select>
                    </div>
                </div>

            </div>
            <div class="submit-right">
                <button type="submit" class="btn btn-guardar-lesao" data-i18n="btn_guardar_registo_clinico">Guardar Registo Clínico</button>
            </div>
        </form>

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

        function carregarAtletasPorEscalao() {
            const escalaoSelecionado = document.getElementById("equipa-select").value;
            const atletaSelect = document.getElementById("atleta-select");

            atletaSelect.innerHTML = '<option value="" disabled selected>A carregar atletas...</option>';

            if (!escalaoSelecionado) {
                atletaSelect.innerHTML = '<option value="" disabled selected>Selecione um escalão primeiro...</option>';
                return;
            }

            fetch(`registo_lesao.php?ajax_escalao=${escalaoSelecionado}`)
                .then(response => {
                    if (!response.ok) { throw new Error(`Erro do Servidor (Status ${response.status})`); }
                    return response.json(); 
                })
                .then(atletas => {
                    atletaSelect.innerHTML = '<option value="" disabled selected>Selecione o atleta...</option>';
                    
                    if (atletas.length === 0) {
                        atletaSelect.innerHTML = '<option value="" disabled style="color: #94a3b8;">Nenhum atleta apto encontrado para este escalão</option>';
                        return;
                    }

                    atletas.forEach(atleta => {
                        const option = document.createElement("option");
                        option.value = atleta.id_utilizador; 
                        const posicaoTexto = atleta.posicao ? atleta.posicao : 'Sem Posição';
                        option.textContent = `${atleta.nome} (${posicaoTexto})`;
                        atletaSelect.appendChild(option);
                    });
                })
                .catch(error => {
                    console.error("Erro no processamento:", error);
                    atletaSelect.innerHTML = '<option value="" disabled style="color: #ef4444;">Erro ao carregar os dados</option>';
                });
        }
    </script>
    <script src="tradutor.js"></script>
</body>
</html>