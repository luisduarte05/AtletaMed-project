<?php
session_start();
require 'conexao.php';

if (!isset($_SESSION['id_utilizador'])) {
    exit('Acesso negado');
}

$estado = isset($_GET['estado']) ? $_GET['estado'] : '';
$id_equipa = isset($_GET['id_equipa']) ? intval($_GET['id_equipa']) : 0;

if ($id_equipa === 0) {
    exit('Equipa inválida');
}

try {
    // Construir a Query dinamicamente dependendo do filtro escolhido
    if ($estado === 'apto' || $estado === 'inapto' || $estado === 'condicionado') {
        $estado_formatado = ucfirst($estado); 
        $query = "
            SELECT u.id_utilizador, u.nome, a.estado_clinico, a.posicao, a.data_nascimento,
                   COALESCE((SELECT SUM(minutos) FROM Exposicao_Fisica WHERE id_atleta = u.id_utilizador), 0) AS total_minutos
            FROM Utilizador u
            INNER JOIN Atleta a ON u.id_utilizador = a.id_utilizador
            WHERE a.id_equipa = :id_equipa AND a.estado_clinico = :estado
            ORDER BY u.nome ASC
        ";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':estado', $estado_formatado);
    } else {
        // Se for "Todos os Estados" ou inválido, traz tudo
        $query = "
            SELECT u.id_utilizador, u.nome, a.estado_clinico, a.posicao, a.data_nascimento,
                   COALESCE((SELECT SUM(minutos) FROM Exposicao_Fisica WHERE id_atleta = u.id_utilizador), 0) AS total_minutos
            FROM Utilizador u
            INNER JOIN Atleta a ON u.id_utilizador = a.id_utilizador
            WHERE a.id_equipa = :id_equipa
            ORDER BY u.nome ASC
        ";
        $stmt = $conn->prepare($query);
    }

    $stmt->bindParam(':id_equipa', $id_equipa);
    $stmt->execute();
    $atletas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Gerar as linhas da tabela em HTML
    if (count($atletas) > 0) {
        $contador = 1;
        foreach ($atletas as $atleta) {
            // A class 'linha-atleta' e o 'data-posicao' mantêm o filtro das posições a funcionar!
            echo '<tr class="linha-atleta" data-posicao="'.htmlspecialchars($atleta['posicao'] ?? 'Indefinido').'" style="border-bottom: 1px solid #eee;">';
            echo '<td style="text-align: center; color: var(--cor-texto-secundario);">' . $contador . '</td>';
            echo '<td style="text-align: left; font-weight: bold;">' . htmlspecialchars($atleta['nome']) . '</td>';
            
            // Posição Real
            echo '<td style="text-align: center; color: var(--cor-texto-secundario);">' . htmlspecialchars($atleta['posicao'] ?? '--') . '</td>';
            
            // Estado Clínico com a bolinha de cor correta
            echo '<td style="text-align: center;">';
            if (strtolower($atleta['estado_clinico']) === 'inapto') {
                echo '<span class="status-dot status-nao-apto" style="display:inline-block; margin-right:5px; background-color: #ef4444; width: 8px; height: 8px; border-radius: 50%;"></span> Inapto';
            } elseif (strtolower($atleta['estado_clinico']) === 'condicionado') {
                echo '<span class="status-dot status-condicionado" style="display:inline-block; margin-right:5px; background-color: #f59e0b; width: 8px; height: 8px; border-radius: 50%;"></span> Condicionado';
            } else {
                echo '<span class="status-dot status-apto" style="display:inline-block; margin-right:5px; background-color: #22c55e; width: 8px; height: 8px; border-radius: 50%;"></span> Apto';
            }
            echo '</td>';
            
            // Carga Semanal atualizada para mostrar os minutos reais
            echo '<td style="text-align: center; font-weight: bold; color: var(--cor-azul-sidebar);">' . htmlspecialchars($atleta['total_minutos']) . ' min</td>';
            
            // Data de Nascimento 
            echo '<td style="text-align: center; color: var(--cor-texto-secundario);">';
            echo !empty($atleta['data_nascimento']) ? date('d/m/Y', strtotime($atleta['data_nascimento'])) : '--';
            echo '</td>';
            
            echo '</tr>';
            $contador++;
        }
    } else {
        echo '<tr>
                <td colspan="6" style="text-align: center; padding: 40px; color: var(--cor-texto-secundario);">
                    <em>Nenhum atleta encontrado com este estado clínico.</em>
                </td>
              </tr>';
    }
} catch (PDOException $e) {
    echo '<tr><td colspan="6" style="text-align: center; color: red;">Erro ao filtrar: ' . $e->getMessage() . '</td></tr>';
}
?>