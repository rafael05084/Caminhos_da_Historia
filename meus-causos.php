<?php
session_start();
require "conecta.php";
require "config.php";

if (!isset($_SESSION['usuario'])) {
    header("Location:login.php");
    exit;
}

$usuario_id = $_SESSION['id'];

// usuário banido não acessa mais o sistema
$res = mysqli_query($conexao, "SELECT banido FROM usuarios WHERE id = $usuario_id");
$dados = mysqli_fetch_assoc($res);
if ($dados['banido'] == 1) {
    session_destroy();
    header("Location:login.php?banido=1");
    exit;
}

// causos que este usuário enviou
$sql = "SELECT c.*, l.nome AS local_nome
        FROM causos c
        JOIN locais l ON l.id = c.local_id
        WHERE c.usuario_id = $usuario_id
        ORDER BY c.data_cadastro DESC";
$res = mysqli_query($conexao, $sql);

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meus causos - Caminhos da História</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700&family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/admin.css?v=<?php echo time(); ?>">

    <style>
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
        .badge-pendente  { background-color: #b8860b; }

        .caixa-motivo {
            background-color: rgba(192, 57, 43, 0.18);
            border: 1px solid #C0392B;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 0.85rem;
            line-height: 1.6;
            margin: 10px 0 12px 0;
        }

        .btn-reenviar {
            display: inline-block;
            background-color: #2e9e5b;
            color: #fff;
            text-decoration: none;
            border-radius: 999px;
            padding: 8px 18px;
            font-size: 0.8rem;
            font-weight: 700;
        }

        .btn-reenviar:hover {
            background-color: #278a4e;
        }
    </style>
</head>
<body class="admin-page" style="background-image: linear-gradient(135deg, rgba(13,30,61,0.88) 0%, rgba(13,30,61,0.72) 50%, rgba(13,30,61,0.85) 100%), url('css/fundo.png'); background-size: cover; background-position: center; background-attachment: fixed;">

    <header class="admin-header">
        <div>
            <h1>Meus causos</h1>
            <span class="admin-sub">Caminhos da História — Uruguaiana</span>
        </div>
        <nav class="admin-nav">
            <a href="inicial.php">Voltar ao mapa</a>
            <a href="enviar-causo.php">+ Enviar um causo</a>
            <a href="logout.php" class="admin-nav-sair">Sair</a>
        </nav>
    </header>

    <main class="admin-main">

        <section class="admin-card">
            <h2>Causos que você enviou</h2>

            <?php if (mysqli_num_rows($res) == 0): ?>
                <p class="admin-vazio">Você ainda não enviou nenhum causo.</p>
            <?php else: ?>
                <?php while ($causo = mysqli_fetch_assoc($res)): ?>
                    <div class="causo-item">
                        <div class="causo-item-topo">
                            <strong><?php echo htmlspecialchars($causo['titulo']); ?></strong>
                            <span class="causo-local"><?php echo htmlspecialchars($causo['local_nome']); ?></span>
                        </div>

                        <p>
                            <?php if ($causo['status'] == 'aprovado'): ?>
                                <span class="badge-status badge-aprovado">Aprovado</span>
                            <?php endif; ?>
                            <?php if ($causo['status'] == 'rejeitado'): ?>
                                <span class="badge-status badge-rejeitado">Rejeitado</span>
                            <?php endif; ?>
                            <?php if ($causo['status'] == 'pendente'): ?>
                                <span class="badge-status badge-pendente">Em análise</span>
                            <?php endif; ?>
                        </p>

                        <?php if ($causo['status'] == 'rejeitado'): ?>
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

                            <?php if ($causo['rejeicoes'] < $limiteRejeicoes): ?>
                                <a href="enviar-causo.php?reenviar=<?php echo $causo['id']; ?>" class="btn-reenviar">Corrigir e reenviar</a>
                            <?php else: ?>
                                <p class="admin-vazio">Limite de tentativas atingido.</p>
                            <?php endif; ?>
                        <?php endif; ?>

                        <div class="causo-meta">
                            Enviado em <?php echo date('d/m/Y', strtotime($causo['data_cadastro'])); ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </section>

    </main>

</body>
</html>
