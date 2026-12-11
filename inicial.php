<?php
session_start();
require "conecta.php";

// O mapa pode ser visto por qualquer pessoa (visitante ou logado).
// Só enviar causo exige login.
$logado = false;

if (isset($_SESSION['usuario'])) {
    // confere se o usuário da sessão ainda existe e não foi banido
    $idSessao = (int) $_SESSION['id'];
    $res = mysqli_query($conexao, "SELECT banido FROM usuarios WHERE id = $idSessao");

    // se a consulta falhou, a coluna "banido" ainda não existe no banco
    if (!$res) {
        exit("O banco de dados precisa ser atualizado. Abra o arquivo atualizar-banco.php no navegador uma vez e tente de novo.");
    }

    if (mysqli_num_rows($res) == 0) {
        // usuário removido do sistema: encerra a sessão e segue como visitante
        session_destroy();
    } else {
        $dadosSessao = mysqli_fetch_assoc($res);

        if ($dadosSessao['banido'] == 1) {
            session_destroy();
            header("Location: login.php?banido=1");
            exit;
        }

        $logado = true;
    }
}

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mapa Histórico - Caminhos da História</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/mapa.css">
</head>
<body class="mapa-page">

    <header class="mapa-header">
        <a href="index.html" class="mapa-voltar">&larr; Início</a>

        <div class="mapa-titulo-wrap">
            <h1>Caminhos da História</h1>
            <span class="mapa-sub">Mapa Histórico — Uruguaiana</span>
        </div>
    </header>

    <div class="mapa-toolbar">
        <input type="text" id="pesquisa-local" placeholder="🔎 Pesquisar local...">

        <div class="mapa-filtros">
            <button class="filtro-btn ativo" data-categoria="Todos">Todos</button>
            <button class="filtro-btn" data-categoria="Patrimônio Histórico">Patrimônio Histórico</button>
            <button class="filtro-btn" data-categoria="Patrimônio Religioso">Patrimônio Religioso</button>
            <button class="filtro-btn" data-categoria="Patrimônios Imateriais">Patrimônios Imateriais</button>
            <button class="filtro-btn" data-categoria="Cultura">Cultura</button>
            <button class="filtro-btn" data-categoria="Tradição Gaúcha">Tradição Gaúcha</button>
            <button class="filtro-btn" data-categoria="Turismo">Turismo</button>
            <button class="filtro-btn" data-categoria="Integração Regional">Integração Regional</button>
        </div>

        <div class="mapa-acoes">
            <?php if ($logado): ?>
                <a href="enviar-causo.php" class="mapa-voltar">+ Enviar um causo</a>
                <a href="logout.php" class="mapa-voltar">Sair</a>
            <?php else: ?>
                <a href="login.php" class="mapa-voltar">Entrar para enviar um causo</a>
            <?php endif; ?>
        </div>
    </div>

    <div id="mapa"></div>

    <!-- Modal de detalhes do local -->
    <div class="modal-overlay" id="modal-overlay">
        <div class="modal-box">
            <button class="modal-fechar" id="modal-fechar">&times;</button>

            <img id="modal-imagem" src="" alt="" style="display:none;">

            <span class="modal-categoria" id="modal-categoria"></span>
            <h2 id="modal-nome"></h2>

            <h4>História</h4>
            <p id="modal-historia"></p>

            <h4>Importância para Uruguaiana</h4>
            <p id="modal-importancia"></p>

            <h4>Período histórico</h4>
            <p id="modal-periodo"></p>

            <h4>Curiosidades</h4>
            <p id="modal-curiosidades"></p>

            <div id="modal-timeline-wrap">
                <h4>Linha do tempo</h4>
                <div class="timeline-tabs" id="modal-timeline"></div>
                <img id="modal-timeline-foto" src="" alt="">
                <div id="modal-timeline-legenda"></div>
            </div>

            <h4>Causos e memórias</h4>
            <div id="modal-causos-lista"></div>
            <a href="#" id="modal-enviar-causo" class="modal-enviar-causo">+ Contar um causo sobre este local</a>
        </div>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        // o mapa.js usa isso para mostrar o link certo de "contar um causo"
        var usuarioLogado = <?php if ($logado) { echo "true"; } else { echo "false"; } ?>;
    </script>
    <script src="mapa.js"></script>

</body>
</html>