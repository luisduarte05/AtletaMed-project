<?php
session_start();

if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 3) {
    header("Location: login.php");
    exit;
}
require 'conexao.php'; 

$mensagem_sucesso = "";
$mensagem_erro = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $id_treinador  = $_SESSION['id_utilizador'];
        $data_treino   = $_POST['data_treino']  ?? null;
        $tipo_sessao   = $_POST['tipo_sessao']  ?? 'Treino';
        $intensidade   = $_POST['intensidade']  ?? null;
        $minutos_atletas = $_POST['minutos']    ?? [];

        if (empty($data_treino)) {
            throw new Exception("Por favor, preencha a data da sessão.");
        }

        $conn->beginTransaction();

        $sql_insert = "INSERT INTO Exposicao_Fisica 
            (id_atleta, id_treinador, data_sessao, tipo_sessao, minutos, intensidade) 
            VALUES 
            (:id_atleta, :id_treinador, :data_sessao, :tipo_sessao, :minutos, :intensidade)";

        $stmt = $conn->prepare($sql_insert);

        $sessao_gravada = false;
        foreach ($minutos_atletas as $id_atleta => $minutos) {
            if (!empty($minutos) && $minutos > 0) {
                $stmt->execute([
                    ':id_atleta'    => $id_atleta,
                    ':id_treinador' => $id_treinador,
                    ':data_sessao'  => $data_treino,
                    ':tipo_sessao'  => $tipo_sessao,
                    ':minutos'      => $minutos,
                    ':intensidade'  => $intensidade
                ]);
                $sessao_gravada = true;
            }
        }

        if ($sessao_gravada) {
            $conn->commit();
            $mensagem_sucesso = "Sessão registada com sucesso! Os minutos de cada jogador foram guardados.";
        } else {
            $conn->rollBack();
            $mensagem_erro = "Erro: Precisa de preencher os minutos de pelo menos um atleta Apto.";
        }

    } catch(Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $mensagem_erro = "Erro: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Registar Treino / Jogo | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li><a href="treinador.php" data-i18n="side_overview">👁️ Visão Geral</a></li>
            <li><a href="plantel.php" data-i18n="side_my_squad">📋 O meu plantel</a></li>
            
            <li class="active"><a href="registar_treino.php" data-i18n="side_reg_training">⚽ Registar Treino / Jogo</a></li>
            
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
                        <span onclick="toggleMenu()" style="cursor: pointer; color: #94a3b8; font-size: 18px; line-height: 1;" data-i18n="tooltip_fechar">✕</span>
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

        <h1 class="welcome-text" id="titulo-sessao" data-i18n="h1_registar_treino">Registar nova sessão de treino</h1>

        <?php if(!empty($mensagem_sucesso)): ?>
            <div style="background-color: #d4edda; color: #155724; padding: 15px; margin-bottom: 20px; border-radius: 5px; border-left: 5px solid #28a745; max-width: 1200px;">
                ✅ <strong><?php echo $mensagem_sucesso; ?></strong>
            </div>
        <?php endif; ?>
        <?php if(!empty($mensagem_erro)): ?>
            <div style="background-color: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border-radius: 5px; border-left: 5px solid #dc3545; max-width: 1200px;">
                ❌ <strong><?php echo $mensagem_erro; ?></strong>
            </div>
        <?php endif; ?>

        <form action="registar_treino.php" method="POST" style="display: flex; gap: 40px; align-items: flex-start; max-width: 1200px;">
            <div class="form-container" style="flex: 2; margin: 0;">
                <div class="form-section">
                    <h3 class="section-title" data-i18n="h3_dados_sessao">Dados da Sessão</h3>
                    
                    <div style="display: flex; gap: 20px; margin-top: 15px;">
                        <div style="flex: 1;">
                            <label class="calendar-label" data-i18n="label_data_treino">📅 Data do Treino</label>
                            <input type="date" name="data_treino" class="form-date-picker" required>
                        </div>
                        <div style="flex: 1;">
                            <label class="calendar-label" data-i18n="label_duracao">⏱️ Duração (minutos)</label>
                            <input type="number" name="duracao" class="form-select" placeholder="Ex: 90" data-i18n="[placeholder]placeholder_duracao" style="background-image: none;" required>
                        </div>
                    </div>

                    <label data-i18n="label_tipo_sessao">Tipo de Sessão</label>
                    <select name="tipo_sessao" id="tipo-sessao-select" class="form-select" onchange="atualizarModoSessao()" required>
                        <option value="" disabled selected data-i18n="opt_selecione_foco">Selecione o foco da sessão...</option>
                        <optgroup label="⚽ Treino">
                            <option value="tecnico"    data-i18n="opt_tecnico_tatico">Técnico / Tático</option>
                            <option value="fisico"     data-i18n="opt_condicionamento">Condicionamento Físico</option>
                            <option value="recuperacao" data-i18n="opt_recuperacao">Recuperação</option>
                            <option value="forca"      data-i18n="opt_forca">Força (Ginásio)</option>
                            <option value="misto"      data-i18n="opt_misto">Misto</option>
                        </optgroup>
                        <optgroup label="🏆 Competição">
                            <option value="Jogo">🏆 Jogo Oficial / Amigável</option>
                        </optgroup>
                    </select>
                    <div id="secao-intensidade">
                        <label data-i18n="label_intensidade_borg" id="label-intensidade">Intensidade Planeada (Escala de Borg 1-10)</label>
                        <select name="intensidade" id="input-intensidade" class="form-select" required>
                            <option value="" disabled selected data-i18n="opt_nivel_esforco">Nível de esforço planeado...</option>
                            <option value="1" data-i18n="opt_borg_1">1 - Muito Leve</option>
                            <option value="3" data-i18n="opt_borg_3">3 - Moderado</option>
                            <option value="5" data-i18n="opt_borg_5">5 - Difícil</option>
                            <option value="7" data-i18n="opt_borg_7">7 - Muito Difícil</option>
                            <option value="9" data-i18n="opt_borg_9">9 - Quase Máximo</option>
                            <option value="10" data-i18n="opt_borg_10">10 - Esforço Máximo</option>
                        </select>
                    </div>

                <div class="form-section" style="margin-top: 30px;">
                    <h3 class="section-title" id="titulo-tabela-atletas" data-i18n="title_lista_atletas">Presenças e Minutos Individuais</h3>
                    <p style="font-size: 13px; color: var(--cor-texto-secundario); margin-bottom: 15px;" id="subtitulo-tabela-atletas" data-i18n="atletas_inaptos">
                        Atletas inaptos estão bloqueados por indicação do departamento clínico.
                    </p>

                    <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px;">
                        <thead>
                            <tr style="border-bottom: 2px solid #eee; text-align: left;">
                                <th style="padding: 12px 8px; color: var(--cor-texto-secundario);" data-i18n="table_athlete">Atleta</th>
                                <th style="padding: 12px 8px; color: var(--cor-texto-secundario);" data-i18n="th_status">Estado</th>
                                <th style="padding: 12px 8px; color: var(--cor-texto-secundario); width: 120px;" data-i18n="th_minutes">Minutos</th>
                            </tr>
                        </thead>
                        
                        <tbody>
                            <?php
                            try {
                                $stmt_equipa = $conn->prepare("SELECT id_equipa FROM Treinador WHERE id_utilizador = :id_treinador");
                                $stmt_equipa->bindParam(':id_treinador', $_SESSION['id_utilizador']);
                                $stmt_equipa->execute();
                                $treinador = $stmt_equipa->fetch(PDO::FETCH_ASSOC);

                                if ($treinador && $treinador['id_equipa']) {
                                    $id_equipa = $treinador['id_equipa'];

                                    $stmt_atletas = $conn->prepare("
                                        SELECT u.id_utilizador, u.nome, a.estado_clinico 
                                        FROM Utilizador u
                                        INNER JOIN Atleta a ON u.id_utilizador = a.id_utilizador
                                        WHERE a.id_equipa = :id_equipa
                                        ORDER BY u.nome ASC
                                    ");
                                    $stmt_atletas->bindParam(':id_equipa', $id_equipa);
                                    $stmt_atletas->execute();
                                    $atletas = $stmt_atletas->fetchAll(PDO::FETCH_ASSOC);

                                    if (count($atletas) > 0) {
                                        foreach ($atletas as $atleta) {
                                            echo '<tr style="border-bottom: 1px solid #eee;">';
                                            echo '<td style="padding: 12px 8px; font-weight: bold;">' . htmlspecialchars($atleta['nome']) . '</td>';
                                            
                                            if ($atleta['estado_clinico'] === 'Inapto') {
                                                echo '<td style="padding: 12px 8px;"><span class="status-dot status-nao-apto"></span> <span data-i18n="status_unfit">Inapto</span></td>';
                                                echo '<td style="padding: 12px 8px;">
                                                        <input type="text" data-i18n="blocked" disabled style="width: 100%; padding: 8px; border: 1px solid #e2e8f0; border-radius: 8px; background-color: #e2e8f0; color: #94a3b8; text-align: center; cursor: not-allowed;">
                                                      </td>';
                                            } else {
                                                echo '<td style="padding: 12px 8px;"><span class="status-dot status-apto"></span> <span data-i18n="status_fit">Apto</span></td>';
                                                echo '<td style="padding: 12px 8px;">
                                                        <input type="number" name="minutos[' . $atleta['id_utilizador'] . ']" class="form-select" placeholder="Ex: 90" data-i18n="[placeholder]placeholder_duracao" style="background-image: none; padding: 8px; margin: 0; min-height: 0;">
                                                      </td>';
                                            }
                                            echo '</tr>';
                                        }
                                    } else {
                                        echo '<tr><td colspan="3" style="text-align: center; padding: 40px 20px; color: var(--cor-texto-secundario);" data-i18n="txt_sem_dados_atletas">Nenhum atleta associado a esta equipa ainda.</td></tr>';
                                    }
                                } else {
                                     echo '<tr><td colspan="3" style="text-align: center; padding: 40px 20px; color: var(--cor-texto-secundario);">Treinador ainda não foi associado a uma equipa na Base de Dados.</td></tr>';
                                }
                            } catch(PDOException $e) {
                                echo '<tr><td colspan="3" style="text-align: center; color: red;">Erro na Base de Dados: ' . $e->getMessage() . '</td></tr>';
                            }
                            ?>
                        </tbody>
                        
                    </table>
                </div>

                <div class="submit-container" style="margin-top: 30px;">
                    <button type="submit" id="btn-guardar" class="btn btn-entrar" style="background-color: var(--cor-btn-entrar); width: 100%; max-width: 250px;" data-i18n="btn_guardar_treino">
                        Guardar Treino
                    </button>
                </div>
            </div>

            <div class="card" id="card-dica" style="flex: 1; background-color: var(--cor-azul-sidebar); color: white; padding: 30px; text-align: left;">
                <h3 style="color: white; border-bottom: 1px solid rgba(255,255,255,0.2); padding-bottom: 15px; margin-bottom: 20px; font-size: 18px;" id="dica-titulo" data-i18n="h3_dica_atletamed">
                    💡 Dica do AtletaMed
                </h3>
                <p style="font-size: 15px; opacity: 0.9; line-height: 1.6;" id="dica-texto" data-i18n="txt_dica_monitorizacao">
                    A monitorização rigorosa da carga de treino é o primeiro passo para prevenir lesões. 
                    <br><br>
                    Lembre-se de ajustar a <strong>Intensidade</strong> de acordo com o relatório clínico e o cansaço reportado pelos seus atletas na sessão anterior.
                </p>
                <div style="margin-top: 40px; text-align: center;">
                    <span id="dica-icone" style="font-size: 70px; opacity: 0.8;">📈</span>
                </div>
            </div>

        </form>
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

        function atualizarModoSessao() {
            const tipo = document.getElementById('tipo-sessao-select').value;
            const isJogo = (tipo === 'Jogo');

            // Título da página
            document.getElementById('titulo-sessao').textContent = isJogo
                ? 'Registar novo Jogo'
                : 'Registar nova sessão de treino';

            // Tabela de atletas
            document.getElementById('titulo-tabela-atletas').textContent = isJogo
                ? 'Minutos por Jogador'
                : 'Presenças e Minutos Individuais';
            document.getElementById('subtitulo-tabela-atletas').textContent = isJogo
                ? 'Registe os minutos em campo de cada jogador (titulares e suplentes utilizados).'
                : 'Atletas inaptos estão bloqueados por indicação do departamento clínico.';

            // Botão
            document.getElementById('btn-guardar').textContent = isJogo
                ? '🏆 Guardar Jogo'
                : 'Guardar Treino';

            // Esconder ou Mostrar a Intensidade
            const secaoIntensidade = document.getElementById('secao-intensidade');
            const inputIntensidade = document.getElementById('input-intensidade');
            
            if (isJogo) {
                secaoIntensidade.style.display = 'none'; // Esconde o bloco todo
                inputIntensidade.required = false;       // Tira a obrigatoriedade de preencher
                inputIntensidade.value = '';             // Limpa o valor que lá estava
            } else {
                secaoIntensidade.style.display = 'block'; // Volta a mostrar se for Treino
                inputIntensidade.required = true;         // Volta a ser obrigatório
            }

            // Card lateral
            if (isJogo) {
                document.getElementById('card-dica').style.backgroundColor = '#1e3a5f';
                document.getElementById('dica-titulo').textContent = '🏆 Registo de Jogo';
                document.getElementById('dica-texto').innerHTML =
                    'Ao registar um jogo, os minutos de cada jogador aparecem automaticamente nas <strong>Estatísticas</strong> e no painel do <strong>Atleta</strong>, separados dos treinos.';
                document.getElementById('dica-icone').textContent = '🏟️';
            } else {
                document.getElementById('card-dica').style.backgroundColor = 'var(--cor-azul-sidebar)';
                document.getElementById('dica-titulo').textContent = '💡 Dica do AtletaMed';
                document.getElementById('dica-texto').innerHTML =
                    'A monitorização rigorosa da carga de treino é o primeiro passo para prevenir lesões.<br><br>' +
                    'Lembre-se de ajustar a <strong>Intensidade</strong> de acordo com o relatório clínico e o cansaço reportado pelos seus atletas na sessão anterior.';
                document.getElementById('dica-icone').textContent = '📈';
            }
        }
    </script>
    <script src="tradutor.js"></script>

</body>
</html>