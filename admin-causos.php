<?php
// Inicia a sessão para acessar os dados do usuário autenticado ($_SESSION)
session_start();
// Importa a conexão com o banco de dados MySQL (require interrompe a execução se o arquivo faltar)
require "conecta.php";
// Importa as constantes/variáveis globais de regra de negócio ($limiteRejeicoes e $urlSite)
require "config.php";

// Controle de Acesso Baseado em Papéis (RBAC):
// Bloqueia visitantes e usuários comuns, permitindo apenas 'administrador' e 'moderador'
if (!isset($_SESSION['usuario']) || ($_SESSION['nivel'] !== 'administrador' && $_SESSION['nivel'] !== 'moderador')) {
    header("Location:login.php");
    exit;
}

// Flags booleanas de feedback visual recuperadas via URL (padrão Post/Redirect/Get - PRG)
$cadastrado = false;
$aprovado = false;
$rejeitado = false;
$emailOk = false;
$usuarioBanido = false;
$erroMotivo = false;

if (isset($_GET['cadastrado'])) {
    $cadastrado = true;
}
if (isset($_GET['aprovado'])) {
    $aprovado = true;
}
if (isset($_GET['rejeitado'])) {
    $rejeitado = true;
}
if (isset($_GET['banido'])) {
    $usuarioBanido = true;
}
if (isset($_GET['erro'])) {
    $erroMotivo = true;
}
if (isset($_GET['email']) && $_GET['email'] == 'ok') {
    $emailOk = true;
}

// ---------- Cadastrar causo (feito pelo moderador, já entra aprovado) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['acao'] == 'salvar_causo') {
    // Cast para inteiro (int) evita SQL Injection no ID do local
    $local_id = (int) $_POST['local_id'];
    // Escapa caracteres especiais (aspas) nos campos textuais antes de montar a query SQL
    $titulo = mysqli_real_escape_string($conexao, $_POST['titulo']);
    $texto = mysqli_real_escape_string($conexao, $_POST['texto']);
    $usuario_id = $_SESSION['id'];

    // Regra de negócio: causo cadastrado diretamente pela equipe de curadoria já nasce com status = 'aprovado'
    $sql = "INSERT INTO causos (local_id, usuario_id, titulo, texto, status)
            VALUES ($local_id, $usuario_id, '$titulo', '$texto', 'aprovado')";
    mysqli_query($conexao, $sql);

    // Redireciona via GET (PRG) para evitar duplicação caso o moderador atualize a página (F5)
    header("Location:admin-causos.php?cadastrado=1");
    exit;
}

