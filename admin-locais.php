<?php
// Inicia a sessão para acessar os dados de autenticação ($_SESSION)
session_start();
// Importa a conexão com o banco de dados MySQL (require interrompe o script caso o arquivo não exista)
require "conecta.php";

// Controle de Acesso Baseado em Papéis (RBAC):
// Bloqueia visitantes e usuários comuns, permitindo apenas 'administrador' e 'moderador'
if (!isset($_SESSION['usuario']) || ($_SESSION['nivel'] !== 'administrador' && $_SESSION['nivel'] !== 'moderador')) {
    header("Location:login.php");
    exit;
}

// Define a pasta física onde as imagens dos locais serão armazenadas e cria automaticamente caso não exista
$pastaUploads = "uploads/locais/";
if (!is_dir($pastaUploads)) {
    // Permissão 0755: leitura/execução pública para o navegador carregar as fotos, escrita apenas pelo servidor
    mkdir($pastaUploads, 0755, true);
}

// ---------- Cadastrar ou atualizar local ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['acao'] == 'salvar_local') {
    // Escapa caracteres especiais (aspas) nos campos textuais para prevenir SQL Injection
    $nome = mysqli_real_escape_string($conexao, $_POST['nome']);
    $descricao = mysqli_real_escape_string($conexao, $_POST['descricao']);
    $historia = mysqli_real_escape_string($conexao, $_POST['historia']);
    $categoria = mysqli_real_escape_string($conexao, $_POST['categoria']);
    $latitude = mysqli_real_escape_string($conexao, $_POST['latitude']);
    $longitude = mysqli_real_escape_string($conexao, $_POST['longitude']);
    $periodo_historico = mysqli_real_escape_string($conexao, $_POST['periodo_historico']);
    $curiosidades = mysqli_real_escape_string($conexao, $_POST['curiosidades']);
    $importancia = mysqli_real_escape_string($conexao, $_POST['importancia']);

    // Upload da imagem principal (opcional na edição)
    $novaImagem = "";
    if ($_FILES['imagem_upload']['name'] != "") {
        // Extrai a extensão em minúsculo para validar o formato
        $extensao = strtolower(pathinfo($_FILES['imagem_upload']['name'], PATHINFO_EXTENSION));

        // Whitelist de extensões permitidas: impede upload de arquivos executáveis ou scripts maliciosos (.php)
        if ($extensao == 'jpg' || $extensao == 'jpeg' || $extensao == 'png' || $extensao == 'webp') {
            // Gera identificador único (uniqid) para evitar sobrescrever arquivos com nomes iguais
            $nomeArquivo = uniqid('local_') . '.' . $extensao;

            // Move o arquivo da pasta temporária do PHP para o diretório definitivo
            if (move_uploaded_file($_FILES['imagem_upload']['tmp_name'], $pastaUploads . $nomeArquivo)) {
                $novaImagem = $pastaUploads . $nomeArquivo;
            }
        }
    }

    // Se existir $_POST['id'], trata-se de edição (UPDATE); caso contrário, novo cadastro (INSERT)
    if (isset($_POST['id'])) {
        $id = (int) $_POST['id'];

        // Só altera a coluna 'imagem' no banco se um novo arquivo tiver sido enviado
        $sqlImagem = "";
        if ($novaImagem != "") {
            $sqlImagem = ", imagem = '$novaImagem'";
        }

        $sql = "UPDATE locais SET
                    nome = '$nome',
                    descricao = '$descricao',
                    historia = '$historia',
                    categoria = '$categoria',
                    latitude = '$latitude',
                    longitude = '$longitude',
                    periodo_historico = '$periodo_historico',
                    curiosidades = '$curiosidades',
                    importancia = '$importancia'
                    $sqlImagem
                WHERE id = $id";
        mysqli_query($conexao, $sql);

        // Redireciona via GET (padrão PRG) mantendo o formulário em modo de edição
        header("Location:admin-locais.php?editar=$id");
        exit;
    } else {
        // Cadastro de novo ponto histórico no banco
        $sql = "INSERT INTO locais
                    (nome, descricao, historia, categoria, latitude, longitude, periodo_historico, curiosidades, importancia, imagem)
                VALUES
                    ('$nome', '$descricao', '$historia', '$categoria', '$latitude', '$longitude', '$periodo_historico', '$curiosidades', '$importancia', '$novaImagem')";
        mysqli_query($conexao, $sql);

        header("Location:admin-locais.php");
        exit;
    }
}

