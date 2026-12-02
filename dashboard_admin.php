<?php
session_start();
require 'conexao.php'; // Precisamos de ligar à base de dados para guardar o utilizador

if (!isset($_SESSION['id_utilizador']) || $_SESSION['perfil_id'] != 1) {
    header("Location: login.php");
    exit;
}

$mensagem_sucesso = "";
$mensagem_erro = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['email'])) {
    $nome = trim($_POST['nome']);
    $email = trim($_POST['email']);
    $genero = $_POST['genero'];
    
    // Capturar a cédula (só tem valor se o perfil for clínico)
    $cedula = isset($_POST['cedula']) ? trim($_POST['cedula']) : null;
    
    // Capturar a posição (só tem valor se o perfil for atleta)
    $posicao = isset($_POST['posicao']) ? $_POST['posicao'] : null;
    
    // NOVO: Capturar a data de nascimento (só tem valor se o perfil for atleta)
    $data_nascimento = isset($_POST['data_nascimento']) && !empty($_POST['data_nascimento']) ? $_POST['data_nascimento'] : null;
    
    $perfil_texto = $_POST['perfil_id'];
    $perfil_id = 0;
    if ($perfil_texto == "diretor técnico") { $perfil_id = 2; }
    elseif ($perfil_texto == "treinador") { $perfil_id = 3; }
    elseif ($perfil_texto == "clinico") { $perfil_id = 4; }
    elseif ($perfil_texto == "atleta") { $perfil_id = 6; } 
    
    // Gerar uma password temporária de 6 números (ex: 123456)
    $password_temp = strval(rand(100000, 999999));
    // Encriptar a password temporária em Bcrypt
    $password_hash = password_hash($password_temp, PASSWORD_DEFAULT);

    try {
        // Primeiro, vamos ver se este email já existe na bd
        $stmt_check = $conn->prepare("SELECT id_utilizador FROM Utilizador WHERE email = :email");
        $stmt_check->bindParam(':email', $email);
        $stmt_check->execute();

        if ($stmt_check->rowCount() > 0) {
            $mensagem_erro = "<span data-i18n='erro_email'>Atenção: Este endereço de email já está registado!</span>";
        } else {
            // Ir buscar o id_clube do Admin que está logado através da sessão
            $id_clube_admin = isset($_SESSION['id_clube']) ? $_SESSION['id_clube'] : null;

            // Inserir na tabela Utilizador (agora incluindo o id_clube)
            $sql = "INSERT INTO Utilizador (nome, email, password_hash, genero, perfil_id, id_clube) 
                    VALUES (:nome, :email, :senha, :genero, :perfil, :id_clube)";
        
            $stmt = $conn->prepare($sql);
            $stmt->bindParam(':nome', $nome, PDO::PARAM_STR);
            $stmt->bindParam(':email', $email, PDO::PARAM_STR);
            $stmt->bindParam(':senha', $password_hash, PDO::PARAM_STR);
            $stmt->bindParam(':genero', $genero, PDO::PARAM_STR);
            $stmt->bindParam(':perfil', $perfil_id, PDO::PARAM_INT);
            $stmt->bindParam(':id_clube', $id_clube_admin, PDO::PARAM_INT);
            $stmt->execute();

            // Buscar o ID do utilizador que acabámos de criar
            $id_novo_utilizador = $conn->lastInsertId();

            // LÓGICA AUTOMÁTICA DO ESCALÃO E MODALIDADE
            $id_equipa_automatica = null;
            if (isset($_POST['escalao']) && isset($_POST['modalidade']) && ($perfil_id == 3 || $perfil_id == 6)) {
                $escalao_escolhido = $_POST['escalao'];
                $modalidade_escolhida = $_POST['modalidade'];
                
                $escalao_bd = "";
                if ($escalao_escolhido == "seniores") $escalao_bd = "Seniores";
                elseif ($escalao_escolhido == "sub19") $escalao_bd = "Sub-19";
                elseif ($escalao_escolhido == "sub17") $escalao_bd = "Sub-17";
                elseif ($escalao_escolhido == "sub15") $escalao_bd = "Sub-15";

                // Procurar a equipa deste clube, deste escalão E desta modalidade
                $stmt_busca_equipa = $conn->prepare("SELECT id_equipa FROM Equipa WHERE id_clube = :id_clube AND escalao = :escalao AND modalidade = :modalidade LIMIT 1");
                $stmt_busca_equipa->bindParam(':id_clube', $id_clube_admin);
                $stmt_busca_equipa->bindParam(':escalao', $escalao_bd);
                $stmt_busca_equipa->bindParam(':modalidade', $modalidade_escolhida);
                $stmt_busca_equipa->execute();
                $equipa_encontrada = $stmt_busca_equipa->fetch(PDO::FETCH_ASSOC);

                if ($equipa_encontrada) {
                    // A equipa já existe, associamos o ID correspondente
                    $id_equipa_automatica = $equipa_encontrada['id_equipa'];
                } else {
                    // Se a equipa não existir, o sistema cria-a automaticamente com a Modalidade certa
                    $nome_equipa_nova = "Equipa " . $escalao_bd . " " . $modalidade_escolhida;
                    $stmt_nova_equipa = $conn->prepare("INSERT INTO Equipa (id_clube, nome_equipa, escalao, modalidade) VALUES (:id_clube, :nome_equipa, :escalao, :modalidade)");
                    $stmt_nova_equipa->bindParam(':id_clube', $id_clube_admin);
                    $stmt_nova_equipa->bindParam(':nome_equipa', $nome_equipa_nova);
                    $stmt_nova_equipa->bindParam(':escalao', $escalao_bd);
                    $stmt_nova_equipa->bindParam(':modalidade', $modalidade_escolhida);
                    $stmt_nova_equipa->execute();
                    
                    // vai buscar o ID da nova equipa criada
                    $id_equipa_automatica = $conn->lastInsertId();
                }
            }

            // Inserir na tabela filha correspondente
            if ($perfil_id == 3) {
                // É Treinador: Associa à equipa encontrada ou fica NULL (Livre)
                $stmt_treinador = $conn->prepare("INSERT INTO Treinador (id_utilizador, id_equipa) VALUES (:id, :equipa)");
                $stmt_treinador->bindParam(':id', $id_novo_utilizador);
                $stmt_treinador->bindParam(':equipa', $id_equipa_automatica);
                $stmt_treinador->execute();
            } 
            elseif ($perfil_id == 4) {
                // É Médico/Clínico: Adiciona a Cédula Profissional
                $stmt_medico = $conn->prepare("INSERT INTO Clinico (id_utilizador, numero_cedula_profissional) VALUES (:id, :cedula)");
                $stmt_medico->bindParam(':id', $id_novo_utilizador);
                $stmt_medico->bindParam(':cedula', $cedula);
                $stmt_medico->execute();
            }
            elseif ($perfil_id == 6) {
                // É Atleta: Inserir a data de nascimento em vez de NULL
                $stmt_atleta = $conn->prepare("INSERT INTO Atleta (id_utilizador, id_equipa, data_nascimento, posicao, estado_clinico) VALUES (:id, :equipa, :data_nasc, :posicao, 'Apto')");
                $stmt_atleta->bindParam(':id', $id_novo_utilizador);
                $stmt_atleta->bindParam(':equipa', $id_equipa_automatica);
                $stmt_atleta->bindParam(':data_nasc', $data_nascimento);
                $stmt_atleta->bindParam(':posicao', $posicao);
                $stmt_atleta->execute();
            }

            $mensagem_sucesso = "✅ <strong><span data-i18n='form_label_membro'>Membro criado com sucesso na Base de Dados!</span></strong><br><br>" .
                                "<strong><span data-i18n='form_label_nome'>Nome</span>:</strong> {$nome}<br>" .
                                "<strong><span data-i18n='form_label_email'>Email de Login</span>:</strong> {$email}<br>" .
                                "<strong><span data-i18n='placeholder_password'>Palavra-passe Temporária:</span></strong> <span style='font-size: 15px; background:#fff; color:#155724; padding:2px 8px; border-radius:4px; font-family:monospace; font-weight:bold;'>{$password_temp}</span>";
        }
    } catch(PDOException $e) {
        $mensagem_erro = "Erro na base de dados: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel de Administração | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">
    <aside class="sidebar">
        <div class="logo">AtletaMed</div>
        <ul class="sidebar-menu">
            <li class="active"><a href="dashboard_admin.php" data-i18n="side_gestao_acessos">👥 Gestão de Acessos</a></li>
            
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
                    <span style="font-weight: bold; margin-right: 15px;" data-i18n="perfil_admin">Admin</span>  
                    <div class="icon-circle">👤</div>
                </div>

                <div id="perfilDropdown" style="display: none; position: absolute; right: 0; top: 120%; background-color: #0b131a; box-shadow: 0px 8px 24px rgba(0,0,0,0.6); border-radius: 12px; width: 280px; z-index: 1000; border: 1px solid #1e293b; overflow: hidden; color: #f8fafc;">
                    
                    <div style="padding: 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: flex-start;">
                        <div>
                            <span style="font-size: 13px; color: #94a3b8;" data-i18n="perfil_admin">Admin</span>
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
                <h2 style="margin-bottom: 0; color: var(--cor-texto-secundario); font-size: 22px;" data-i18n="h1_gestao_acessos">Painel do Clube: Gestão de Acessos</h2>
            </div>
        </div>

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

        <form action="dashboard_admin.php" method="POST" class="form-container" style="margin-bottom: 40px; border-left: 4px solid var(--cor-azul-sidebar);"> 
            <h3 style="margin-bottom: 15px; font-family: var(--fonte-titulos);" data-i18n="form_title_add_membro">Adicionar membro ao sistema</h3>
            <p style="color: var(--cor-texto-secundario); margin-bottom: 20px; font-size: 14px;" data-i18n="form_desc_add_membro">Crie as contas para a sua equipa técnica, médica ou atletas. As credenciais de acesso serão geradas automaticamente.</p>
            
            <div style="display: flex; flex-wrap: wrap; gap: 20px;">
                <div style="flex: 2; min-width: 220px;">
                    <label class="form-section label" data-i18n="form_label_nome">Nome</label>
                    <input type="text" name="nome" class="form-select" style="background-image: none;" placeholder="Ex: José Mourinho" required>
                </div>
                <div style="flex: 2; min-width: 220px;">
                    <label class="form-section label" data-i18n="form_label_email">Email (Usado para Login)</label>
                    <input type="email" name="email" class="form-select" style="background-image: none;" placeholder="email@clube.pt" required>
                </div>
                <div style="flex: 1; min-width: 220px;">
                    <label class="form-section label" data-i18n="form_label_perfil">Perfil de Acesso</label>
                    <select name="perfil_id" class="form-select" id="perfil-select" required>
                        <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                        <option value="diretor técnico" data-i18n="opt_diretor">Diretor Técnico</option>
                        <option value="treinador" data-i18n="opt_treinador">Treinador</option>
                        <option value="clinico" data-i18n="opt_clinico">Profissional de saúde</option>
                        <option value="atleta" data-i18n="opt_atleta">Atleta</option>
                    </select>
                </div>
                
                <div style="flex: 1; min-width: 220px;" id="div-escalao">
                    <label class="form-section label" data-i18n="form_label_escalao">Escalão</label>
                    <select name="escalao" class="form-select">
                        <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                        <option value="seniores" data-i18n="opt_seniores">Seniores</option>
                        <option value="sub19" data-i18n="opt_sub19">Sub-19</option>
                        <option value="sub17" data-i18n="opt_sub17">Sub-17</option>
                        <option value="sub15" data-i18n="opt_sub15">Sub-15</option>
                        <option value="sub15" data-i18n="opt_sub13">Sub-13</option>
                        <option value="sub15" data-i18n="opt_sub11">Sub-11</option>
                    </select>
                </div>
                <div style="flex: 1; min-width: 220px;" id="div-modalidade">
                    <label class="form-section label" data-i18n="form_label_modalidade">Modalidade</label>
                    <select name="modalidade" class="form-select">
                        <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                        <option value="Futebol" data-i18n="opt_futebol">Futebol</option>
                        <option value="Futsal" data-i18n="opt_futsal">Futsal</option>
                        <option value="Basquetebol" data-i18n="opt_basket">Basquetebol</option>
                        <option value="Andebol" data-i18n="opt_andebol">Andebol</option>
                        <option value="Voleibol" data-i18n="opt_volei">Voleibol</option>
                        <option value="Hóquei em Patins" data-i18n="opt_hoquei">Hóquei em Patins</option>
                    </select>
                </div>

                <div style="flex: 1; min-width: 150px; display: none;" id="div-cedula">
                    <label class="form-section label" data-i18n="form_label_cedula">Cédula Profissional</label>
                    <input type="text" name="cedula" id="input-cedula" class="form-select" style="background-image: none;" placeholder="Ex: 12345">
                </div>

                <div style="flex: 1; min-width: 150px; display: none;" id="div-posicao">
                    <label class="form-section label" data-i18n="form_label_posicao">Posição</label>
                    <select name="posicao" id="input-posicao" class="form-select">
                        <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                        <option value="Guarda-Redes" data-i18n="opt_pos_gr">Guarda-Redes</option>
                        <option value="Defesa" data-i18n="opt_pos_def">Defesa</option>
                        <option value="Médio" data-i18n="opt_pos_med">Médio</option>
                        <option value="Avançado" data-i18n="opt_pos_ava">Avançado</option>
                    </select>
                </div>

                <div style="flex: 1; min-width: 150px; display: none;" id="div-nascimento">
                    <label class="form-section label" data-i18n="form_label_nascimento">Data de Nascimento</label>
                    <input type="date" name="data_nascimento" id="input-nascimento" class="form-date-picker" max="<?php echo date('Y-m-d'); ?>">
                </div>

                <div style="flex: 1; min-width: 150px;" id="div-genero">
                    <label class="form-section label" data-i18n="form_label_genero">Género</label>
                    <select name="genero" class="form-select" required>
                        <option value="" disabled selected data-i18n="opt_selecione">Selecione...</option>
                        <option value="masculino" data-i18n="opt_genero_masc">Masculino</option>
                        <option value="feminino" data-i18n="opt_genero_fem">Feminino</option>
                    </select>
                </div>
            </div>
            
            <div style="margin-top: 20px; text-align: right;">
                <br><button type="submit" class="btn" style="background-color: var(--cor-btn-entrar); color: white;" data-i18n="btn_permitir_acesso">Permitir acesso</button>
            </div>
        </form>

    </main>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const perfilSelect = document.getElementById("perfil-select");
            const divEscalao = document.getElementById("div-escalao");
            const divModalidade = document.getElementById("div-modalidade"); 
            const divGenero = document.getElementById("div-genero");
            const divCedula = document.getElementById("div-cedula");
            const inputCedula = document.getElementById("input-cedula");
            const divPosicao = document.getElementById("div-posicao");
            const inputPosicao = document.getElementById("input-posicao");
            const divNascimento = document.getElementById("div-nascimento");
            const inputNascimento = document.getElementById("input-nascimento");
            
            perfilSelect.addEventListener("change", function() {
                // Esconde o escalão E modalidade se for Clínico OU Diretor Técnico
                if (this.value === "clinico" || this.value === "diretor técnico") {
                    divEscalao.style.display = "none";
                    divModalidade.style.display = "none";
                } else {
                    divEscalao.style.display = "block";
                    divModalidade.style.display = "block"; 
                }
                
                // Mostra a Cédula apenas se for Clínico e torna-a obrigatória
                if (this.value === "clinico") {
                    divCedula.style.display = "block";
                    inputCedula.required = true; 
                } else {
                    divCedula.style.display = "none";
                    inputCedula.required = false; 
                    inputCedula.value = ""; 
                }

                // Mostra Posição E Data de Nascimento APENAS se for Atleta
                if (this.value === "atleta") {
                    divPosicao.style.display = "block";
                    inputPosicao.required = true;
                    
                    divNascimento.style.display = "block";
                    inputNascimento.required = true;
                } else {
                    divPosicao.style.display = "none";
                    inputPosicao.required = false;
                    inputPosicao.value = "";
                    
                    divNascimento.style.display = "none";
                    inputNascimento.required = false;
                    inputNascimento.value = "";
                }
            });
            perfilSelect.dispatchEvent(new Event('change'));
        });
    </script>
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