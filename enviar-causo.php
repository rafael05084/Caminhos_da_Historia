<?php
// Inicia a sessão para identificar o usuário colaborador
session_start();
// Importa conexão com MySQL e parâmetros globais ($limiteRejeicoes)
require "conecta.php";
require "config.php";

// Controle de Acesso: visitantes não autenticados são redirecionados para o login
if (!isset($_SESSION['usuario'])) {
    header("Location:login.php");
    exit;
}

$usuario_id = $_SESSION['id'];

// Verificação em tempo real no banco: impede que um usuário banido continue enviando causos
$res = mysqli_query($conexao, "SELECT banido FROM usuarios WHERE id = $usuario_id");

// Checagem defensiva da estrutura do banco de dados
if (!$res) {
    exit("O banco de dados precisa ser atualizado. Abra o arquivo atualizar-banco.php no navegador uma vez e tente de novo.");
}

// Caso o usuário tenha sido excluído do banco enquanto navegava
if (mysqli_num_rows($res) == 0) {
    session_destroy();
    header("Location:login.php");
    exit;
}

$dados = mysqli_fetch_assoc($res);
// Se estiver banido, derruba a sessão imediatamente e exibe a justificativa na tela de login
if ($dados['banido'] == 1) {
    session_destroy();
    header("Location:login.php?banido=1");
    exit;
}

$mensagem = "";

// Flags booleanas recuperadas via URL (padrão PRG) para exibir o modal de sucesso
$enviado = false;
$reenvio = false;
if (isset($_GET['enviado'])) {
    $enviado = true;
}
if (isset($_GET['reenvio'])) {
    $reenvio = true;
}

// ---------- Reenvio: o usuário está corrigindo um causo que foi rejeitado ----------
// Captura o ID do causo tanto via GET (vindo do link no e-mail) quanto via POST (ao submeter o formulário)
$reenviarId = 0;
if (isset($_GET['reenviar'])) {
    $reenviarId = (int) $_GET['reenviar'];
}
if (isset($_POST['reenviar_id'])) {
    $reenviarId = (int) $_POST['reenviar_id'];
}

$reenviando = false;
if ($reenviarId > 0) {
    // Segurança (prevenção de IDOR) e Regra de Negócio:
    // Garante que o causo pertence ao usuário logado, está com status 'rejeitado' e ainda não atingiu o teto de rejeições
    $sql = "SELECT * FROM causos
            WHERE id = $reenviarId AND usuario_id = $usuario_id AND status = 'rejeitado' AND rejeicoes < $limiteRejeicoes";
    $res = mysqli_query($conexao, $sql);

    if (mysqli_num_rows($res) == 0) {
        header("Location:inicial.php");
        exit;
    }

    $causoReenvio = mysqli_fetch_assoc($res);
    $reenviando = true;
}

// Carrega a lista de pontos históricos em ordem alfabética para popular o <select>
$sqlLocais = "SELECT id, nome FROM locais ORDER BY nome ASC";
$resLocais = mysqli_query($conexao, $sqlLocais);

// Processa o envio do formulário (novo causo ou correção de causo rejeitado)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $local_id = (int) $_POST['local_id'];
    $titulo = mysqli_real_escape_string($conexao, $_POST['titulo']);
    $texto = mysqli_real_escape_string($conexao, $_POST['texto']);

    if ($reenviando) {
        // Atualiza o mesmo registro mantendo o histórico de rejeições e devolve o status para 'pendente'
        $sql = "UPDATE causos SET
                    local_id = $local_id,
                    titulo = '$titulo',
                    texto = '$texto',
                    status = 'pendente'
                WHERE id = $reenviarId AND usuario_id = $usuario_id";
        $destino = "enviar-causo.php?enviado=1&reenvio=1";
    } else {
        // Novo causo enviado por cidadão nasce obrigatoriamente como 'pendente' (aguardando curadoria)
        $sql = "INSERT INTO causos (local_id, usuario_id, titulo, texto, status)
                VALUES ($local_id, $usuario_id, '$titulo', '$texto', 'pendente')";
        $destino = "enviar-causo.php?enviado=1";
    }

    $resultado = mysqli_query($conexao, $sql);

    if ($resultado) {
        // Padrão PRG: redireciona para evitar envio duplicado caso o usuário atualize a página
        header("Location:" . $destino);
        exit;
    } else {
        $mensagem = "Não foi possível enviar o causo: " . mysqli_error($conexao);
    }
}

// Variáveis que controlam os valores iniciais dos campos do formulário
$valLocal = 0;
$valTitulo = "";
$valTexto = "";

// Pré-seleciona o local automaticamente caso o usuário tenha clicado em "+ Contar um causo sobre este local" no modal do mapa
if (isset($_GET['local_id'])) {
    $valLocal = (int) $_GET['local_id'];
}