// ---------- Rejeitar causo (precisa de motivo e avisa o usuário por e-mail) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['acao'] == 'rejeitar') {
    $id = (int) $_POST['id'];
    // trim() remove espaços vazios nas pontas para impedir que o moderador envie um motivo em branco
    $motivoPuro = trim($_POST['motivo']);

    // Validação obrigatória: todo causo rejeitado exige justificativa clara para o cidadão
    if ($motivoPuro == "") {
        header("Location:admin-causos.php?erro=motivo");
        exit;
    }

    $motivo = mysqli_real_escape_string($conexao, $motivoPuro);

    // Consulta relacional com JOIN em 3 tabelas para recuperar dados do causo, do autor e do local histórico
    $sql = "SELECT c.*, u.nome AS autor_nome, u.usuario AS autor_email, u.nivel AS autor_nivel, l.nome AS local_nome
            FROM causos c
            JOIN usuarios u ON u.id = c.usuario_id
            JOIN locais l ON l.id = c.local_id
            WHERE c.id = $id AND c.status = 'pendente'";
    $res = mysqli_query($conexao, $sql);

    // Se o causo não existir ou já tiver sido julgado por outro moderador, retorna ao painel
    if (mysqli_num_rows($res) == 0) {
        header("Location:admin-causos.php");
        exit;
    }

    $causoRej = mysqli_fetch_assoc($res);

    // Incrementa o contador acumulativo de rejeições e salva o motivo da recusa no banco
    $rejeicoes = $causoRej['rejeicoes'] + 1;
    $sql = "UPDATE causos
            SET status = 'rejeitado', motivo_rejeicao = '$motivo', rejeicoes = $rejeicoes
            WHERE id = $id";
    mysqli_query($conexao, $sql);

    // Regra disciplinar do TCC: ao atingir o limite de 3 rejeições no mesmo causo, usuários comuns são banidos automaticamente
    $banir = false;
    if ($rejeicoes >= $limiteRejeicoes && $causoRej['autor_nivel'] == 'comum') {
        $banir = true;
        $idAutor = $causoRej['usuario_id'];
        mysqli_query($conexao, "UPDATE usuarios SET banido = 1 WHERE id = $idAutor");
    }

    // Sanitiza os dados com htmlspecialchars() e nl2br() antes de inseri-los no HTML do e-mail (previne HTML Injection)
    $para = $causoRej['autor_email'];
    $nome = htmlspecialchars($causoRej['autor_nome']);
    $tituloEmail = htmlspecialchars($causoRej['titulo']);
    $localEmail = htmlspecialchars($causoRej['local_nome']);
    $motivoEmail = nl2br(htmlspecialchars($motivoPuro));

    // Monta o corpo do e-mail conforme o desfecho (banimento definitivo ou oportunidade de correção)
    if ($banir) {
        $assunto = "Sua conta foi banida";
        $mensagem = "<p>Olá, <b>" . $nome . "</b>.</p>";
        $mensagem = $mensagem . "<p>Seu causo <b>" . $tituloEmail . "</b> (sobre " . $localEmail . ") foi rejeitado pela " . $limiteRejeicoes . "ª vez.</p>";
        $mensagem = $mensagem . "<p><b>Motivo informado pelo moderador:</b><br>" . $motivoEmail . "</p>";
        $mensagem = $mensagem . "<p>Como o limite de " . $limiteRejeicoes . " rejeições do mesmo causo foi atingido, sua conta foi <b>banida</b> do sistema e não será mais possível entrar ou enviar causos.</p>";
    } else {
        $restantes = $limiteRejeicoes - $rejeicoes;
        $assunto = "Seu causo foi rejeitado";
        $mensagem = "<p>Olá, <b>" . $nome . "</b>.</p>";
        $mensagem = $mensagem . "<p>Seu causo <b>" . $tituloEmail . "</b> (sobre " . $localEmail . ") foi <b>rejeitado</b> pelo moderador.</p>";
        $mensagem = $mensagem . "<p><b>Motivo:</b><br>" . $motivoEmail . "</p>";
        // Envia link direto passando ?reenviar=ID para facilitar a edição pelo autor
        $mensagem = $mensagem . "<p>Você pode corrigir e reenviar o causo <a href='" . $urlSite . "/enviar-causo.php?reenviar=" . $id . "'>clicando aqui</a> (é preciso estar logado no sistema).</p>";
        $mensagem = $mensagem . "<p><b>Atenção:</b> esta foi a rejeição " . $rejeicoes . " de " . $limiteRejeicoes . ". Se o causo for rejeitado mais " . $restantes . " vez(es), sua conta será banida.</p>";
    }

    // Invoca o módulo desacoplado de envio SMTP (PHPMailer)
    require "enviar-email.php";

    // Registra eventual erro técnico de SMTP na sessão para exibir ao moderador
    $_SESSION['erro_email'] = $erroEmail ?? 'Erro desconhecido';

    // Constrói a URL de retorno com os parâmetros de feedback
    $destino = "admin-causos.php?rejeitado=1";
    if ($emailEnviado) {
        $destino = $destino . "&email=ok";
    }
    if ($banir) {
        $destino = $destino . "&banido=1";
    }
    header("Location:" . $destino);
    exit;
}

// ---------- Aprovar ----------
if (isset($_GET['aprovar'])) {
    $id = (int) $_GET['aprovar'];
    // Altera status para 'aprovado', liberando a exibição pública no mapa interativo
    mysqli_query($conexao, "UPDATE causos SET status = 'aprovado' WHERE id = $id AND status = 'pendente'");
    header("Location:admin-causos.php?aprovado=1");
    exit;
}

// ---------- Excluir ----------
if (isset($_GET['excluir'])) {
    $id = (int) $_GET['excluir'];
    mysqli_query($conexao, "DELETE FROM causos WHERE id = $id");
    header("Location:admin-causos.php");
    exit;
}

