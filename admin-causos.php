<?php
session_start();
require "conecta.php";
require "config.php";

// só administrador e moderador entram aqui
if (!isset($_SESSION['usuario']) || ($_SESSION['nivel'] !== 'administrador' && $_SESSION['nivel'] !== 'moderador')) {
    header("Location:login.php");
    exit;
}

// avisos que aparecem depois de uma ação (vêm pela URL)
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
    $local_id = (int) $_POST['local_id'];
    $titulo = mysqli_real_escape_string($conexao, $_POST['titulo']);
    $texto = mysqli_real_escape_string($conexao, $_POST['texto']);
    $usuario_id = $_SESSION['id'];

    $sql = "INSERT INTO causos (local_id, usuario_id, titulo, texto, status)
            VALUES ($local_id, $usuario_id, '$titulo', '$texto', 'aprovado')";
    mysqli_query($conexao, $sql);

    header("Location:admin-causos.php?cadastrado=1");
    exit;
}

// ---------- Rejeitar causo (precisa de motivo e avisa o usuário por e-mail) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['acao'] == 'rejeitar') {
    $id = (int) $_POST['id'];
    $motivoPuro = trim($_POST['motivo']);

    // o motivo é obrigatório
    if ($motivoPuro == "") {
        header("Location:admin-causos.php?erro=motivo");
        exit;
    }

    $motivo = mysqli_real_escape_string($conexao, $motivoPuro);

    // busca o causo junto com os dados do autor e do local
    $sql = "SELECT c.*, u.nome AS autor_nome, u.usuario AS autor_email, u.nivel AS autor_nivel, l.nome AS local_nome
            FROM causos c
            JOIN usuarios u ON u.id = c.usuario_id
            JOIN locais l ON l.id = c.local_id
            WHERE c.id = $id AND c.status = 'pendente'";
    $res = mysqli_query($conexao, $sql);

    if (mysqli_num_rows($res) == 0) {
        header("Location:admin-causos.php");
        exit;
    }

    $causoRej = mysqli_fetch_assoc($res);

    // conta mais uma rejeição e guarda o motivo
    $rejeicoes = $causoRej['rejeicoes'] + 1;
    $sql = "UPDATE causos
            SET status = 'rejeitado', motivo_rejeicao = '$motivo', rejeicoes = $rejeicoes
            WHERE id = $id";
    mysqli_query($conexao, $sql);

    // na 3ª rejeição do mesmo causo o usuário é banido (só usuário comum)
    $banir = false;
    if ($rejeicoes >= $limiteRejeicoes && $causoRej['autor_nivel'] == 'comum') {
        $banir = true;
        $idAutor = $causoRej['usuario_id'];
        mysqli_query($conexao, "UPDATE usuarios SET banido = 1 WHERE id = $idAutor");
    }

    // monta o e-mail para o usuário
    $para = $causoRej['autor_email'];
    $nome = htmlspecialchars($causoRej['autor_nome']);
    $tituloEmail = htmlspecialchars($causoRej['titulo']);
    $localEmail = htmlspecialchars($causoRej['local_nome']);
    $motivoEmail = nl2br(htmlspecialchars($motivoPuro));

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
        $mensagem = $mensagem . "<p>Você pode corrigir e reenviar o causo <a href='" . $urlSite . "/enviar-causo.php?reenviar=" . $id . "'>clicando aqui</a> (é preciso estar logado no sistema).</p>";
        $mensagem = $mensagem . "<p><b>Atenção:</b> esta foi a rejeição " . $rejeicoes . " de " . $limiteRejeicoes . ". Se o causo for rejeitado mais " . $restantes . " vez(es), sua conta será banida.</p>";
    }

    // envia (o arquivo enviar-email.php usa $para, $assunto e $mensagem)
    require "enviar-email.php";

    // volta para o painel com o aviso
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
$sqlLocais = "SELECT id, nome FROM locais ORDER BY nome ASC";
$resLocais = mysqli_query($conexao, $sqlLocais);

// ---------- Listas das abas ----------
$sqlBase = "SELECT c.*, l.nome AS local_nome, u.nome AS autor
            FROM causos c
            JOIN locais l ON l.id = c.local_id
            JOIN usuarios u ON u.id = c.usuario_id";

// aba 1: esperando decisão do moderador
$sqlPendentes = $sqlBase . " WHERE c.status = 'pendente' ORDER BY c.data_cadastro ASC";
$resPendentes = mysqli_query($conexao, $sqlPendentes);

// aba 2: rejeitados que o usuário ainda pode corrigir e reenviar
$sqlCorrecao = $sqlBase . " WHERE c.status = 'rejeitado' AND c.rejeicoes < $limiteRejeicoes ORDER BY c.data_cadastro DESC";
$resCorrecao = mysqli_query($conexao, $sqlCorrecao);

// aba 3: aprovados e rejeitados em definitivo (usuário banido)
$sqlHistorico = $sqlBase . " WHERE c.status = 'aprovado' OR (c.status = 'rejeitado' AND c.rejeicoes >= $limiteRejeicoes) ORDER BY c.data_cadastro DESC LIMIT 100";
$resHistorico = mysqli_query($conexao, $sqlHistorico);