// Preenche o formulário com os dados originais caso esteja em modo de correção/reenvio
if ($reenviando) {
    $valLocal = $causoReenvio['local_id'];
    $valTitulo = $causoReenvio['titulo'];
    $valTexto = $causoReenvio['texto'];
}

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enviar um causo - Caminhos da História</title>
    <!-- Fontes Google para manter a identidade visual editorial -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;1,500&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

    <!-- Folha de estilos principal com cache busting -->
    <link rel="stylesheet" href="css/style.css?v=<?php echo time(); ?>">

    <style>
        /* Rótulo explicativo acima do campo de seleção de local */
        .campo-label {
            color: #fff;
            font-family: 'Inter', sans-serif;
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: -8px;
        }

        /* Estilo do botão secundário "Redefinir" */
        .auth-actions .btn-limpar {
            background-color: transparent;
            color: #fff;
            border: 1px solid #fff;
        }

        .auth-actions .btn-limpar:hover {
            background-color: rgba(255, 255, 255, 0.15);
        }

        /* Overlay e caixa do modal de confirmação de envio */
        body.auth-page .modal-causo-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(0, 0, 0, 0.65);
        }

        .modal-causo-box {
            background-color: #132447;
            border-top: 5px solid #2e9e5b;
            border-radius: 14px;
            padding: 32px 36px;
            max-width: 420px;
            width: 100%;
            text-align: center;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.5);
        }

        .modal-causo-icone {
            width: 56px;
            height: 56px;
            margin: 0 auto 14px;
            border-radius: 50%;
            background-color: #2e9e5b;
            color: #fff;
            font-size: 1.8rem;
            line-height: 56px;
        }

        .modal-causo-box h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem;
            color: #6fcf97;
            margin-bottom: 10px;
        }

        .modal-causo-box .msg-sucesso {
            color: #6fcf97;
            font-family: 'Inter', sans-serif;
            font-size: 0.9rem;
            line-height: 1.6;
            margin-bottom: 22px;
        }

        .modal-causo-box button {
            background-color: #2e9e5b;
            color: #fff;
            border: none;
            border-radius: 999px;
            padding: 11px 40px;
            font-family: 'Inter', sans-serif;
            font-weight: 700;
            font-size: 0.9rem;
            cursor: pointer;
        }

        .modal-causo-box button:hover {
            background-color: #278a4e;
        }
    </style>
</head>
<body class="auth-page" style="background-image: url('css/fundo.png');">

    <!-- Coluna lateral institucional explicando o fluxo de aprovação da comunidade -->
    <div class="auth-hero-text">
        <?php if ($reenviando): ?>
            <h2>Corrija o seu causo</h2>
        <?php else: ?>
            <h2>Conte o seu causo</h2>
        <?php endif; ?>
        <p class="subtitle">memórias da nossa gente</p>
        <p>Compartilhe uma história, lembrança ou memória ligada a um local histórico de Uruguaiana. Seu causo passa por aprovação de um moderador antes de aparecer no mapa.</p>

        <a href="inicial.php" class="auth-back"><button type="button">&larr; Voltar ao mapa</button></a>
    </div>

    <!-- Cartão principal do formulário de submissão -->
    <div class="auth-card">
        <form method="POST">
            <?php if ($reenviando): ?>
                <h1>Corrigir causo</h1>
            <?php else: ?>
                <h1>Enviar causo</h1>
            <?php endif; ?>

            <!-- Se estiver corrigindo um causo rejeitado, exibe o parecer do moderador e o contador de tentativas -->
            <?php if ($reenviando): ?>
                <input type="hidden" name="reenviar_id" value="<?php echo $reenviarId; ?>">
                <p class="admin-msg">
                    <b>Motivo da rejeição:</b><br>
                    <?php if ($causoReenvio['motivo_rejeicao'] == ""): ?>
                        Não informado.
                    <?php else: ?>
                        <?php echo nl2br(htmlspecialchars($causoReenvio['motivo_rejeicao'])); ?>
                    <?php endif; ?>
                    <br><br>
                    Rejeição <?php echo $causoReenvio['rejeicoes']; ?> de <?php echo $limiteRejeicoes; ?>.
                    Se for rejeitado até a <?php echo $limiteRejeicoes; ?>ª vez, sua conta será banida.
                </p>
            <?php endif; ?>

            <!-- Exibe mensagem de erro caso ocorra falha no banco -->
            <?php if ($mensagem): ?>
                <p class="admin-msg"><?php echo htmlspecialchars($mensagem); ?></p>
            <?php endif; ?>

            <label for="local_id" class="campo-label">Nome do local do causo</label>
            <select name="local_id" id="local_id" required>
                <option value="">Selecione o local...</option>
                <?php while ($local = mysqli_fetch_assoc($resLocais)): ?>
                    <option value="<?php echo $local['id']; ?>" <?php if ($valLocal == $local['id']) { echo 'selected'; } ?>>
                        <?php echo htmlspecialchars($local['nome']); ?>
                    </option>
                <?php endwhile; ?>
            </select>

            <input type="text" name="titulo" placeholder="Título do causo" value="<?php echo htmlspecialchars($valTitulo); ?>" required>
            <textarea name="texto" placeholder="Conte a sua história..." rows="6" required><?php echo htmlspecialchars($valTexto); ?></textarea>

            <div class="auth-actions">
                <button type="reset" class="btn-limpar">Redefinir</button>
                <?php if ($reenviando): ?>
                    <button type="submit">Reenviar causo</button>
                <?php else: ?>
                    <button type="submit">Enviar causo</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Modal de feedback exibido após o redirecionamento PRG (?enviado=1) -->
    <?php if ($enviado): ?>
    <div class="modal-causo-overlay" id="modalCauso">
        <div class="modal-causo-box">
            <div class="modal-causo-icone">&#10003;</div>
            <?php if ($reenvio): ?>
                <h3>Causo reenviado!</h3>
                <p class="msg-sucesso">Seu causo corrigido foi reenviado e voltou para a análise do moderador.</p>
            <?php else: ?>
                <h3>Causo enviado!</h3>
                <p class="msg-sucesso">Seu causo foi cadastrado com sucesso! Ele ficará visível no mapa assim que um moderador aprovar.</p>
            <?php endif; ?>
            <button type="button" id="btnOkCauso">OK</button>
        </div>
    </div>

    <script>
        // Fecha o modal de sucesso e limpa os parâmetros da URL para evitar reexibição no F5
        document.getElementById('btnOkCauso').addEventListener('click', function () {
            document.getElementById('modalCauso').style.display = 'none';
            history.replaceState(null, '', 'enviar-causo.php');
        });
    </script>
    <?php endif; ?>

</body>
</html>