// ---------- Adicionar imagem da linha do tempo ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['acao'] == 'adicionar_timeline') {
    $local_id = (int) $_POST['local_id'];
    $periodo = mysqli_real_escape_string($conexao, $_POST['periodo']);
    $legenda = mysqli_real_escape_string($conexao, $_POST['legenda']);

    $imagem = "";
    if ($_FILES['imagem_timeline']['name'] != "") {
        $extensao = strtolower(pathinfo($_FILES['imagem_timeline']['name'], PATHINFO_EXTENSION));

        if ($extensao == 'jpg' || $extensao == 'jpeg' || $extensao == 'png' || $extensao == 'webp') {
            $nomeArquivo = uniqid('local_') . '.' . $extensao;

            if (move_uploaded_file($_FILES['imagem_timeline']['tmp_name'], $pastaUploads . $nomeArquivo)) {
                $imagem = $pastaUploads . $nomeArquivo;
            }
        }
    }

    // Insere a foto cronológica na tabela relacional 1:N (locais_imagens)
    if ($imagem != "") {
        $sql = "INSERT INTO locais_imagens (local_id, periodo, imagem, legenda)
                VALUES ($local_id, '$periodo', '$imagem', '$legenda')";
        mysqli_query($conexao, $sql);
    }

    header("Location:admin-locais.php?editar=$local_id");
    exit;
}

// ---------- Excluir local ----------
if (isset($_GET['excluir'])) {
    $id = (int) $_GET['excluir'];
    // Exclui o ponto histórico e limpa também as fotos associadas a ele na linha do tempo
    mysqli_query($conexao, "DELETE FROM locais WHERE id = $id");
    mysqli_query($conexao, "DELETE FROM locais_imagens WHERE local_id = $id");
    header("Location:admin-locais.php");
    exit;
}

// ---------- Excluir imagem da linha do tempo ----------
if (isset($_GET['excluir_timeline'])) {
    $idImg = (int) $_GET['excluir_timeline'];
    $localId = (int) $_GET['local_id'];
    mysqli_query($conexao, "DELETE FROM locais_imagens WHERE id = $idImg");
    header("Location:admin-locais.php?editar=$localId");
    exit;
}

// ---------- Carregar local para edição ----------
// Inicializa as variáveis vazias (modo padrão de novo cadastro)
$editando = false;
$valNome = "";
$valDescricao = "";
$valHistoria = "";
$valCategoria = "";
$valLatitude = "";
$valLongitude = "";
$valPeriodo = "";
$valCuriosidades = "";
$valImportancia = "";
$valImagem = "";

// Se existir ?editar=ID na URL, carrega os dados do local para reaproveitar o mesmo formulário
if (isset($_GET['editar'])) {
    $id = (int) $_GET['editar'];
    $res = mysqli_query($conexao, "SELECT * FROM locais WHERE id = $id");

    if (mysqli_num_rows($res) > 0) {
        $localEdicao = mysqli_fetch_assoc($res);
        $editando = true;

        $valNome = $localEdicao['nome'];
        $valDescricao = $localEdicao['descricao'];
        $valHistoria = $localEdicao['historia'];
        $valCategoria = $localEdicao['categoria'];
        $valLatitude = $localEdicao['latitude'];
        $valLongitude = $localEdicao['longitude'];
        $valPeriodo = $localEdicao['periodo_historico'];
        $valCuriosidades = $localEdicao['curiosidades'];
        $valImportancia = $localEdicao['importancia'];
        $valImagem = $localEdicao['imagem'];

        // Busca as fotos já cadastradas na linha do tempo deste local
        $resTimeline = mysqli_query($conexao, "SELECT * FROM locais_imagens WHERE local_id = $id ORDER BY ordem ASC, id ASC");
    }
}

