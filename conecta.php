<?php
// Parâmetros de configuração do servidor de banco de dados local (ambiente XAMPP/WAMP/Laragon)
$bdServidor = 'localhost'; 
$bdUsuario = 'root'; 
$bdSenha = ''; // Senha padrão vazia em ambientes locais de desenvolvimento
$bdBanco = 'loginSimples3'; // Nome do schema/banco de dados do projeto

// Desativa o lançamento automático de exceções fatais (Fatal Errors) do mysqli no PHP 8.1+.
// Isso permite que o próprio código trate erros de forma controlada (como o erro 1062 de e-mail duplicado ou falha de conexão)
mysqli_report(MYSQLI_REPORT_OFF);

// Estabelece a conexão com o MySQL. O operador '@' suprime warnings nativos do PHP na tela para que a mensagem customizada abaixo seja exibida
$conexao = @mysqli_connect($bdServidor, $bdUsuario, $bdSenha, $bdBanco);

// Verificação de falha na conexão: caso o serviço MySQL esteja parado ou as credenciais estejam erradas, exibe o erro e encerra o script
if (!$conexao) {
    echo('Erro de conexão: ' . 
        mysqli_connect_error());
    die();
}
?>