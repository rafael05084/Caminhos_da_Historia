<?php
// Inicia ou retoma a sessão PHP para verificar se há um usuário autenticado
session_start();
// Inclui o arquivo de conexão com o banco de dados MySQL.
// Usa 'require' (e não 'include') porque a página depende criticamente do banco para validar usuários
require "conecta.php";

// Define flag inicial como visitante.
// Decisão de arquitetura: acesso público de leitura para democratizar o acesso à história local,
// exigindo login apenas para escrita (envio de causos)
$logado = false;

// Verifica se existe uma sessão ativa registrada
if (isset($_SESSION['usuario'])) {
    // Faz cast explícito para inteiro (int) como medida de segurança contra SQL Injection na consulta abaixo
    $idSessao = (int) $_SESSION['id'];
    // Consulta em tempo real se o usuário ainda existe e se não foi banido pela moderação/administração
    $res = mysqli_query($conexao, "SELECT banido FROM usuarios WHERE id = $idSessao");

    // Verificação defensiva de integridade do schema do banco de dados
    if (!$res) {
        exit("O banco de dados precisa ser atualizado. Abra o arquivo atualizar-banco.php no navegador uma vez e tente de novo.");
    }

    // Caso o registro do usuário tenha sido excluído do banco enquanto a sessão ainda estava ativa no navegador
    if (mysqli_num_rows($res) == 0) {
        session_destroy(); // Encerra a sessão inválida e permite navegar como visitante
    } else {
        $dadosSessao = mysqli_fetch_assoc($res);

        // Regra de segurança/moderação: se o usuário foi banido após fazer login,
        // derruba a sessão imediatamente e redireciona com parâmetro de aviso
        if ($dadosSessao['banido'] == 1) {
            session_destroy();
            header("Location: login.php?banido=1");
            exit; // Interrompe a execução do script após o redirecionamento
        }

        // Usuário válido e ativo: libera funcionalidades de colaborador
        $logado = true;
    }
}

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <!-- Define codificação UTF-8 para suportar acentuação do português sem quebra de caracteres -->
    <meta charset="UTF-8">
    <!-- Configura a viewport para responsividade em celulares e tablets -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Título exibido na aba do navegador -->
    <title>Mapa Histórico - Caminhos da História</title>

    <!-- Pré-conexão aos servidores do Google Fonts para acelerar o carregamento das fontes -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Importa Playfair Display (títulos históricos) e Inter (textos de interface) -->
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!-- Importa o CSS oficial da biblioteca Leaflet via CDN (Content Delivery Network) -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <!-- Folha de estilos global e folha de estilos específica para o mapa e modais -->
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/mapa.css">
</head>
<body class="mapa-page">

    <!-- Cabeçalho compacto da tela do mapa para maximizar a área útil de visualização geográfica -->
    <header class="mapa-header">
        <a href="index.html" class="mapa-voltar">&larr; Início</a>

        <div class="mapa-titulo-wrap">
            <h1>Caminhos da História</h1>
            <span class="mapa-sub">Mapa Histórico — Uruguaiana</span>
        </div>
    </header>

    <!-- Barra de ferramentas: reúne busca textual, filtros por categoria e botão de ação do usuário -->
    <div class="mapa-toolbar">
        <!-- Campo de pesquisa rápida por nome do ponto histórico -->
        <input type="text" id="pesquisa-local" placeholder="🔎 Pesquisar local...">

        <!-- Botões de filtro que utilizam atributos 'data-categoria' para manipulação limpa via JavaScript -->
        <div class="mapa-filtros">
            <button class="filtro-btn ativo" data-categoria="Todos">Todos</button>
            <button class="filtro-btn" data-categoria="Patrimônio Histórico">Patrimônio Histórico</button>
           
            <button class="filtro-btn" data-categoria="Patrimônios Imateriais">Patrimônios Imateriais</button>
			
            <button class="filtro-btn" data-categoria="Cultura">Cultura</button>
          
           
            <button class="filtro-btn" data-categoria="Integração Regional">Integração Regional</button>
        </div>

        <!-- Renderização condicional no servidor (PHP): exibe o botão de envio apenas para usuários logados -->
        <?php if ($logado): ?>
            <a href="enviar-causo.php" class="mapa-voltar" style="white-space:nowrap;">+ Enviar um causo</a>
           
        <?php else: ?>
            <a href="login.php" class="mapa-voltar" style="white-space:nowrap;">Cadastre - se para enviar um causo</a>
        <?php endif; ?>
    </div>

    <!-- Container vazio onde a biblioteca Leaflet injetará o mapa interativo -->
    <div id="mapa"></div>

    <!-- Modal (janela sobreposta) para exibir o dossiê completo de um ponto histórico sem sair da página do mapa -->
    <div class="modal-overlay" id="modal-overlay">
        <div class="modal-box">
            <!-- Botão 'X' para fechar o modal -->
            <button class="modal-fechar" id="modal-fechar">&times;</button>

            <!-- Imagem principal do ponto histórico (oculta por padrão até que o JS carregue uma foto válida) -->
            <img id="modal-imagem" src="" alt="" style="display:none;">

            <!-- Etiqueta de categoria e título do monumento/espaço -->
            <span class="modal-categoria" id="modal-categoria"></span>
            <h2 id="modal-nome"></h2>

            <!-- Seções estruturadas do dossiê histórico preenchidas dinamicamente pelo mapa.js -->
            <h4>História</h4>
            <p id="modal-historia"></p>

            <h4>Importância para Uruguaiana</h4>
            <p id="modal-importancia"></p>

            <h4>Período histórico</h4>
            <p id="modal-periodo"></p>

            <h4>Curiosidades</h4>
            <p id="modal-curiosidades"></p>

            <!-- Seção dinâmica de linha do tempo fotográfica (exibida apenas se o local possuir registros históricos por época) -->
            <div id="modal-timeline-wrap">
                <h4>Linha do tempo</h4>
                <div class="timeline-tabs" id="modal-timeline"></div>
                <img id="modal-timeline-foto" src="" alt="">
                <div id="modal-timeline-legenda"></div>
            </div>

            <!-- Lista de causos enviados pela comunidade e já aprovados por um moderador -->
            <h4>Causos e memórias</h4>
            <div id="modal-causos-lista"></div>
            <!-- Link contextual que direciona para o envio de causo (ou login, caso seja visitante) -->
            <a href="#" id="modal-enviar-causo" class="modal-enviar-causo">+ Contar um causo sobre este local</a>
        </div>
    </div>

    <!-- Importa o script principal do Leaflet antes do 'mapa.js' para que o objeto global 'L' esteja disponível -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        // Ponte PHP -> JavaScript: injeta o estado de autenticação do servidor em uma variável global para o front-end adaptar os links
        var usuarioLogado = <?php if ($logado) { echo "true"; } else { echo "false"; } ?>;
    </script>
    <!-- Script responsável por toda a lógica de interação do mapa -->
    <script src="mapa.js"></script>

</body>
</html>