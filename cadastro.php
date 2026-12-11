<?php
session_start();
require "conecta.php";

$mensagem = "";

// aviso que aparece depois de cadastrar (vem pela URL)
$cadastrado = false;
if (isset($_GET['cadastrado'])) {
    $cadastrado = true;
}

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $nome = mysqli_real_escape_string($conexao, $_POST['nome']);
    $usuario = mysqli_real_escape_string($conexao, $_POST['usuario']);
    $senha = password_hash($_POST['senha'], PASSWORD_DEFAULT);
    $sql = "INSERT INTO usuarios (nome, usuario, senha) VALUES ('$nome', '$usuario', '$senha')";
    $resultado = mysqli_query($conexao,$sql);

    if($resultado && mysqli_affected_rows($conexao)>0){
        // redireciona para não cadastrar de novo ao atualizar a página
        header("Location:cadastro.php?cadastrado=1");
        exit;
    } elseif (mysqli_errno($conexao) == 1062) {
        $mensagem = "Esse e-mail já está cadastrado.";
    } else {
        $mensagem = "Falha ao se cadastrar: " . mysqli_error($conexao);
    }
}

?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;1,500&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?php echo time(); ?>">

    <style>
        /* modal de cadastro realizado (centralizado na tela) */
        body.auth-page .modal-cadastro-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(0, 0, 0, 0.65);
        }

        .modal-cadastro-box {
            background-color: #132447;
            border-top: 5px solid #2e9e5b;
            border-radius: 14px;
            padding: 32px 36px;
            max-width: 420px;
            width: 100%;
            text-align: center;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.5);
        }

        .modal-cadastro-icone {
            width: 56px;
            height: 56px;
            margin: 0 auto 14px;
            border-radius: 50%;
            background-color: #2e9e5b;
            color: #fff;
            font-size: 1.8rem;
            line-height: 56px;
        }

        .modal-cadastro-box h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem;
            color: #6fcf97;
            margin-bottom: 10px;
        }

        .modal-cadastro-box p {
            color: #6fcf97;
            font-family: 'Inter', sans-serif;
            font-size: 0.9rem;
            line-height: 1.6;
            margin-bottom: 22px;
        }

        .modal-cadastro-box a {
            display: inline-block;
            background-color: #2e9e5b;
            color: #fff;
            text-decoration: none;
            border-radius: 999px;
            padding: 11px 36px;
            font-family: 'Inter', sans-serif;
            font-weight: 700;
            font-size: 0.9rem;
        }

        .modal-cadastro-box a:hover {
            background-color: #278a4e;
        }

        @media (max-width: 480px) {
            .modal-cadastro-box {
                padding: 24px 18px;
            }
        }
    </style>
</head>
<body class="auth-page">

    <div class="auth-hero-text">
        <h2>A memória de Uruguaiana</h2>
        <p class="subtitle">ao alcance de todos</p>
        <p>Explore monumentos, espaços históricos e locais que tiveram a sua história construída ao decorrer das gerações e ajude a reconstruir a história e memória local.</p>

        <a href="index.html" class="auth-back"><button type="button">&larr; Início</button></a>
    </div>

    <div class="auth-card">
        <form method="POST">
            <h1>Cadastre-se</h1>

            <?php if ($mensagem != ""): ?>
                <p class="admin-msg"><?php echo htmlspecialchars($mensagem); ?></p>
            <?php endif; ?>

            <input type="text" name="nome" placeholder="Nome completo" required>
            <br><br>
            <input type="email" name="usuario" placeholder="E-mail" required>
            <br><br>
            <input type="password" name="senha" placeholder="Senha" required>
            <br><br>
            <input type="password" name="confirmar_senha" placeholder="Confirmar senha" required>
            <br><br>

            <div class="auth-actions">
                <button type="submit">Cadastrar</button>
                <a href="login.php"><button type="button">Faça seu login</button></a>
            </div>
        </form>
    </div>

    <?php if ($cadastrado): ?>
    <div class="modal-cadastro-overlay">
        <div class="modal-cadastro-box">
            <div class="modal-cadastro-icone">&#10003;</div>
            <h3>Cadastro realizado!</h3>
            <p>Seu cadastro foi realizado com sucesso! Agora é só fazer o login.</p>
            <a href="login.php">Fazer login</a>
        </div>
    </div>
    <?php endif; ?>

</body>
</html>