// Consulta geral para preencher a tabela de locais cadastrados no final da página
$sqlLocais = "SELECT * FROM locais ORDER BY nome ASC";
$resLocais = mysqli_query($conexao, $sqlLocais);

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Administrar Locais - Caminhos da História</title>
    <!-- Fontes Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Folha de estilos administrativa com cache busting dinâmico -->
    <link rel="stylesheet" href="css/admin.css?v=<?php echo time(); ?>">
    <style>
        /* Centraliza títulos e formulários dentro dos cards */
        .card-form h2 { text-align: center; }
        .card-form form { margin-left: auto; margin-right: auto; }
        .card-form button[type="submit"] { align-self: center; }

        /* ---------- Modal de confirmação ---------- */
        .modal-adm-overlay {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(0, 0, 0, 0.65);
        }

        .modal-adm-overlay.aberto {
            display: flex;
        }

        .modal-adm-box {
            background-color: #132447;
            border-top: 5px solid var(--cor);
            border-radius: 14px;
            padding: 32px 36px;
            max-width: 460px;
            width: 100%;
            text-align: center;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.5);
            font-family: 'Inter', sans-serif;
        }

        .modal-adm-box.aviso { --cor: #e0a83e; --txt: #f2c94c; }

        .modal-adm-icone {
            width: 56px;
            height: 56px;
            margin: 0 auto 14px;
            border-radius: 50%;
            background-color: var(--cor);
            color: #fff;
            font-size: 1.7rem;
            font-weight: 700;
            line-height: 56px;
        }

        .modal-adm-box h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem;
            color: var(--txt);
            margin: 0 0 10px 0;
        }

        .modal-adm-box p {
            color: rgba(255, 255, 255, 0.88);
            font-size: 0.9rem;
            line-height: 1.6;
            margin: 0 0 22px 0;
        }

        .modal-adm-acoes {
            display: flex;
            justify-content: center;
            gap: 12px;
        }

        .btn-modal {
            display: inline-block;
            border: none;
            border-radius: 999px;
            padding: 11px 32px;
            font-family: 'Inter', sans-serif;
            font-weight: 700;
            font-size: 0.9rem;
            cursor: pointer;
            color: #fff;
        }

        .btn-modal:hover {
            filter: brightness(0.9);
        }

        .btn-modal.cancelar {
            background-color: transparent;
            border: 1px solid rgba(255, 255, 255, 0.5);
        }

        .btn-modal.ok {
            background-color: #2e9e5b;
        }

        .btn-modal.perigo {
            background-color: #C0392B;
        }
    </style>