// ---------- Locais para o select ----------
// Busca todos os pontos históricos em ordem alfabética para preencher o formulário de cadastro rápido
$sqlLocais = "SELECT id, nome FROM locais ORDER BY nome ASC";
$resLocais = mysqli_query($conexao, $sqlLocais);

// ---------- Listas das abas ----------
// Consulta SQL base reutilizada para alimentar as três abas de curadoria
$sqlBase = "SELECT c.*, l.nome AS local_nome, u.nome AS autor
            FROM causos c
            JOIN locais l ON l.id = c.local_id
            JOIN usuarios u ON u.id = c.usuario_id";

// Aba 1: Fila FIFO (First-In, First-Out — ORDER BY data_cadastro ASC) para analisar os envios mais antigos primeiro
$sqlPendentes = $sqlBase . " WHERE c.status = 'pendente' ORDER BY c.data_cadastro ASC";
$resPendentes = mysqli_query($conexao, $sqlPendentes);

// Aba 2: Causos devolvidos ao cidadão que ainda possuem tentativas restantes (< 3)
$sqlCorrecao = $sqlBase . " WHERE c.status = 'rejeitado' AND c.rejeicoes < $limiteRejeicoes ORDER BY c.data_cadastro DESC";
$resCorrecao = mysqli_query($conexao, $sqlCorrecao);

// Aba 3: Histórico final (causos aprovados ou rejeitados em definitivo com banimento)
$sqlHistorico = $sqlBase . " WHERE c.status = 'aprovado' OR (c.status = 'rejeitado' AND c.rejeicoes >= $limiteRejeicoes) ORDER BY c.data_cadastro DESC LIMIT 100";
$resHistorico = mysqli_query($conexao, $sqlHistorico);

// Verificação defensiva caso as colunas de moderação ainda não tenham sido criadas no banco
if (!$resPendentes || !$resCorrecao || !$resHistorico) {
    exit("O banco de dados precisa ser atualizado. Abra o arquivo atualizar-banco.php no navegador uma vez e tente de novo.");
}

