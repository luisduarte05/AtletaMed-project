<?php
session_start(); // Inicia a "memória" do utilizador no site
require 'conexao.php'; // Chama a ligação à base de dados

$erro = ""; // Variável para guardar mensagens de erro

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    try {
        $stmt = $conn->prepare("SELECT * FROM Utilizador WHERE email = :email");
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        $utilizador = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($utilizador && password_verify($password, $utilizador['password_hash'])) {
            
            $_SESSION['id_utilizador'] = $utilizador['id_utilizador'];
            $_SESSION['nome'] = $utilizador['nome'];
            $_SESSION['perfil_id'] = $utilizador['perfil_id'];
            $_SESSION['id_clube'] = $utilizador['id_clube'];

            if ($utilizador['perfil_id'] == 1) { 
                // 1 = Super-Admin
                header("Location: dashboard_admin.php");
                exit;
            } 
            elseif ($utilizador['perfil_id'] == 2) { 
                // 2 = Diretor Técnico
                header("Location:dashboard_diretor.php"); 
                exit;
            } 
            elseif ($utilizador['perfil_id'] == 3) { 
                // 3 = Treinador
                header("Location: treinador.php");
                exit;
            } 
            elseif ($utilizador['perfil_id'] == 4) { 
                // 4 = Profissional de Saúde (Clínico)
                header("Location: clinico.php");
                exit;
            } 
            elseif ($utilizador['perfil_id'] == 6) { 
                // 6 = Atleta
                header("Location: atleta.php");
                exit;
            }
            else {
                header("Location: index.html");
                exit;
            }
            
        } else {
            $erro = "Email ou palavra-passe incorretos!";
        }
    } catch(PDOException $e) {
        $erro = "Erro na base de dados: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AtletaMed | Iniciar Sessão</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    
    <header class="navbar-container">
        <nav class="navbar">
           <div class="logo">
            <a href="index.html" style="text-decoration: none; color: inherit;">AtletaMed</a>
            </div>
            <ul class="nav-links">
                <li><a href="index.html" data-i18n="nav_about">Sobre</a></li>
                <li><a href="clubes.html" data-i18n="nav_clubs">Clubes</a></li>
                <li><a href="investigacao.html" data-i18n="nav_research">Investigação</a></li>
            </ul>
            
            <div class="nav-buttons" style="display: flex; align-items: center; gap: 15px;">
                
                <select id="language-select" style="padding: 5px 10px; border-radius: 8px; background-color: #1e293b; color: #f8fafc; border: 1px solid #334155; cursor: pointer; font-weight: bold; outline: none;">
                    <option value="pt">🇵🇹 PT</option>
                    <option value="en">🇬🇧 EN</option>
                </select>

                <a href="login.php" class="btn btn-entrar" data-i18n="btn_login">Entrar</a>
                <a href="registar.php" class="btn btn-registar" data-i18n="btn_register">Registar</a>
            </div>
        </nav>
    </header>

    <main class="auth-wrapper">
        <div class="auth-box">
            <h2 data-i18n="titulo_login">Iniciar Sessão</h2>
            
            <?php if(!empty($erro)): ?>
                <div style="color: #D8000C; background-color: #FFBABA; padding: 10px; border-radius: 5px; margin-bottom: 15px; text-align: center; font-size: 14px;">
                    <?php echo $erro; ?>
                </div>
            <?php endif; ?>
            
            <form id="formLogin" action="login.php" method="POST">
                <label class="auth-label" data-i18n="label_email">Endereço de Email</label>
                <input type="email" name="email" id="emailLogin" class="auth-input" data-i18n="placeholder_email" placeholder="exemplo@atletamed.pt" required>
                
                <label class="auth-label" data-i18n="label_password">Password</label>
                <input type="password" name="password" class="auth-input" data-i18n="placeholder_password" placeholder="A tua password" required>
                
                <button type="submit" class="btn-entrar auth-btn-submit" data-i18n="btn_login">Entrar</button>
                <a href="recuperar_pass.php" class="auth-link" style="margin-top: 15px; display: block; text-align: center;"><span data-i18n="forget_password">Esqueci-me da palavra-passe?</span></a>
                
                <div style="text-align: center; margin-top: 20px; border-top: 1px solid #eee; padding-top: 15px;">
                    <p style="font-size: 14px; color: var(--cor-texto-secundario); margin-bottom: 10px;" data-i18n="texto_ajuda_1">
                        É treinador ou pertence à equipa médica? Peça acesso à direção do seu clube.
                    </p>
                    <a href="registar.php" class="auth-link" style="font-weight: bold; color: var(--cor-btn-registar);" data-i18n="texto_ajuda_2">
                        É um clube novo? Registe-o aqui.
                    </a>
                </div>
            </form>
        </div>
    </main>

    <script src="tradutor.js"></script>
</body>
</html>