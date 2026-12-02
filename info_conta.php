<?php
session_start();
require 'conexao.php';

// Segurança: Só entra quem tem sessão iniciada
if (!isset($_SESSION['id_utilizador'])) {
    header("Location: login.php");
    exit;
}

$id_utilizador = $_SESSION['id_utilizador'];

// Variáveis com valores por defeito
$nome = "Utilizador";
$email = "";
$genero = "Não especificado";
$perfil_nome = "Membro";
$data_formatada = "Desconhecida";

try {
    // Vamos buscar toda a informação deste utilizador à Base de Dados
    $stmt = $conn->prepare("SELECT nome, email, genero, perfil_id, data_criacao FROM Utilizador WHERE id_utilizador = :id");
    $stmt->bindParam(':id', $id_utilizador);
    $stmt->execute();
    
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $nome = $row['nome'];
        $email = $row['email'];
        $genero = $row['genero'] ? $row['genero'] : 'Não especificado';
        
        // Traduzir o número do perfil para texto legível
        $perfis = [
            1 => 'Administrador',
            2 => 'Diretor Técnico',
            3 => 'Treinador',
            4 => 'Profissional de Saúde',
            5 => 'Investigador',
            6 => 'Atleta'
        ];
        $perfil_nome = isset($perfis[$row['perfil_id']]) ? $perfis[$row['perfil_id']] : 'Membro';

        // Formatar a data para ficar bonita (Ex: 11 de Maio de 2026)
        if (!empty($row['data_criacao'])) {
            $data = new DateTime($row['data_criacao']);
            $meses = ["", "Janeiro", "Fevereiro", "Março", "Abril", "Maio", "Junho", "Julho", "Agosto", "Setembro", "Outubro", "Novembro", "Dezembro"];
            $mes_numero = (int)$data->format('n');
            $data_formatada = $data->format('d') . " de " . $meses[$mes_numero] . " de " . $data->format('Y');
        }
    }
} catch(PDOException $e) {
    // Em caso de erro, mantemos o aspeto visual e não quebramos a página
}

// Criar a inicial do nome para o Avatar (ex: "G" para Guardiola)
$inicial = strtoupper(substr($nome, 0, 1));
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title data-i18n="title_page_info_conta">Informação da Conta | AtletaMed</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .profile-header {
            background: linear-gradient(135deg, var(--cor-azul-sidebar) 0%, #1e293b 100%);
            height: 120px;
            border-radius: 12px 12px 0 0;
            position: relative;
        }
        .profile-avatar {
            width: 80px;
            height: 80px;
            background-color: var(--cor-btn-entrar);
            color: white;
            font-size: 32px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            border: 4px solid white;
            position: absolute;
            bottom: -40px;
            left: 40px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 20px;
        }
        .info-item {
            background-color: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        .info-label {
            font-size: 12px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
            font-weight: bold;
        }
        .info-value {
            font-size: 16px;
            color: #0f172a;
            font-weight: 500;
        }
    </style>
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
        <div class="auth-box" style="width: 100%; max-width: 600px; background: white; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); padding: 0; overflow: hidden;">
            
    <div class="profile-header">
                <a href="javascript:history.back()" style="position: absolute; top: 15px; right: 20px; color: rgba(255,255,255,0.7); text-decoration: none; font-size: 24px; font-weight: bold; transition: color 0.2s; z-index: 10;" onmouseover="this.style.color='white'" onmouseout="this.style.color='rgba(255,255,255,0.7)'" title="Fechar">
                    ✕
                </a>

                <div class="profile-avatar"><?php echo $inicial; ?></div>
            </div>

            
            <div style="padding: 60px 40px 40px 40px;">
                <h2 style="margin-bottom: 5px; color: var(--cor-texto-principal); font-family: var(--fonte-titulos);"><?php echo $nome; ?></h2>
                <p style="color: var(--cor-btn-entrar); font-weight: bold; font-size: 14px; margin-bottom: 30px;">
                    <?php echo $perfil_nome; ?>
                </p>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label" data-i18n="label_email">Endereço de Email</div>
                        <div class="info-value"><?php echo $email; ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label" data-i18n="label_genero">Género</div>
                        <div class="info-value" data-i18n="<?php echo $genero; ?>"><?php echo $genero; ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label" data-i18n="label_id_utilizador">ID de Utilizador</div>
                        <div class="info-value">#<?php echo str_pad($id_utilizador, 4, '0', STR_PAD_LEFT); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label" data-i18n="label_membro_desde">Membro Desde</div>
                        <div class="info-value" data-i18n="data_formatada"><?php echo $data_formatada; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <script src="tradutor.js"></script>
</body>
</html>