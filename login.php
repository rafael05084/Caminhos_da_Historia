<?php
// Inicia ou retoma a sessão no servidor para poder gravar os dados do usuário autenticado na superglobal $_SESSION
session_start();
// Inclui o arquivo de conexão com o banco de dados MySQL (obriga a existência do arquivo com 'require')
require "conecta.php";

// Inicializa a variável de feedback visual de erro como vazia
$erro = "";
// Define a mensagem padrão da regra de negócio disciplinar do sistema
$msgBanido = "Sua conta foi banida do sistema por ter um causo rejeitado 3 vezes.";

// Verifica se o usuário foi redirecionado para cá (ex: vindo de inicial.php) por ter sido banido durante a navegação
if (isset($_GET['banido'])) {
    $erro = $msgBanido;
}

// Garante que o bloco de processamento só seja executado quando o formulário for submetido via método HTTP POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Captura os dados enviados pelos inputs do formulário
    $usuario = $_POST['usuario'];
    $senha = $_POST['senha'];

    // Monta a consulta SQL buscando o registro correspondente ao e-mail informado
    $sql = "SELECT * FROM usuarios WHERE usuario= '$usuario'";
    $res = mysqli_query($conexao, $sql);

    // Verifica se o banco retornou algum registro (ou seja, se o e-mail existe na base)
    if(mysqli_num_rows($res)>0){ 
        $dados = mysqli_fetch_assoc($res);  // Converte a linha retornada do banco em um array associativo ($dados['coluna'])
    } else {
        // Se o e-mail não existe, redireciona com mensagem genérica (boa prática de segurança: não revela se o erro foi no e-mail ou na senha)
        header("Location:index.php?msg=Usuário ou senha incorretos.");
        exit;
    }

    // Verifica a senha criptografada usando password_verify() e checa simultaneamente se o usuário está banido
    if (password_verify($senha, $dados['senha']) && $dados['banido'] == 1) {

        // Bloqueia o login: não cria variáveis de sessão e exibe o motivo do banimento na tela
        $erro = $msgBanido;

    } elseif (password_verify($senha, $dados['senha'])) {

        // Autenticação bem-sucedida: armazena os identificadores essenciais na sessão do servidor
        $_SESSION['id'] = $dados['id'];
        $_SESSION['usuario'] = $dados['usuario'];
        $_SESSION['nivel'] = $dados['nivel'];

        // Controle de Acesso Baseado em Papéis (RBAC): direciona cada perfil para sua interface específica
        switch ($dados['nivel']) {
            case 'administrador':
                header("Location:admin.php");        // Painel geral e cadastro de moderadores
                break;
            case 'moderador':
                header("Location:admin-causos.php"); // Fila de curadoria e aprovação de causos
                break;
            case 'comum':
                header("Location:inicial.php");      // Mapa interativo e envio de causos
                break;
        }
        exit; // Encerra imediatamente o script após o cabeçalho Location para evitar execução residual

    } else {
        // Senha incorreta: retorna a mesma mensagem genérica para evitar enumeração de usuários
        header("Location:index.php?msg=Usuário ou senha incorretos.");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Login</title>
    <!-- Fontes Google para manter a identidade visual histórica e editorial do projeto -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;1,500&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <!-- Uso de Query String '?v=6' (Cache Busting) para forçar o navegador a baixar a versão atualizada do CSS -->
    <link rel="stylesheet" href="css/style.css?v=6">
</head>
<body class="auth-page">

    <!-- Coluna lateral institucional reforçando o propósito comunitário do sistema -->
    <div class="auth-hero-text">
        <h2>A memória de Uruguaiana</h2>
        <p class="subtitle">ao alcance de todos</p>
        <p>Explore monumentos, espaços históricos e locais que tiveram a sua história construída ao decorrer das gerações e ajude a reconstruir a história e memória local.</p>

        <a href="index.html" class="auth-back"><button type="button">&larr; Início</button></a>
    </div>

    <!-- Cartão principal do formulário de autenticação -->
    <div class="auth-card">
        <!-- method="POST" usado em vez de GET para não expor e-mail e senha na URL nem no histórico do navegador -->
        <form method="POST">
            <h1>Faça seu login</h1>

            <!-- Exibe alerta caso exista mensagem de erro/banimento. htmlspecialchars() previne ataques XSS -->
            <?php if ($erro): ?>
                <p class="admin-msg"><?php echo htmlspecialchars($erro); ?></p>
            <?php endif; ?>

            <!-- Validação nativa HTML5 (type="email" e required) para feedback imediato antes de enviar ao servidor -->
            <input type="email" name="usuario" placeholder="E-mail" required>
            <br><br>
            <input type="password" name="senha" placeholder="Senha" required>
            <br><br>

            <div class="auth-actions">
                <button type="submit">Entrar</button>
                <a href="cadastro.php"><button type="button">Criar conta</button></a>
            </div>
        </form>
    </div>

</body>
</html>