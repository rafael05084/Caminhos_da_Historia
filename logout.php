<?php
// Recupera a sessão atual ativa para que o PHP saiba qual arquivo de sessão deve destruir no servidor
session_start();

// Remove todas as variáveis registradas na superglobal $_SESSION (ex: id, usuario, nivel) da memória atual
session_unset();

// Destrói completamente os dados da sessão armazenados no servidor
session_destroy();

// Redireciona o usuário de volta para a página inicial pública (landing page)
header("Location: index.html");

// Garante que nenhuma linha adicional seja processada após o redirecionamento
exit;
?>