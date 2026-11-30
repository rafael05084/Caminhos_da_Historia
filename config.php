<?php
// =============================================
// config.php — configurações do sistema de causos
// =============================================

// Regra de negócio disciplinar: define o teto máximo de rejeições permitidas para um mesmo causo
// antes que o sistema aplique automaticamente o banimento da conta do usuário comum.
$limiteRejeicoes = 3;

// URL base do sistema usada para construir links absolutos clicáveis dentro do corpo dos e-mails enviados aos usuários.
// O trecho '%C3%B3' é a codificação URL (URL-encoding) para o caractere acentuado 'ó' em "História".
$urlSite = "http://localhost/Caminhos-da-Hist%C3%B3ria";

// Parâmetros de conexão com o servidor SMTP (Simple Mail Transfer Protocol) externo do Google.
// Usado para garantir a entregabilidade real de e-mails a partir de um servidor local (WAMP/XAMPP).
$smtpHost = "smtp.gmail.com";
$smtpUsuario = "soares.rafaeldesouza@gmail.com";
$smtpSenha = "Htufkkzhqmynlhyt";
$smtpPorta = 587; // Porta padrão para comunicação SMTP criptografada via STARTTLS
?>