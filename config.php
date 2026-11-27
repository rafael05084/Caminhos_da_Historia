<?php
// =============================================
// config.php — configurações do sistema de causos
// =============================================

// Quantas vezes o MESMO causo pode ser rejeitado até o usuário ser banido
$limiteRejeicoes = 3;

// Endereço do site (vai no link que aparece dentro do e-mail)
$urlSite = "http://localhost/Caminhos-da-Hist%C3%B3ria";

// Dados para o e-mail chegar de verdade (usando o Gmail).
// Se deixar vazio, o sistema tenta o envio simples do PHP,
// que no WAMP normalmente não entrega o e-mail.
$smtpHost = "smtp.gmail.com";
$smtpUsuario = "seu-email@gmail.com";
$smtpSenha = "abcdefghijklmnop"; // As 16 letras juntas, sem espaços
$smtpPorta = 587;
?>
