<?php
// Importa a conexão com o banco de dados MySQL
require "conecta.php";

// Define o cabeçalho HTTP indicando que a resposta não é HTML, mas sim JSON codificado em UTF-8.
// Isso permite que o fetch() do JavaScript interprete os dados diretamente com resposta.json()
header("Content-Type: application/json; charset=utf-8");

// Busca todos os pontos históricos cadastrados em ordem alfabética
$sql = "SELECT * FROM locais ORDER BY nome ASC";
$res = mysqli_query($conexao, $sql);

// Inicializa o array principal que será convertido em JSON ao final
$locais = [];

// Percorre cada local retornado do banco de dados
while ($linha = mysqli_fetch_assoc($res)) {
    // O driver mysqli retorna colunas numéricas/decimais como string por padrão.
    // O cast explícito para (float) garante que o Leaflet receba números reais para plotar as coordenadas
    $linha['latitude'] = (float) $linha['latitude'];
    $linha['longitude'] = (float) $linha['longitude'];

    // ---------- Causos aprovados deste local ----------
    // Faz um JOIN com a tabela 'usuarios' para trazer o nome do autor junto com o causo.
    // Regra de negócio crítica: filtra apenas WHERE c.status = 'aprovado', ocultando causos pendentes ou rejeitados do mapa público
    $sqlCausos = "SELECT c.id, c.titulo, c.texto, c.data_cadastro, u.nome AS autor
                  FROM causos c
                  JOIN usuarios u ON u.id = c.usuario_id
                  WHERE c.local_id = " . (int) $linha['id'] . "
                    AND c.status = 'aprovado'
                  ORDER BY c.data_cadastro DESC";
    $resCausos = mysqli_query($conexao, $sqlCausos);
    $causos = [];
    if ($resCausos) {
        while ($causo = mysqli_fetch_assoc($resCausos)) {
            $causos[] = $causo;
        }
    }
    // Aninha o array de causos aprovados dentro do objeto do próprio local
    $linha['causos'] = $causos;

    // ---------- Linha do tempo (imagens por período) ----------
    // Busca as fotografias históricas vinculadas ao local, ordenadas cronologicamente pela coluna 'ordem'
    $sqlImagens = "SELECT id, periodo, imagem, legenda
                   FROM locais_imagens
                   WHERE local_id = " . (int) $linha['id'] . "
                   ORDER BY ordem ASC, id ASC";
    $resImagens = mysqli_query($conexao, $sqlImagens);
    $imagens = [];
    if ($resImagens) {
        while ($img = mysqli_fetch_assoc($resImagens)) {
            $imagens[] = $img;
        }
    }
    // Aninha o array da linha do tempo dentro do objeto do local
    $linha['linha_do_tempo'] = $imagens;

    // Adiciona o local completo (com seus causos e linha do tempo) na lista final
    $locais[] = $linha;
}

// Converte toda a estrutura de arrays associativos do PHP em uma string JSON válida e envia para o cliente
echo json_encode($locais);