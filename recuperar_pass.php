<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Palavra-passe | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body style="background-color: var(--cor-cinza-fundo);">
    <header class="navbar-container">
        <div class="navbar">
            <div class="logo">AtletaMed</div>
            
            <div class="nav-buttons" style="display: flex; align-items: center; gap: 15px;">
                <select id="language-select" style="padding: 5px 10px; border-radius: 8px; background-color: #1e293b; color: #f8fafc; border: 1px solid #334155; cursor: pointer; font-weight: bold; outline: none;">
                    <option value="pt">🇵🇹 PT</option>
                    <option value="en">🇬🇧 EN</option>
                </select>

                <a href="login.php" class="btn btn-entrar" style="background-color: transparent; border: 1px solid var(--cor-texto-principal); color: var(--cor-texto-principal);" data-i18n="btn_ir_login">Ir para o Login</a>
            </div>
            
        </div>
    </header>

    <div class="auth-wrapper">
        <div class="auth-box">
            <h2 data-i18n="titulo_recuperar">Recuperar Acesso</h2>
            
            <p style="text-align: center; color: var(--cor-texto-secundario); margin-bottom: 25px; font-size: 14.5px;" data-i18n="desc_recuperar">
                Insere o endereço de email associado à tua conta. Iremos enviar um link e uma palavra-passe temporária para recuperares o acesso.
            </p>

            <form action="processar_recuperacao.php" method="POST">
                
                <label class="auth-label" data-i18n="label_email">Email</label>
                <input type="email" name="email" class="auth-input" data-i18n="placeholder_email" placeholder="O teu email" required>

                <button type="submit" class="auth-btn-submit" style="background-color: var(--cor-azul-sidebar);" data-i18n="btn_enviar_recuperacao">
                    Enviar email de recuperação
                </button>

            </form>

            <a href="login.php" class="auth-link" style="margin-top: 25px; display: block; text-align: center;" data-i18n="btn_voltar">Voltar</a>
        </div>
    </div>
    <script src="tradutor.js"></script>
</body>
</html>