// Contadores exibidos nos botões das abas
$qtdPendentes = mysqli_num_rows($resPendentes);
$qtdCorrecao = mysqli_num_rows($resCorrecao);
$qtdHistorico = mysqli_num_rows($resHistorico);

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel do Moderador - Caminhos da História</title>
    <!-- Fontes tipográficas Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700&family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Folha de estilos administrativa com cache busting dinâmico -->
    <link rel="stylesheet" href="css/admin.css?v=<?php echo time(); ?>">

    <style>
        /* Centralização dos formulários internos dos cards */
        .card-form h2 { text-align: center; }
        .card-form form { margin-left: auto; margin-right: auto; }

        .form-acoes {
            display: flex;
            justify-content: center;
            gap: 12px;
        }

        /* Botão secundário transparente para limpar campos */
        .btn-redefinir {
            background-color: transparent;
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-radius: 999px;
            padding: 11px 26px;
            font-family: 'Inter', sans-serif;
            font-weight: 700;
            font-size: 0.85rem;
            cursor: pointer;
        }

        .btn-redefinir:hover {
            background-color: rgba(255, 255, 255, 0.12);
        }

        /* Sistema de navegação por abas (Pendentes, Aguardando correção, Histórico) */
        .abas {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
            padding-bottom: 14px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }

        .aba {
            background-color: transparent;
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.25);
            border-radius: 999px;
            padding: 8px 18px;
            font-family: 'Inter', sans-serif;
            font-size: 0.82rem;
            font-weight: 600;
            cursor: pointer;
        }

        .aba:hover {
            border-color: #fff;
        }

        .aba.ativa {
            background-color: #C0392B;
            border-color: #C0392B;
        }

        /* Painéis das abas ocultos por padrão e exibidos apenas quando possuem a classe 'aberto' */
        .aba-painel {
            display: none;
        }

        .aba-painel.aberto {
            display: block;
        }

        /* Etiquetas visuais (Badges) de status: verde = aprovado, vermelho = rejeitado */
        .badge-status {
            display: inline-block;
            border-radius: 999px;
            padding: 3px 12px;
            font-size: 0.72rem;
            font-weight: 700;
            color: #fff;
        }
        .badge-aprovado  { background-color: #2e9e5b; }
        .badge-rejeitado { background-color: #C0392B; }

        /* Destaque visual para o motivo da rejeição e avisos de reenvio */
        .caixa-motivo {
            background-color: rgba(192, 57, 43, 0.18);
            border: 1px solid #C0392B;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 0.85rem;
            line-height: 1.6;
            margin: 10px 0;
        }

        .caixa-aviso {
            background-color: rgba(224, 168, 62, 0.15);
            border: 1px solid #e0a83e;
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 0.8rem;
            margin-bottom: 10px;
        }

        .btn-vermelho {
            background-color: #C0392B;
            color: #fff;
            border: none;
            border-radius: 999px;
            padding: 7px 16px;
            font-family: 'Inter', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-vermelho:hover {
            background-color: #a93226;
        }

        /* ---------- Modais de confirmação e feedback ---------- */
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

        /* Uso de variáveis CSS (--cor e --txt) para tematizar facilmente os modais (verde, vermelho, aviso) */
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

        .modal-adm-box.verde    { --cor: #2e9e5b; --txt: #6fcf97; }
        .modal-adm-box.vermelho { --cor: #C0392B; --txt: #ff8a7a; }
        .modal-adm-box.aviso    { --cor: #e0a83e; --txt: #f2c94c; }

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
            color: var(--txt);
            font-size: 0.9rem;
            line-height: 1.6;
            margin: 0 0 14px 0;
        }

        .modal-adm-box textarea {
            width: 100%;
            background-color: #0d1e3d;
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            padding: 12px 14px;
            color: #fff;
            font-family: 'Inter', sans-serif;
            font-size: 0.88rem;
            resize: vertical;
            margin-bottom: 16px;
        }

        .modal-adm-acoes {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 8px;
        }

        .btn-modal {
            display: inline-block;
            border: none;
            border-radius: 999px;
            padding: 11px 32px;
            font-family: 'Inter', sans-serif;
            font-weight: 700;
            font-size: 0.9rem;
            text-decoration: none;
            cursor: pointer;
            color: #fff;
            background-color: var(--cor);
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

        .modal-adm-box.aviso p {
            color: rgba(255, 255, 255, 0.88);
        }
    </style>
</head>
<body class="admin-page" style="background-image: linear-gradient(135deg, rgba(13,30,61,0.88) 0%, rgba(13,30,61,0.72) 50%, rgba(13,30,61,0.85) 100%), url('css/fundo.png'); background-size: cover; background-position: center; background-attachment: fixed;">

    <!-- Cabeçalho do painel com navegação rápida para o mapa, gestão de locais e saída -->
    <header class="admin-header">
        <div>
            <h1>Painel do Moderador</h1>
            <span class="admin-sub">Caminhos da História — Uruguaiana</span>
        </div>
        <nav class="admin-nav">
            <a href="inicial.php">Ver mapa</a>
            <a href="admin-locais.php">Locais</a>
            <a href="logout.php" class="admin-nav-sair">Sair</a>
        </nav>
    </header>

    <main class="admin-main">

        <!-- Card 1: Formulário para o próprio moderador registrar um causo oficial -->
        <section class="admin-card card-form">
            <h2>Cadastrar novo causo</h2>

            <!-- Atributos data-* alimentam o modal genérico de confirmação antes da submissão -->
            <form method="POST" class="confirmar"
                data-titulo="Cadastrar causo?" data-texto="Deseja cadastrar este causo? Ele já será publicado como aprovado." data-botao="Sim, cadastrar" data-cor="ok">
                <input type="hidden" name="acao" value="salvar_causo">

                <select name="local_id" required>
                    <option value="">Selecione o local...</option>
                    <?php while ($local = mysqli_fetch_assoc($resLocais)): ?>
                        <option value="<?php echo $local['id']; ?>"><?php echo htmlspecialchars($local['nome']); ?></option>
                    <?php endwhile; ?>
                </select>

                <input type="text" name="titulo" placeholder="Título do causo" required>

                <textarea name="texto" placeholder="Conte a história..." rows="5" required></textarea>

                <div class="form-acoes">
                    <button type="reset" class="btn-redefinir">Redefinir</button>
                    <button type="submit">Cadastrar causo</button>
                </div>
            </form>
        </section>

        <!-- Card 2: Fila de curadoria dividida em 3 abas -->
        <section class="admin-card">
            <h2>Causos</h2>

            <div class="abas">
                <button type="button" class="aba ativa" data-alvo="aba-pendentes">Pendentes (<?php echo $qtdPendentes; ?>)</button>
                <button type="button" class="aba" data-alvo="aba-correcao">Aguardando correção (<?php echo $qtdCorrecao; ?>)</button>
                <button type="button" class="aba" data-alvo="aba-historico">Histórico (<?php echo $qtdHistorico; ?>)</button>
            </div>

            <!-- Aba 1: Pendentes de aprovação -->
            <div class="aba-painel aberto" id="aba-pendentes">
                <?php if ($qtdPendentes === 0): ?>
                    <p class="admin-vazio">Nenhum causo pendente no momento.</p>
                <?php endif; ?>

                <?php while ($causo = mysqli_fetch_assoc($resPendentes)): ?>
                    <div class="causo-item">
                        <div class="causo-item-topo">
                            <strong><?php echo htmlspecialchars($causo['titulo']); ?></strong>
                            <span class="causo-local"><?php echo htmlspecialchars($causo['local_nome']); ?></span>
                        </div>

                        <!-- Alerta visual caso o causo seja um reenvio corrigido após rejeição anterior -->
                        <?php if ($causo['rejeicoes'] > 0): ?>
                            <div class="caixa-aviso">
                                Causo reenviado após correção (já rejeitado <?php echo $causo['rejeicoes']; ?> de <?php echo $limiteRejeicoes; ?> vezes).<br>
                                <b>Motivo anterior:</b> <?php echo htmlspecialchars($causo['motivo_rejeicao']); ?>
                            </div>
                        <?php endif; ?>

                        <p><?php echo nl2br(htmlspecialchars($causo['texto'])); ?></p>
                        <div class="causo-meta">
                            Enviado por <?php echo htmlspecialchars($causo['autor']); ?> em <?php echo date('d/m/Y', strtotime($causo['data_cadastro'])); ?>
                        </div>
                        <div class="causo-acoes">
                            <a href="admin-causos.php?aprovar=<?php echo $causo['id']; ?>" class="btn-aprovar">Aprovar</a>
                            <!-- Botão que abre o modal exigindo justificativa escrita da rejeição -->
                            <button type="button" class="btn-vermelho btn-abrir-rejeitar"
                                    data-id="<?php echo $causo['id']; ?>"
                                    data-titulo="<?php echo htmlspecialchars($causo['titulo']); ?>">Rejeitar</button>
                            <a href="admin-causos.php?excluir=<?php echo $causo['id']; ?>" class="btn-rejeitar confirmar"
                               data-titulo="Excluir causo?" data-texto="Deseja excluir o causo &quot;<?php echo htmlspecialchars($causo['titulo']); ?>&quot;? Essa ação não pode ser desfeita." data-botao="Sim, excluir" data-cor="perigo">Excluir</a>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

            <!-- Aba 2: Rejeitados que o usuário vai corrigir e reenviar -->
            <div class="aba-painel" id="aba-correcao">
                <?php if ($qtdCorrecao === 0): ?>
                    <p class="admin-vazio">Nenhum causo aguardando correção do usuário.</p>
                <?php endif; ?>

                <?php while ($causo = mysqli_fetch_assoc($resCorrecao)): ?>
                    <div class="causo-item">
                        <div class="causo-item-topo">
                            <strong><?php echo htmlspecialchars($causo['titulo']); ?></strong>
                            <span class="causo-local"><?php echo htmlspecialchars($causo['local_nome']); ?></span>
                        </div>
                        <p>
                            <span class="badge-status badge-rejeitado">Rejeitado</span>
                            &nbsp;aguardando correção de <?php echo htmlspecialchars($causo['autor']); ?>
                        </p>
                        <div class="caixa-motivo">
                            <b>Motivo da rejeição:</b><br>
                            <?php if ($causo['motivo_rejeicao'] == ""): ?>
                                Não informado.
                            <?php else: ?>
                                <?php echo nl2br(htmlspecialchars($causo['motivo_rejeicao'])); ?>
                            <?php endif; ?>
                            <br><br>
                            Rejeição <?php echo $causo['rejeicoes']; ?> de <?php echo $limiteRejeicoes; ?>.
                        </div>
                        <div class="causo-acoes">
                            <a href="admin-causos.php?excluir=<?php echo $causo['id']; ?>" class="btn-rejeitar confirmar"
                               data-titulo="Excluir causo?" data-texto="Deseja excluir o causo &quot;<?php echo htmlspecialchars($causo['titulo']); ?>&quot;? Essa ação não pode ser desfeita." data-botao="Sim, excluir" data-cor="perigo">Excluir</a>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

            <!-- Aba 3: Histórico consolidado -->
            <div class="aba-painel" id="aba-historico">
                <?php if ($qtdHistorico === 0): ?>
                    <p class="admin-vazio">Nenhum causo no histórico ainda.</p>
                <?php else: ?>
                <table class="admin-table">
                    <tr>
                        <th>Título</th>
                        <th>Local</th>
                        <th>Autor</th>
                        <th>Status</th>
                        <th>Motivo</th>
                        <th>Ação</th>
                    </tr>
                    <?php while ($causo = mysqli_fetch_assoc($resHistorico)): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($causo['titulo']); ?></td>
                        <td><?php echo htmlspecialchars($causo['local_nome']); ?></td>
                        <td><?php echo htmlspecialchars($causo['autor']); ?></td>
                        <td>
                            <?php if ($causo['status'] === 'aprovado'): ?>
                                <span class="badge-status badge-aprovado">Aprovado</span>
                            <?php else: ?>
                                <span class="badge-status badge-rejeitado">Rejeitado</span>
                                <br><small>usuário banido</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($causo['status'] == 'rejeitado'): ?>
                                <?php echo nl2br(htmlspecialchars($causo['motivo_rejeicao'])); ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td><a href="admin-causos.php?excluir=<?php echo $causo['id']; ?>" class="confirmar"
                               data-titulo="Excluir causo?" data-texto="Deseja excluir o causo &quot;<?php echo htmlspecialchars($causo['titulo']); ?>&quot;? Essa ação não pode ser desfeita." data-botao="Sim, excluir" data-cor="perigo">Excluir</a></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
                <?php endif; ?>
            </div>
        </section>

    </main>

    <!-- Modal: rejeitar causo (motivo obrigatório) -->
    <div class="modal-adm-overlay" id="modalRejeitar">
        <div class="modal-adm-box vermelho">
            <div class="modal-adm-icone">&#10005;</div>
            <h3>Rejeitar causo</h3>
            <p id="textoRejeitar"></p>
            <form method="POST">
                <input type="hidden" name="acao" value="rejeitar">
                <input type="hidden" name="id" id="rejeitarId">
                <textarea name="motivo" id="motivoRejeicao" rows="4" placeholder="Explique ao usuário por que o causo foi rejeitado..." required></textarea>
                <div class="modal-adm-acoes">
                    <button type="button" class="btn-modal cancelar" id="btnCancelarRejeitar">Cancelar</button>
                    <button type="submit" class="btn-modal">Rejeitar causo</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modais de resultado exibidos condicionalmente após redirecionamento PRG -->
    <?php if ($cadastrado): ?>
    <div class="modal-adm-overlay aberto" id="modalResultado">
        <div class="modal-adm-box verde">
            <div class="modal-adm-icone">&#10003;</div>
            <h3>Causo cadastrado!</h3>
            <p>O causo foi cadastrado e já está aprovado.</p>
            <div class="modal-adm-acoes"><button type="button" class="btn-modal" id="btnOkResultado">OK</button></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($aprovado): ?>
    <div class="modal-adm-overlay aberto" id="modalResultado">
        <div class="modal-adm-box verde">
            <div class="modal-adm-icone">&#10003;</div>
            <h3>Causo aprovado!</h3>
            <p>O causo foi aprovado e já aparece no mapa.</p>
            <div class="modal-adm-acoes"><button type="button" class="btn-modal" id="btnOkResultado">OK</button></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($rejeitado): ?>
    <div class="modal-adm-overlay aberto" id="modalResultado">
        <div class="modal-adm-box vermelho">
            <div class="modal-adm-icone">&#10005;</div>
            <h3>Causo rejeitado!</h3>
            <p>
                <?php if ($emailOk): ?>
                    O usuário foi avisado por e-mail e poderá corrigir e reenviar o causo.
                <?php else: ?>
                    O causo foi rejeitado, mas não foi possível enviar o e-mail ao usuário.<br>
                    <b>Erro real:</b> <?php echo htmlspecialchars($_SESSION['erro_email'] ?? 'Nenhum'); ?>
                <?php endif; ?>
            </p>
            <?php if ($usuarioBanido): ?>
                <p><b>O usuário atingiu <?php echo $limiteRejeicoes; ?> rejeições neste causo e foi banido.</b></p>
            <?php endif; ?>
            <div class="modal-adm-acoes"><button type="button" class="btn-modal" id="btnOkResultado">OK</button></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($erroMotivo): ?>
    <div class="modal-adm-overlay aberto" id="modalResultado">
        <div class="modal-adm-box aviso">
            <div class="modal-adm-icone">!</div>
            <h3>Informe o motivo</h3>
            <p>Para rejeitar um causo é preciso escrever o motivo da rejeição.</p>
            <div class="modal-adm-acoes"><button type="button" class="btn-modal" id="btnOkResultado">OK</button></div>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // ---------- Alternância entre as abas sem recarregar a página ----------
        document.querySelectorAll('.aba').forEach(function (aba) {
            aba.addEventListener('click', function () {
                document.querySelectorAll('.aba').forEach(function (a) { a.classList.remove('ativa'); });
                document.querySelectorAll('.aba-painel').forEach(function (p) { p.classList.remove('aberto'); });
                aba.classList.add('ativa');
                document.getElementById(aba.dataset.alvo).classList.add('aberto');
            });
        });

        // ---------- Controle do Modal de Rejeição ----------
        var modalRejeitar = document.getElementById('modalRejeitar');

        document.querySelectorAll('.btn-abrir-rejeitar').forEach(function (btn) {
            btn.addEventListener('click', function () {
                // Injeta dinamicamente o ID e o título do causo clicado no formulário do modal
                document.getElementById('rejeitarId').value = btn.dataset.id;
                document.getElementById('textoRejeitar').textContent = 'Causo: "' + btn.dataset.titulo + '". O usuário receberá este motivo por e-mail.';
                document.getElementById('motivoRejeicao').value = '';
                modalRejeitar.classList.add('aberto');
                document.getElementById('motivoRejeicao').focus();
            });
        });

        function fecharRejeitar() {
            modalRejeitar.classList.remove('aberto');
        }

        document.getElementById('btnCancelarRejeitar').addEventListener('click', fecharRejeitar);

        // Fecha o modal ao clicar fora da caixa (no fundo escuro)
        modalRejeitar.addEventListener('click', function (e) {
            if (e.target === modalRejeitar) fecharRejeitar();
        });

        // Fecha o modal ao pressionar a tecla ESC
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') fecharRejeitar();
        });

        // ---------- Fechamento do modal de resultado e limpeza da URL ----------
        var btnOk = document.getElementById('btnOkResultado');
        if (btnOk) {
            btnOk.addEventListener('click', function () {
                document.getElementById('modalResultado').classList.remove('aberto');
                // history.replaceState limpa os parâmetros ?aprovado=1/?rejeitado=1 da barra de endereços sem recarregar
                history.replaceState(null, '', 'admin-causos.php');
            });
        }
    </script>

    <!-- Modal genérico de confirmação antes de cadastrar ou excluir -->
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
        // ---------- Interceptação de ações críticas (cadastrar / excluir) ----------
        var modalConfirma = document.getElementById('modalConfirma');
        var formPendente = null;
        var linkPendente = "";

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

        // Intercepta o envio de formulários com classe 'confirmar'
        document.querySelectorAll('form.confirmar').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                formPendente = form;
                linkPendente = "";
                abrirConfirma(form);
            });
        });

        // Intercepta cliques em links de exclusão com classe 'confirmar'
        document.querySelectorAll('a.confirmar').forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                linkPendente = link.href;
                formPendente = null;
                abrirConfirma(link);
            });
        });

        // Executa a ação armazenada somente após o clique explícito em "Confirmar"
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