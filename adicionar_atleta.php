<?php
session_start();
require 'conexao.php';

// Garantir que apenas o treinador logado (perfil_id = 3) acede
if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 3) {
    header("Location: login.php");
    exit;
}

$id_treinador = $_SESSION['id_utilizador'];

// 1. Descobrir o id_equipa do treinador logado
try {
    $stmt_equipa = $conn->prepare("SELECT id_equipa FROM Treinador WHERE id_utilizador = :id_treinador");
    $stmt_equipa->bindParam(':id_treinador', $id_treinador);
    $stmt_equipa->execute();
    $treinador = $stmt_equipa->fetch(PDO::FETCH_ASSOC);

    if (!$treinador || !$treinador['id_equipa']) {
        die("Erro: Não tem nenhuma equipa associada ao seu perfil de treinador.");
    }
    
    $id_equipa_treinador = $treinador['id_equipa'];
} catch (PDOException $e) {
    die("Erro ao buscar equipa do treinador: " . $e->getMessage());
}

// 2. Função para calcular o escalão com base na data de nascimento (Ano Atual: 2026)
function calcularEscalao($data_nascimento) {
    if (empty($data_nascimento)) return ["nome" => "Não Definido", "key" => "txt_nao_especificado"];
    
    $ano_nascimento = intval(date('Y', strtotime($data_nascimento)));
    $ano_atual = 2026; // Definido explicitamente conforme o ano atual do projeto
    $idade = $ano_atual - $ano_nascimento;

    if ($idade >= 19) return ["nome" => "Senior", "key" => "opt_seniores"];
    if ($idade == 18 || $idade == 17) return ["nome" => "Júnior (Sub-19)", "key" => "opt_sub19"];
    if ($idade == 16 || $idade == 15) return ["nome" => "Juvenil (Sub-17)", "key" => "opt_sub17"];
    if ($idade == 14 || $idade == 13) return ["nome" => "Iniciado (Sub-15)", "key" => "opt_sub15"];
    if ($idade == 12 || $idade == 11) return ["nome" => "Infantil (Sub-13)", "key" => "opt_sub13"];
    if ($idade == 10 || $idade == 9)  return ["nome" => "Benjamim (Sub-11)", "key" => "opt_sub11"]; 
    if ($idade == 8 || $idade == 7)   return ["nome" => "Traquina (Sub-9)", "key" => "opt_sub9"];
    return ["nome" => "Petiz (Sub-7)", "key" => "opt_sub7"];
}

// 3. Processar a submissão do formulário (Adicionar atletas ao plantel)
$mensagem_sucesso = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['atletas_selecionados'])) {
    try {
        $conn->beginTransaction();

        $atletas_escolhidos = $_POST['atletas_selecionados'];
        
        foreach ($atletas_escolhidos as $id_atleta) {
            // Verificar se o atleta já existe na tabela Atleta
            $stmt_check = $conn->prepare("SELECT id_utilizador FROM Atleta WHERE id_utilizador = :id_atleta");
            $stmt_check->bindParam(':id_atleta', $id_atleta);
            $stmt_check->execute();
            
            if ($stmt_check->rowCount() > 0) {
                // Se já existir, atualiza a equipa para a do treinador atual
                $stmt_update = $conn->prepare("UPDATE Atleta SET id_equipa = :id_equipa WHERE id_utilizador = :id_atleta");
                $stmt_update->bindParam(':id_equipa', $id_equipa_treinador);
                $stmt_update->bindParam(':id_atleta', $id_atleta);
                $stmt_update->execute();
            } else {
                // Se não existir, insere o registo do atleta associado a esta equipa
                $stmt_insert = $conn->prepare("INSERT INTO Atleta (id_utilizador, id_equipa, data_nascimento, estado_clinico) VALUES (:id_atleta, :id_equipa, NULL, 'Apto')");
                $stmt_insert->bindParam(':id_atleta', $id_atleta);
                $stmt_insert->bindParam(':id_equipa', $id_equipa_treinador);
                $stmt_insert->execute();
            }
        }

        $conn->commit();
        // Redireciona de volta para o plantel com uma mensagem de sucesso
        header("Location: plantel.php?sucesso=1");
        exit;
    } catch (PDOException $e) {
        $conn->rollBack();
        die("Erro ao associar atletas à equipa: " . $e->getMessage());
    }
}

// 4. Capturar o filtro de escalão vindo da Dropdown URL (se houver)
$escalao_filtro = isset($_GET['escalao']) ? $_GET['escalao'] : '';