// se alguma consulta falhou, as colunas novas ainda não existem no banco
if (!$resPendentes || !$resCorrecao || !$resHistorico) {
    exit("O banco de dados precisa ser atualizado. Abra o arquivo atualizar-banco.php no navegador uma vez e tente de novo.");
}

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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700&family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/admin.css?v=<?php echo time(); ?>">

    <style>
        /* formulário de cadastro centralizado */
        .card-form h2 { text-align: center; }
        .card-form form { margin-left: auto; margin-right: auto; }

        .form-acoes {
            display: flex;
            justify-content: center;
            gap: 12px;
        }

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

        /* abas */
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

        .aba-painel {
            display: none;
        }

        .aba-painel.aberto {
            display: block;
        }

        /* status: verde = aprovado, vermelho = rejeitado */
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

        /* ---------- Modais ---------- */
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

        <section class="admin-card card-form">
            <h2>Cadastrar novo causo</h2>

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

        <section class="admin-card">
            <h2>Causos</h2>

            <div class="abas">
                <button type="button" class="aba ativa" data-alvo="aba-pendentes">Pendentes (<?php echo $qtdPendentes; ?>)</button>
                <button type="button" class="aba" data-alvo="aba-correcao">Aguardando correção (<?php echo $qtdCorrecao; ?>)</button>
                <button type="button" class="aba" data-alvo="aba-historico">Histórico (<?php echo $qtdHistorico; ?>)</button>
            </div>

            <!-- Aba 1: pendentes de aprovação -->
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
                            <button type="button" class="btn-vermelho btn-abrir-rejeitar"
                                    data-id="<?php echo $causo['id']; ?>"
                                    data-titulo="<?php echo htmlspecialchars($causo['titulo']); ?>">Rejeitar</button>
                            <a href="admin-causos.php?excluir=<?php echo $causo['id']; ?>" class="btn-rejeitar confirmar"
                               data-titulo="Excluir causo?" data-texto="Deseja excluir o causo &quot;<?php echo htmlspecialchars($causo['titulo']); ?>&quot;? Essa ação não pode ser desfeita." data-botao="Sim, excluir" data-cor="perigo">Excluir</a>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

            <!-- Aba 2: rejeitados que o usuário vai corrigir e reenviar -->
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

            <!-- Aba 3: histórico -->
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
                        <td data-label="Título"><?php echo htmlspecialchars($causo['titulo']); ?></td>
                        <td data-label="Local"><?php echo htmlspecialchars($causo['local_nome']); ?></td>
                        <td data-label="Autor"><?php echo htmlspecialchars($causo['autor']); ?></td>
                        <td data-label="Status">
                            <?php if ($causo['status'] === 'aprovado'): ?>
                                <span class="badge-status badge-aprovado">Aprovado</span>
                            <?php else: ?>
                                <span class="badge-status badge-rejeitado">Rejeitado</span>
                                <br><small>usuário banido</small>
                            <?php endif; ?>
                        </td>
                        <td data-label="Motivo">
                            <?php if ($causo['status'] == 'rejeitado'): ?>
                                <?php echo nl2br(htmlspecialchars($causo['motivo_rejeicao'])); ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td data-label="Ação"><a href="admin-causos.php?excluir=<?php echo $causo['id']; ?>" class="confirmar"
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
                    O causo foi rejeitado, mas não foi possível enviar o e-mail ao usuário (confira a configuração de e-mail do servidor).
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
        // ---------- Abas ----------
        document.querySelectorAll('.aba').forEach(function (aba) {
            aba.addEventListener('click', function () {
                document.querySelectorAll('.aba').forEach(function (a) { a.classList.remove('ativa'); });
                document.querySelectorAll('.aba-painel').forEach(function (p) { p.classList.remove('aberto'); });
                aba.classList.add('ativa');
                document.getElementById(aba.dataset.alvo).classList.add('aberto');
            });
        });

        // ---------- Modal de rejeição ----------
        var modalRejeitar = document.getElementById('modalRejeitar');

        document.querySelectorAll('.btn-abrir-rejeitar').forEach(function (btn) {
            btn.addEventListener('click', function () {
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

        modalRejeitar.addEventListener('click', function (e) {
            if (e.target === modalRejeitar) fecharRejeitar();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') fecharRejeitar();
        });

        // ---------- Modal de resultado ----------
        var btnOk = document.getElementById('btnOkResultado');
        if (btnOk) {
            btnOk.addEventListener('click', function () {
                document.getElementById('modalResultado').classList.remove('aberto');
                history.replaceState(null, '', 'admin-causos.php');
            });
        }
    </script>

    <!-- Confirmação antes de cadastrar, editar ou excluir -->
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

        // formulários: só abre o aviso se os campos obrigatórios estiverem preenchidos
        document.querySelectorAll('form.confirmar').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                formPendente = form;
                linkPendente = "";
                abrirConfirma(form);
            });
        });

        // links (excluir)
        document.querySelectorAll('a.confirmar').forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                linkPendente = link.href;
                formPendente = null;
                abrirConfirma(link);
            });
        });

        // botão "Sim": faz a ação que ficou esperando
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