</head>
<body class="admin-page" style="background-image: linear-gradient(135deg, rgba(13,30,61,0.88) 0%, rgba(13,30,61,0.72) 50%, rgba(13,30,61,0.85) 100%), url('css/fundo.png'); background-size: cover; background-position: center; background-attachment: fixed;">

    <!-- Cabeçalho dinâmico: adapta o título e o menu conforme o perfil logado (moderador ou administrador) -->
    <header class="admin-header">
        <div>
            <?php if ($_SESSION['nivel'] == 'moderador'): ?>
                <h1>Painel do Moderador</h1>
            <?php else: ?>
                <h1>Área do Administrador</h1>
            <?php endif; ?>
            <span class="admin-sub">Caminhos da História — Uruguaiana</span>
        </div>
        <?php if ($_SESSION['nivel'] == 'moderador'): ?>
        <nav class="admin-nav">
            <a href="admin-causos.php">Voltar ao painel</a>
            <a href="logout.php" class="admin-nav-sair">Sair</a>
        </nav>
        <?php else: ?>
        <a href="logout.php" class="admin-nav-sair">Sair</a>
        <?php endif; ?>
    </header>

    <main class="admin-main">

        <!-- Card 1: Formulário unificado de Cadastro e Edição de Locais -->
        <section class="admin-card card-form">
            <?php if ($editando): ?>
                <h2>Editar local</h2>
            <?php else: ?>
                <h2>Cadastrar novo local</h2>
            <?php endif; ?>

            <!-- enctype="multipart/form-data" é obrigatório para o navegador enviar arquivos binários ($_FILES) -->
            <form method="POST" enctype="multipart/form-data" class="confirmar"
                <?php if ($editando): ?>
                data-titulo="Salvar alterações?" data-texto="Deseja salvar as alterações deste local?" data-botao="Sim, salvar" data-cor="ok"
                <?php else: ?>
                data-titulo="Cadastrar local?" data-texto="Deseja cadastrar este novo local?" data-botao="Sim, cadastrar" data-cor="ok"
                <?php endif; ?>>
                <input type="hidden" name="acao" value="salvar_local">
                <?php if ($editando): ?>
                    <input type="hidden" name="id" value="<?php echo $localEdicao['id']; ?>">
                <?php endif; ?>

                <input type="text" name="nome" placeholder="Nome do local" value="<?php echo htmlspecialchars($valNome); ?>" required>

                <textarea name="descricao" placeholder="Descrição breve" rows="2" required><?php echo htmlspecialchars($valDescricao); ?></textarea>

                <textarea name="historia" placeholder="História completa" rows="4"><?php echo htmlspecialchars($valHistoria); ?></textarea>

                <select name="categoria" required>
                    <option value="Patrimônio Histórico" <?php if ($valCategoria == 'Patrimônio Histórico') { echo 'selected'; } ?>>Patrimônio Histórico</option>
                    <option value="Patrimônio Religioso" <?php if ($valCategoria == 'Patrimônio Religioso') { echo 'selected'; } ?>>Patrimônio Religioso</option>
                    <option value="Patrimônios Imateriais" <?php if ($valCategoria == 'Patrimônios Imateriais') { echo 'selected'; } ?>>Patrimônios Imateriais</option>
                    <option value="Cultura" <?php if ($valCategoria == 'Cultura') { echo 'selected'; } ?>>Cultura</option>
                    <option value="Tradição Gaúcha" <?php if ($valCategoria == 'Tradição Gaúcha') { echo 'selected'; } ?>>Tradição Gaúcha</option>
                    <option value="Turismo" <?php if ($valCategoria == 'Turismo') { echo 'selected'; } ?>>Turismo</option>
                    <option value="Integração Regional" <?php if ($valCategoria == 'Integração Regional') { echo 'selected'; } ?>>Integração Regional</option>
                </select>

                <input type="text" name="latitude" placeholder="Latitude (ex: -29.7555)" value="<?php echo $valLatitude; ?>" required>
                <input type="text" name="longitude" placeholder="Longitude (ex: -57.0878)" value="<?php echo $valLongitude; ?>" required>

                <input type="text" name="periodo_historico" placeholder="Período histórico" value="<?php echo htmlspecialchars($valPeriodo); ?>">

                <textarea name="curiosidades" placeholder="Curiosidades" rows="2"><?php echo htmlspecialchars($valCuriosidades); ?></textarea>

                <textarea name="importancia" placeholder="Importância para Uruguaiana" rows="2"><?php echo htmlspecialchars($valImportancia); ?></textarea>

                <label style="font-size:0.85rem; color:rgba(255,255,255,0.7);">Imagem principal do local</label>
                <!-- Atributo accept filtra a janela de seleção de arquivos no sistema operacional do usuário -->
                <input type="file" name="imagem_upload" accept=".jpg,.jpeg,.png,.webp">

                <?php if ($valImagem != ""): ?>
                    <img src="<?php echo $valImagem; ?>" class="admin-img-preview" alt="Imagem atual">
                <?php endif; ?>

                <?php if ($editando): ?>
                    <button type="submit">Salvar alterações</button>
                <?php else: ?>
                    <button type="submit">Cadastrar local</button>
                <?php endif; ?>
            </form>
        </section>

        <!-- Card 2: Gerenciamento da Linha do Tempo Fotográfica (exibido apenas ao editar um local existente) -->
        <?php if ($editando): ?>
        <section class="admin-card card-form">
            <h2>Linha do tempo de "<?php echo $localEdicao['nome']; ?>"</h2>

            <form method="POST" enctype="multipart/form-data" class="confirmar"
                data-titulo="Adicionar à linha do tempo?" data-texto="Deseja adicionar esta imagem à linha do tempo deste local?" data-botao="Sim, adicionar" data-cor="ok">
                <input type="hidden" name="acao" value="adicionar_timeline">
                <input type="hidden" name="local_id" value="<?php echo $localEdicao['id']; ?>">

                <input type="text" name="periodo" placeholder="Período (ex: Década de 1940)" required>
                <input type="text" name="legenda" placeholder="Fonte da Imagem">
                <input type="file" name="imagem_timeline" accept=".jpg,.jpeg,.png,.webp" required>

                <button type="submit">Adicionar imagem à linha do tempo</button>
            </form>

            <div style="margin-top: 20px;">
                <?php if (mysqli_num_rows($resTimeline) == 0): ?>
                    <p class="admin-vazio">Nenhuma imagem cadastrada ainda para este local.</p>
                <?php endif; ?>

                <?php while ($img = mysqli_fetch_assoc($resTimeline)): ?>
                    <div class="timeline-admin-item">
                        <img src="<?php echo $img['imagem']; ?>" alt="<?php echo $img['periodo']; ?>">
                        <div class="timeline-info">
                            <div class="timeline-periodo"><?php echo $img['periodo']; ?></div>
                            <div class="timeline-legenda">
                                <?php if ($img['legenda'] != ""): ?>
                                    Fonte: <?php echo htmlspecialchars($img['legenda']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <a href="admin-locais.php?excluir_timeline=<?php echo $img['id']; ?>&local_id=<?php echo $localEdicao['id']; ?>" class="confirmar"
                           data-titulo="Excluir imagem?" data-texto="Deseja excluir esta imagem da linha do tempo? Essa ação não pode ser desfeita." data-botao="Sim, excluir" data-cor="perigo">Excluir</a>
                    </div>
                <?php endwhile; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Card 3: Tabela de listagem geral dos locais cadastrados -->
        <section class="admin-card">
            <h2>Locais cadastrados</h2>
            <table class="admin-table">
                <tr>
                    <th>Nome</th>
                    <th>Categoria</th>
                    <th>Ação</th>
                </tr>
                <?php while ($local = mysqli_fetch_assoc($resLocais)): ?>
                <tr>
                    <td><?php echo $local['nome']; ?></td>
                    <td><?php echo $local['categoria']; ?></td>
                    <td>
                        <a href="admin-locais.php?editar=<?php echo $local['id']; ?>">Editar</a> |
                        <a href="admin-locais.php?excluir=<?php echo $local['id']; ?>" class="confirmar"
                           data-titulo="Excluir local?" data-texto="Deseja excluir o local &quot;<?php echo htmlspecialchars($local['nome']); ?>&quot;? As imagens da linha do tempo dele também serão excluídas. Essa ação não pode ser desfeita." data-botao="Sim, excluir" data-cor="perigo">Excluir</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </table>
        </section>

    </main>

    <!-- Modal genérico de confirmação antes de cadastrar, editar ou excluir -->
    <div class="modal-adm-overlay" id="modalConfirma">
        <div class="modal-adm-box aviso">
            <div class="modal-adm-icone">!</div>
            <h3 id="tituloConfirma"></h3>
            <p id="textoConfirma"></p>
            <div class="modal-adm-acoes">
                <button type="button" class="btn-modal cancelar" id="btnCancelarConfirma">Cancelar</button>
                <button type="button" class="btn-modal ok" id="btnConfirmar">Confirmar</button>
            </div>
        </div>
    </div>

    <script>
        // ---------- Confirmação antes de cadastrar, editar ou excluir ----------
        var modalConfirma = document.getElementById('modalConfirma');
        var formPendente = null;
        var linkPendente = "";

        // Preenche dinamicamente o modal com os atributos data-* do elemento clicado
        function abrirConfirma(elemento) {
            document.getElementById('tituloConfirma').textContent = elemento.dataset.titulo;
            document.getElementById('textoConfirma').textContent = elemento.dataset.texto;

            var btnConfirmar = document.getElementById('btnConfirmar');
            btnConfirmar.textContent = elemento.dataset.botao;
            btnConfirmar.className = 'btn-modal ' + elemento.dataset.cor;

            modalConfirma.classList.add('aberto');
        }

        function fecharConfirma() {
            modalConfirma.classList.remove('aberto');
            formPendente = null;
            linkPendente = "";
        }

        // Intercepta a submissão de formulários com classe 'confirmar'
        document.querySelectorAll('form.confirmar').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                formPendente = form;
                linkPendente = "";
                abrirConfirma(form);
            });
        });

        // Intercepta cliques em links destrutivos (excluir) com classe 'confirmar'
        document.querySelectorAll('a.confirmar').forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                linkPendente = link.href;
                formPendente = null;
                abrirConfirma(link);
            });
        });

        // Dispara o formulário ou navegação somente após a confirmação explícita
        document.getElementById('btnConfirmar').addEventListener('click', function () {
            if (formPendente != null) {
                formPendente.submit();
            } else if (linkPendente != "") {
                window.location.href = linkPendente;
            }
        });

        document.getElementById('btnCancelarConfirma').addEventListener('click', fecharConfirma);

        modalConfirma.addEventListener('click', function (e) {
            if (e.target === modalConfirma) fecharConfirma();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') fecharConfirma();
        });
    </script>

</body>
</html>