// 5. Query para listar todos os utilizadores com perfil_id = 6 (Atletas)
try {
    // Fazemos LEFT JOIN para trazer a data_nascimento e o estado_clinico caso já existam
    $query = "
        SELECT u.id_utilizador, u.nome, u.email, u.genero, a.data_nascimento, a.estado_clinico, a.id_equipa
        FROM Utilizador u
        LEFT JOIN Atleta a ON u.id_utilizador = a.id_utilizador
        WHERE u.perfil_id = 6
    ";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $todos_atletas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Filtrar os atletas no PHP usando a função do escalão e escondendo quem já pertence a esta equipa
    $atletas = [];
    foreach ($todos_atletas as $atleta) {
        // Opcional: Se já estiver nesta equipa, não faz sentido aparecer para adicionar outra vez
        if ($atleta['id_equipa'] == $id_equipa_treinador) {
            continue;
        }

        $escalao_calculado = calcularEscalao($atleta['data_nascimento']);
        
        // CORREÇÃO: Extrair as strings do Array para poderem ser lidas no HTML
        $atleta['escalao_nome'] = $escalao_calculado['nome'];
        $atleta['escalao_key']  = $escalao_calculado['key'];

        // Se houver um filtro ativo, verifica se corresponde (usando o ['nome'] do array)
        if (!empty($escalao_filtro)) {
            if ($escalao_filtro === 'senior' && $escalao_calculado['nome'] !== 'Senior') continue;
            if ($escalao_filtro === 'sub19' && $escalao_calculado['nome'] !== 'Júnior (Sub-19)') continue;
            if ($escalao_filtro === 'sub17' && $escalao_calculado['nome'] !== 'Juvenil (Sub-17)') continue;
            if ($escalao_filtro === 'sub15' && $escalao_calculado['nome'] !== 'Iniciado (Sub-15)') continue;
            if ($escalao_filtro === 'sub13' && $escalao_calculado['nome'] !== 'Infantil (Sub-13)') continue;
            if ($escalao_filtro === 'sub11' && $escalao_calculado['nome'] !== 'Benjamim (Sub-11)') continue;
            if ($escalao_filtro === 'sub9' && $escalao_calculado['nome'] !== 'Traquina (Sub-9)') continue;
            if ($escalao_filtro === 'sub7' && $escalao_calculado['nome'] !== 'Petiz (Sub-7)') continue;
        }

        $atletas[] = $atleta;
    }
    
} catch (PDOException $e) {
    die("Erro ao carregar atletas: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Adicionar Atleta | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li><a href="treinador.php" data-i18n="side_overview">👁️ Visão Geral</a></li>
            <li class="active"><a href="plantel.php" data-i18n="side_my_squad">📋 O meu plantel</a></li>
            <li><a href="registar_treino.php" data-i18n="side_reg_training">⚽ Registar treino</a></li>
            <hr style="border: 0; border-top: 1px solid rgba(255,255,255,0.2); margin: 20px 0;">
            <li><a href="estatisticas_treinador.php" data-i18n="side_stats">📊 Estatísticas</a></li>
            <li><a href="comparar_treinador.php" data-i18n="side_compare">⚖️ Comparar</a></li>
            <li style="margin-top: 60px;">
                <a href="index.html" class="link-sair" data-i18n="side_logout">🚪 Sair</a>
            </td>
        </ul>
    </aside>

    <main class="main-dashboard">
        <header class="top-header" style="display: flex; justify-content: flex-end; position: relative;">
            <div class="nav-buttons" style="display: flex; align-items: center; gap: 15px;"></div>
            <select id="language-select" style="margin-left: 15px; padding: 5px; border-radius: 5px; background-color: #1e293b; color: white; border: 1px solid #cbd5e1; cursor: pointer;">
                <option value="pt">🇵🇹 PT</option>
                <option value="en">🇬🇧 EN</option>
                </select>
            <div class="user-profile-wrapper" style="position: relative;">
                <div class="user-icons" onclick="toggleMenu()" style="cursor: pointer; display: flex; align-items: center;">
                    <span style="font-weight: bold; margin-right: 15px; margin-left: 15px;" data-i18n="perfil_treinador">Treinador</span>
                    <div class="icon-circle">👤</div>
                </div>
                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_treinador">Treinador</span>
                        </div>
                        <span onclick="toggleMenu()" style="cursor: pointer; color: #94a3b8; font-size: 18px; line-height: 1;">✕</span>
                    </div>
                    <a href="#" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span>📋</span> <span style="font-weight: bold;" data-i18n="dropdown_info_conta">Informação da conta</span>
                        </div>
                    </a>
                    <a href="alterar_pass.php" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #e2e8f0; font-size: 14px; border-bottom: 1px solid #1e293b;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span>🔒</span> <span style="font-weight: bold;" data-i18n="dropdown_alterar_pass">Alterar palavra passe</span>
                        </div>
                    </a>
                    <a href="index.html" style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; text-decoration: none; color: #ef4444; font-size: 14px;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span>🚪</span> <span style="font-weight: bold;" data-i18n="dropdown_logout">Logout</span>
                        </div>
                    </a>
                </div>
            </div></div>
        </header>

        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
            <h1 class="welcome-text" style="margin-bottom: 0;" data-i18n="h1_gestao_plantel">Adicionar Atleta ao Plantel</h1>
            <a href="plantel.php" class="btn-voltar" style="text-decoration: none; color: black; display: inline-block;" data-i18n="btn_voltar">← Voltar</a>
        </div>

        <section class="atleta-table-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 data-i18n="label_filtrar_visao">Filtrar por Escalão</h3>
                
                <select id="filtroEscalao" class="form-select" style="width: 250px; padding: 8px 15px;" onchange="filtrarPorEscalao()">
                    <option value="" <?php echo $escalao_filtro == '' ? 'selected' : ''; ?> data-i18n="opt_todas_equipas">Todos os Escalões</option>
                    <option value="senior" <?php echo $escalao_filtro == 'senior' ? 'selected' : ''; ?> data-i18n="opt_seniores">Senior</option>
                    <option value="sub19" <?php echo $escalao_filtro == 'sub19' ? 'selected' : ''; ?> data-i18n="opt_sub19">Júnior (Sub-19)</option>
                    <option value="sub17" <?php echo $escalao_filtro == 'sub17' ? 'selected' : ''; ?> data-i18n="opt_sub17">Juvenil (Sub-17)</option>
                    <option value="sub15" <?php echo $escalao_filtro == 'sub15' ? 'selected' : ''; ?> data-i18n="opt_sub15_iniciados">Iniciado (Sub-15)</option>
                    <option value="sub13" <?php echo $escalao_filtro == 'sub13' ? 'selected' : ''; ?> data-i18n="opt_sub13">Infantil (Sub-13)</option>
                    <option value="sub11" <?php echo $escalao_filtro == 'sub11' ? 'selected' : ''; ?> data-i18n="opt_sub11">Benjamim (Sub-11)</option>
                    <option value="sub9" <?php echo $escalao_filtro == 'sub9' ? 'selected' : ''; ?> data-i18n="opt_sub9"></option>>Traquina (Sub-9)</option>
                    <option value="sub7" <?php echo $escalao_filtro == 'sub7' ? 'selected' : ''; ?> data-i18n="opt_sub7"></option>>Petiz (Sub-7)</option>
                </select>
            </div>

            <form action="adicionar_atleta.php" method="POST">
            <table>
                <thead>
                    <tr>
                        <th data-i18n="th_nome_atleta">Nome do Atleta</th>
                        <th data-i18n="opt_escalao">Escalão</th>
                        <th data-i18n="label_genero">Género</th>
                        <th data-i18n="opt_estado_clinico">Estado Clínico</th>
                        <th style="text-align: center;" data-i18n="table_actions">Selecionar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($atletas)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 40px; color: var(--cor-texto-secundario);" data-i18n="txt_sem_dados_atletas">
                            <em>Nenhum atleta disponível para este filtro ou todos já pertencem à sua equipa.</em>
                        </td>
                    </tr>
                    <?php 
                    else: 
                        foreach ($atletas as $atleta): 
                    ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($atleta['nome']); ?></strong></td>
                                <td>
                                    <span class="badge-escalao" data-i18n="<?php echo $atleta['escalao_key']; ?>" style="background: #1e293b; color: #fff; padding: 4px 8px; border-radius: 4px; font-size: 12px;">
                                        <?php echo $atleta['escalao_nome']; ?>
                                    </span>
                                </td>
                                <td>
                                    <span data-i18n="<?php echo empty($atleta['genero']) ? 'txt_nao_especificado' : ''; ?>">
                                        <?php echo htmlspecialchars($atleta['genero'] ?? ''); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (isset($atleta['estado_clinico']) && $atleta['estado_clinico'] === 'Inapto'): ?>
                                        <span style="color: #ef4444; font-weight: bold;" data-i18n="status_not_fit">🔴 Inapto</span>
                                    <?php elseif (isset($atleta['estado_clinico']) && $atleta['estado_clinico'] === 'Condicionado'): ?>
                                        <span style="color: #f59e0b; font-weight: bold;" data-i18n="opt_condicionados">🟡 Condicionado</span>
                                    <?php else: ?>
                                        <span style="color: #22c55e; font-weight: bold;" data-i18n="status_fit">🟢 Apto</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <input type="checkbox" name="atletas_selecionados[]" value="<?php echo $atleta['id_utilizador']; ?>" style="transform: scale(1.2); cursor: pointer;">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <?php if (!empty($atletas)): ?>
                <div style="margin-top: 20px; text-align: right;">
                    <button type="submit" class="btn-adicionar" style="padding: 10px 20px; background-color: #22c55e; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: bold;" data-i18n="btn_adicionar_atleta">
                        ➕ Adicionar Selecionados ao Plantel
                    </button>
                </div>
            <?php endif; ?>
            </form>
        </section>
    </main>

    <script src="tradutor.js"></script>
    <script>
        // Função Javascript para fazer o filtro por Escalão recarregando a página com o parâmetro via GET
        function filtrarPorEscalao() {
            const filtro = document.getElementById('filtroEscalao').value;
            if(filtro) {
                window.location.href = 'adicionar_atleta.php?escalao=' + filtro;
            } else {
                window.location.href = 'adicionar_atleta.php';
            }
        }

        function toggleMenu() {
            const menu = document.getElementById("perfilDropdown");
            menu.style.display = (menu.style.display === "block") ? "none" : "block";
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