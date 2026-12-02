<?php
session_start();
require 'conexao.php';

// Segurança: Só entra quem tem sessão iniciada
if (!isset($_SESSION['id_utilizador'])) {
    header("Location: login.php");
    exit;
}

$mensagem_sucesso = "";
$mensagem_erro = "";
$redirecionar = false; // Variável nova que vai controlar a "animação"

// Quando o formulário é enviado...
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $pass_atual = $_POST['pass_atual'];
    $nova_pass = $_POST['nova_pass'];
    $conf_pass = $_POST['conf_pass'];
    $id_utilizador = $_SESSION['id_utilizador'];

    try {
        $stmt = $conn->prepare("SELECT password_hash FROM Utilizador WHERE id_utilizador = :id");
        $stmt->bindParam(':id', $id_utilizador);
        $stmt->execute();
        $utilizador = $stmt->fetch(PDO::FETCH_ASSOC);

        if (password_verify($pass_atual, $utilizador['password_hash'])) {
            
            if ($nova_pass === $conf_pass) {
                
                $nova_hash = password_hash($nova_pass, PASSWORD_DEFAULT);

                $update_stmt = $conn->prepare("UPDATE Utilizador SET password_hash = :hash WHERE id_utilizador = :id");
                $update_stmt->bindParam(':hash', $nova_hash);
                $update_stmt->bindParam(':id', $id_utilizador);
                $update_stmt->execute();

                $mensagem_sucesso = "✅ Palavra-passe atualizada com sucesso! A redirecionar para o Login...";
                
                // Força o logout destruindo a sessão atual no servidor
                session_unset();
                session_destroy();
                
                // Dá ordem ao HTML lá em baixo para ativar o redirecionamento
                $redirecionar = true;

            } else {
                $mensagem_erro = "Atenção: A nova palavra-passe e a confirmação não coincidem!";
            }
        } else {
            $mensagem_erro = "A palavra-passe atual está incorreta!";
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
    <title data-i18n="title_page_alterar_pass">Alterar Palavra-passe | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body style="background-color: var(--cor-cinza-fundo); display: flex; flex-direction: column; min-height: 100vh;">

    <header class="navbar-container" style="background-color: var(--cor-azul-sidebar); padding: 15px 30px;">
        <div style="display: flex; align-items: center; justify-content: space-between;">
            <div class="logo" style="color: white; font-size: 24px; font-weight: bold;">AtletaMed</div>
            <div style="display: flex; align-items: center; gap: 20px;">
                
                <select id="language-select" style="padding: 5px 10px; border-radius: 8px; background-color: #1e293b; color: #f8fafc; border: 1px solid #334155; cursor: pointer; font-weight: bold; outline: none;">
                    <option value="pt">🇵🇹 PT</option>
                    <option value="en">🇬🇧 EN</option>
                </select>
                </div>
        </div>
    </header>

        <main style="flex: 1; display: flex; justify-content: center; align-items: center; padding: 40px 20px;">
        <div class="auth-box" style="position: relative; width: 100%; max-width: 500px; background: white; padding: 40px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-top: 4px solid var(--cor-azul-sidebar);">
            
            <a href="javascript:history.back()" style="position: absolute; top: 15px; right: 20px; color: #94a3b8; text-decoration: none; font-size: 24px; font-weight: bold; transition: color 0.2s;" onmouseover="this.style.color='#334155'" onmouseout="this.style.color='#94a3b8'" title="Cancelar e voltar">
                ✕
            </a>

            <h2 style="margin-bottom: 10px; color: var(--cor-texto-principal); font-family: var(--fonte-titulos);" data-i18n="titulo_seguranca">Segurança da Conta</h2>
            <p style="color: var(--cor-texto-secundario); font-size: 14px; margin-bottom: 30px;" data-i18n="desc_seguranca">Para garantir a segurança dos dados clínicos e desportivos, utilize uma palavra-passe forte (mínimo 8 caracteres).</p>
            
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

            <?php if(!$redirecionar): ?>
            <form id="form-password" action="alterar_pass.php" method="POST">
                
                <label class="auth-label" data-i18n="label_pass_atual">Palavra-passe atual</label>
                <input type="password" name="pass_atual" class="auth-input" data-i18n="placeholder_pass_atual" placeholder="Insira a password atual" required>

                <label class="auth-label" data-i18n="label_nova_pass">Nova palavra-passe</label>
                <input type="password" name="nova_pass" id="nova-pass" class="auth-input" data-i18n="placeholder_nova_pass" placeholder="Mínimo 8 caracteres" minlength="8" required>

                <label class="auth-label" data-i18n="label_conf_pass">Confirmar nova palavra-passe</label>
                <input type="password" name="conf_pass" id="conf-pass" class="auth-input" data-i18n="placeholder_conf_pass" placeholder="Repita a nova password" minlength="8" required>

                <button type="submit" class="btn" style="width: 100%; background-color: var(--cor-btn-entrar); color: white; margin-top: 10px; padding: 12px; font-size: 16px;" data-i18n="btn_atualizar_pass">
                    Atualizar Palavra-passe
                </button>
                
            </form>
            <?php else: ?>
                <div style="text-align: center; margin-top: 20px;">
                    <p style="color: var(--cor-texto-secundario);" data-i18n="texto_terminar_sessao">A terminar sessão antiga...</p>
                </div>
            <?php endif; ?>

        </div>
    </main>

    <?php if($redirecionar): ?>
    <script>
        // Aguarda 3000 milissegundos (3 segundos) e manda para o Login
        setTimeout(function() {
            window.location.href = 'login.php';
        }, 3000);
    </script>
    <?php endif; ?>
        <script src="tradutor.js"></script>
</body>
</html>