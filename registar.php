<?php
session_start();
require 'conexao.php';

// 1ª ALTERAÇÃO: Forçar a Base de Dados a mostrar qualquer erro escondido que esteja a bloquear a inserção!
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$mensagem_erro = "";
$mensagem_sucesso = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $nome_clube = trim($_POST['nome_clube']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $conf_password = $_POST['conf_password'];

    if ($password !== $conf_password) {
        $mensagem_erro = "As passwords não coincidem!";
    } else {
        try {
            // Verificar se o email já existe no sistema
            $stmt_check = $conn->prepare("SELECT id_utilizador FROM Utilizador WHERE email = :email");
            $stmt_check->bindValue(':email', $email, PDO::PARAM_STR);
            $stmt_check->execute();

            if ($stmt_check->rowCount() > 0) {
                $mensagem_erro = "Este email já se encontra registado!";
            } else {
                // Iniciar a transação
                $conn->beginTransaction();

                // 1. Inserir o novo Clube
                $stmt_clube = $conn->prepare("INSERT INTO Clube (nome_clube) VALUES (:nome_clube)");
                $stmt_clube->bindValue(':nome_clube', $nome_clube, PDO::PARAM_STR);
                $stmt_clube->execute();
                
                // 2ª ALTERAÇÃO: Forçar o PHP a tratar o ID como um NÚMERO INTEIRO para não quebrar a Foreign Key
                $id_novo_clube = (int) $conn->lastInsertId(); 

                // 2. Inserir o Diretor/Admin (perfil_id = 1) associado a este Clube
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $nome_admin = "Diretor - " . $nome_clube;

                $stmt_admin = $conn->prepare("INSERT INTO Utilizador (nome, email, password_hash, genero, perfil_id, id_clube) 
                                              VALUES (:nome, :email, :senha, 'Masculino', 1, :id_clube)");
                
                // 3ª ALTERAÇÃO: Usar bindValue com os tipos de dados bem definidos
                $stmt_admin->bindValue(':nome', $nome_admin, PDO::PARAM_STR);
                $stmt_admin->bindValue(':email', $email, PDO::PARAM_STR);
                $stmt_admin->bindValue(':senha', $password_hash, PDO::PARAM_STR);
                $stmt_admin->bindValue(':id_clube', $id_novo_clube, PDO::PARAM_INT);
                $stmt_admin->execute();

                // Confirmar tudo na base de dados
                $conn->commit();
                
                $mensagem_sucesso = "Clube registado com sucesso! Já pode fazer login na plataforma.";
            }
        } catch(PDOException $e) {
            // Se falhar agora, a Base de Dados vai-nos atirar um aviso VERMELHO com o culpado!
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            $mensagem_erro = "Erro na base de dados: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registar Instituição | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body style="background-color: var(--cor-cinza-fundo);">

    <header class="navbar-container">
        <nav class="navbar">
            <div class="logo">
                <a href="index.html" style="text-decoration: none; color: inherit;">AtletaMed</a>
            </div>
            
            <div class="nav-buttons" style="display: flex; align-items: center; gap: 15px;">
                
                <select id="language-select" style="padding: 5px 10px; border-radius: 8px; background-color: #1e293b; color: #f8fafc; border: 1px solid #334155; cursor: pointer; font-weight: bold; outline: none;">
                    <option value="pt">🇵🇹 PT</option>
                    <option value="en">🇬🇧 EN</option>
                </select>

                <a href="login.php" class="btn btn-entrar" data-i18n="btn_login">Entrar</a>
            </div>
        </nav>
    </header>

    <div class="auth-wrapper">
        <div class="auth-box">
            <h2 data-i18n="h2_registar_clube">Registar Clube</h2>
            <p style="text-align: center; color: var(--cor-texto-secundario); margin-bottom: 25px; font-size: 14px;" data-i18n="desc_registar_clube">
                Crie a conta principal da sua instituição. A equipa médica, técnica e atletas serão adicionados posteriormente no seu painel de gestão.
            </p>
            
            <?php if(!empty($mensagem_sucesso)): ?>
                <div style="background-color: #d4edda; color: #155724; padding: 10px; margin-bottom: 20px; border-radius: 5px; text-align: center;">
                    <?php echo $mensagem_sucesso; ?>
                </div>
            <?php endif; ?>

            <?php if(!empty($mensagem_erro)): ?>
                <div style="background-color: #f8d7da; color: #721c24; padding: 10px; margin-bottom: 20px; border-radius: 5px; text-align: center;">
                    <?php echo $mensagem_erro; ?>
                </div>
            <?php endif; ?>

            <form action="registar.php" method="POST">
                <label class="auth-label" data-i18n="label_nome_clube">Nome da Instituição/Clube</label>
                <input type="text" name="nome_clube" class="auth-input" data-i18n="placeholder_nome_clube" placeholder="Ex: Futebol Clube X" required>

                <label class="auth-label" data-i18n="label_email_admin">Email do Diretor/Admin</label>
                <input type="email" name="email" class="auth-input" data-i18n="placeholder_email_admin" placeholder="direcao@clube.pt" required>

                <label class="auth-label" data-i18n="label_password">Password </label>
                <input type="password" name="password" class="auth-input" data-i18n="placeholder_nova_pass" placeholder="Mínimo 8 caracteres" required id="reg-pass">

                <label class="auth-label" data-i18n="label_conf_password">Confirmar Password</label>
                <input type="password" name="conf_password" class="auth-input" data-i18n="placeholder_conf_pass" placeholder="Repita a password" required id="reg-pass-conf">
                
                <p id="erro-pass" style="color: var(--cor-vermelho-status); font-size: 13px; margin-top: -10px; margin-bottom: 15px; display: none;" data-i18n="erro_pass_mismatch">
                    As passwords não coincidem.
                </p>

                <button type="submit" class="auth-btn-submit" style="background-color: var(--cor-btn-registar);" data-i18n="btn_criar_conta_clube">
                    Criar Conta de Clube
                </button>
            </form>

            <a href="login.php" class="auth-link" data-i18n="link_ja_registou" style="margin-top: 20px; display: block; text-align: center;">Já registou o seu clube? Entre aqui.</a>
        </div>
    </div>

    <script>
        const form = document.querySelector('form');
        const pass = document.getElementById('reg-pass');
        const confPass = document.getElementById('reg-pass-conf');
        const erroMsg = document.getElementById('erro-pass');

        form.addEventListener('submit', function(event) {
            if (pass.value !== confPass.value) {
                event.preventDefault(); 
                erroMsg.style.display = 'block'; 
            } else {
                erroMsg.style.display = 'none';
            }
        });
    </script>
    <script src="tradutor.js"></script>
</body>
</html>