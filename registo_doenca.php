<?php
session_start();
require_once 'conexao.php'; // Ligação à BD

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
        if (!empty($_POST['data_doenca']) && !empty($_POST['data_regresso'])) {
            $data_inicio = new DateTime($_POST['data_doenca']);
            $data_fim = new DateTime($_POST['data_regresso']);
            if ($data_fim > $data_inicio) {
                $dias_paragem = $data_fim->diff($data_inicio)->days;
            }
        }

        // Inserir na tabela de Doença (com a coluna dos dias calculados!)
        $sql_insert = "INSERT INTO Registo_Doenca 
            (id_atleta, id_medico, data_doenca, sistema_organico, etiologia, historico, dias_paragem_estimados, estado_doenca) 
            VALUES 
            (:id_atleta, :id_medico, :dd, :so, :et, :hi, :dpe, 'Ativa')";
        
        $stmt = $conn->prepare($sql_insert);
        $stmt->execute([
            ':id_atleta' => $id_atleta_real,
            ':id_medico' => $id_medico_real,
            ':dd' => empty($_POST['data_doenca']) ? null : $_POST['data_doenca'],
            ':so' => $_POST['sistema_organico'] ?? null,
            ':et' => $_POST['etiologia'] ?? null,
            ':hi' => $_POST['historico'] ?? null,
            ':dpe' => $dias_paragem
        ]);

        // Atualizar para Inapto
        $sql_update = "UPDATE Atleta SET estado_clinico = 'Inapto' WHERE id_utilizador = :id_atleta";
        $stmt_up = $conn->prepare($sql_update);
        $stmt_up->execute([':id_atleta' => $id_atleta_real]);

        $mensagem_sucesso = "Registo Clínico guardado com sucesso! O Atleta está agora INAPTO.";

    } catch (PDOException $e) {
        $mensagem_erro = "Erro na base de dados: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title data-i18n="title_reg_illness">Registo de Doença | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
    <style>.form-select option { color: #1e293b; background-color: #ffffff}</style>
</head>
<body class="dashboard-body">

<aside class="sidebar">
    <div class="logo">AtletaMed</div>
    <ul class="sidebar-menu">
        <li><a href="clinico.php" data-i18n="side_overview">👁️ Visão Geral</a></li>
        <li><a href="atletas_inaptos.php" data-i18n="side_unfit">🤕 Atletas Inaptos</a></li>
        <li><a href="registo_lesao.php" data-i18n="side_reg_injury">🦴 Registar lesão</a></li>
        <li class="active"><a href="registo_doenca.php" data-i18n="side_reg_illness">🦠 Registar doença</a></li>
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

        <h1 class="welcome-text" data-i18n="h1_reg_illness">Registar nova doença</h1>

        <?php if(!empty($mensagem_sucesso)): ?>
            <div style="background-color: #d4edda; color: #155724; padding: 15px; margin-bottom: 20px; border-radius: 5px; border-left: 5px solid #28a745;">
                ✅ <strong><?php echo $mensagem_sucesso; ?></strong>
            </div>
        <?php endif; ?>
        <?php if(!empty($mensagem_erro)): ?>
            <div style="background-color: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border-radius: 5px; border-left: 5px solid #dc3545;">
                ❌ <strong><?php echo $mensagem_erro; ?></strong>
            </div>
        <?php endif; ?>

        <form action="registo_doenca.php" method="POST" class="form-container form-premium borda-doenca">
            
            <div class="form-section">
                <h3 class="section-title" data-i18n="sec_identificacao_datas">Identificação e Datas</h3>
                <div class="form-row">
                    <div class="form-col">
                        <label data-i18n="lbl_escalao">Escalão</label>
                        <select onchange="carregarAtletasPorEscalao()" id="equipa-select" class="form-select">
                            <option value="" disabled selected data-i18n="opt_selecione_escalao">Selecione o escalão...</option>
                            
                            
                            <optgroup label="Futebol Masculino" data-i18n="optgroup_male_football">
                                <option value="m_seniores" data-i18n="opt_seniores">Seniores</option>
                                <option value="m_b" data-i18n="opt_equipa_b">Equipa B / Sub-23</option>
                                <option value="m_sub19" data-i18n="opt_sub19_juniores">Sub-19 (Juniores)</option>
                                <option value="m_sub17" data-i18n="opt_sub17">Sub-17 (Juvenis)</option>
                                <option value="m_sub15" data-i18n="opt_sub15_iniciados">Sub-15 (Iniciados)</option>
                                <option value="m_sub13" data-i18n="opt_sub13">Sub-13 (Infantis)</option>
                            </optgroup>
                            
                            <optgroup label="Futebol Feminino" data-i18n="optgrp_futebol_feminino">
                                <option value="f_seniores" data-i18n="opt_seniores">Seniores</option>
                                <option value="f_sub19" data-i18n="opt_sub19">Sub-19</option>
                                <option value="f_sub15" data-i18n="opt_sub15">Sub-15</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="form-col">
                        <label data-i18n="label_athlete_id">Identificação do atleta</label>
                        <select name="id_atleta" id="atleta-select" class="form-select" required>
                            <option value="" disabled selected data-i18n="opt_selecionar_jogador">Selecione o atleta...</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-col">
                        <label class="calendar-label" data-i18n="label_onset_date">📅 Data do início dos sintomas</label>
                        <input type="date" name="data_doenca" class="form-date-picker" min="2010-01-01" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-col">
                        <label class="calendar-label" data-i18n="label_reg_date">📅 Data do registo</label>
                        <input type="date" class="form-date-picker" min="2010-01-01" max="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
            </div>

            <hr class="form-divider" style="margin: 30px 0;">

            <div class="form-section">
                <h3 class="section-title" data-i18n="heading_clinical_data">Dados Clínicos</h3>
                <div class="form-row">
                    <div class="form-col">
                        <label data-i18n="label_organic_system">Sistema orgânico</label>
                        <select name="sistema_organico" id="sistema-select" class="form-select">
                            <option value="" disabled selected data-i18n="opt_select_system">Selecione o sistema...</option>
                            <option value="cardiovascular" data-i18n="opt_sys_cardiovascular">Cardiovascular</option>
                            <option value="dermatologico" data-i18n="opt_sys_dermatological">Dermatológico</option>
                            <option value="dentario" data-i18n="opt_sys_dental">Dentário</option>
                            <option value="endocrino" data-i18n="opt_sys_endocrine">Endócrino</option>
                            <option value="gastrointestinal" data-i18n="opt_gastro">Gastrointestinal</option>
                            <option value="urogenital" data-i18n="opt_sys_urogenital">Urogenital</option>
                            <option value="hematologico" data-i18n="Hematológico">Hematológico</option>
                            <option value="musculo_esqueletico" data-i18n="opt_sys_musculo">Músculo-esquelético</option>
                            <option value="neurologico" data-i18n="opt_sys_neurological">Neurológico</option>
                            <option value="oftalmologico" data-i18n="opt_sys_ophthalmological">Oftalmológico</option>
                            <option value="auditivo" data-i18n="opt_sys_auditory">Auditivo</option>
                            <option value="psiquiatrico" data-i18n="opt_sys_psychiatric">Psiquiátrico / Psicológico</option>
                            <option value="respiratorio" data-i18n="opt_respiratory">Respiratório</option>
                            <option value="termoregulacao" data-i18n="opt_sys_thermoregulation">Termoregulação</option>
                            <option value="desconhecido" data-i18n="opt_et_unknown">Desconhecido / Não especificado</option>
                        </select>
                    </div>
                    <div class="form-col">
                        <label data-i18n="label_etiology">Etiologia (Causa)</label>
                        <select name="etiologia" class="form-select">
                            <option value="" disabled selected data-i18n="opt_select_cause">Selecione a causa...</option>
                            <option value="alergica" data-i18n="opt_et_alergic">Alérgica</option>
                            <option value="ambiental_exercicio" data-i18n="opt_et_env_exercise">Ambiental - relacionado com exercício</option>
                            <option value="ambiental_sem_exercicio" data-i18n="opt_et_env_no_exercise">Ambiental - sem exercício</option>
                            <option value="imunologico" data-i18n="opt_et_immunological">Imunológico / Inflamatório</option>
                            <option value="infeciosa" data-i18n="opt_et_infectious">Infeciosa</option>
                            <option value="neoplasica" data-i18n="opt_et_neoplastic">Neoplásica</option>
                            <option value="metabolica" data-i18n="opt_et_metabolic">Metabólica / Nutricional</option>
                            <option value="trombotica" data-i18n="opt_et_thrombotic">Trombótica / Hemorrágica</option>
                            <option value="degenerativa" data-i18n="opt_et_degenerative">Condição degenerativa ou crónica</option>
                            <option value="desenvolvimento" data-i18n="opt_et_development">Anomalia de desenvolvimento</option>
                            <option value="estupefaciantes" data-i18n="opt_et_poisoning">Estupefaciantes / Envenenamento</option>
                            <option value="desconhecida" data-i18n="opt_et_unknown">Desconhecida / Não especificada</option>
                        </select>
                    </div>
                </div>
            </div>

            <hr class="form-divider" style="margin: 30px 0;">

            <div class="form-section">
                <h3 class="section-title" data-i18n="heading_evolution_severity">Evolução e Gravidade</h3>
                <div class="form-row">
                    <div class="form-col">
                        <label data-i18n="label_illness_history">Histórico da Doença</label>
                        <select name="historico" class="form-select">
                            <option value="" disabled selected data-i18n="opt_select_history">Nova, recorrência ou exacerbação...</option>
                            <option value="nova" data-i18n="btn_new_illness">Nova doença</option>
                            <option value="recorrencia" data-i18n="opt_recorrencia">Recorrência após recuperação total</option>
                            <option value="exacerbacao" data-i18n="opt_exacerbação">Exacerbação de condição estável</option>
                            <option value="desconhecida" data-i18n="txt_desconhecida">Desconhecida</option>
                        </select>
                    </div>
                    <div class="form-col">
                        <label data-i18n="lbl_tempo_perdido">Tempo perdido de prática?</label>
                        <select class="form-select">
                            <option value="" disabled selected data-i18n="opt_select">Selecione...</option>
                            <option value="sim" data-i18n="opt_sim">Sim</option>
                            <option value="nao" data-i18n="opt_nao">Não</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-col">
                        <label class="calendar-label" data-i18n="label_return_date">📅 Previsão/Data de regresso</label>
                        <input type="date" name="data_regresso" id="data_regresso" class="form-date-picker" min="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y', strtotime('+2 years')) . '-12-31'; ?>">
                    </div>
                    <div class="form-col">
                        <label data-i18n="lbl_motivo_sem_regresso">Sem regresso à prática (Motivo)</label>
                        <select class="form-select">
                            <option value="" selected data-i18n="opt_nao_aplicavel">Não aplicável (vai regressar)</option>
                            <option value="fatalidade" data-i18n="opt_fatality">Fatalidade</option>
                            <option value="incapacidade" data-i18n="opt_incapacidade">Incapacidade permanente</option>
                            <option value="outras" data-i18n="opt_outras_razoes">Outras razões</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="submit-right">
                <button type="submit" class="btn btn-guardar-doenca" data-i18n="btn_guardar_registo_clinico">Guardar Registo Clínico de Doença</button>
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

            fetch(`registo_doenca.php?ajax_escalao=${escalaoSelecionado}`)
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