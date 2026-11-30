<?php
// =============================================
// enviar-email.php — envia um e-mail
// =============================================

// Inicializa variáveis de controle que serão lidas pelo script chamador (admin-causos.php)
$emailEnviado = false;
$erroEmail = "";

// Localização dinâmica da biblioteca PHPMailer usando __DIR__ (caminho físico absoluto da pasta atual).
// Torna o sistema resiliente caso o ZIP do PHPMailer tenha sido extraído em subpastas diferentes.
$caminhoPHPMailer = "";
if (file_exists(__DIR__ . "/PHPMailer/src/PHPMailer.php")) {
    $caminhoPHPMailer = __DIR__ . "/PHPMailer/src/";
} elseif (file_exists(__DIR__ . "/PHPMailer/PHPMailer-master/src/PHPMailer.php")) {
    $caminhoPHPMailer = __DIR__ . "/PHPMailer/PHPMailer-master/src/";
}

// Verifica se o servidor SMTP foi configurado no config.php e se a pasta da biblioteca existe
if (trim($smtpHost) != "" && $caminhoPHPMailer != "") {

    // Importa as 3 classes principais do PHPMailer (require_once evita erro fatal de redeclaração)
    require_once $caminhoPHPMailer . "Exception.php";
    require_once $caminhoPHPMailer . "PHPMailer.php";
    require_once $caminhoPHPMailer . "SMTP.php";

    // Instancia o objeto PHPMailer passando 'true' para habilitar o lançamento de exceções (try/catch)
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);

    try {
        // Configura o envio autenticado via protocolo SMTP (em vez da função mail() local)
        $mail->isSMTP();
        $mail->Host = trim($smtpHost);
        $mail->SMTPAuth = true;
        $mail->Username = trim($smtpUsuario);
        // Remove espaços em branco que o painel do Google exibe visualmente nas Senhas de App
        $mail->Password = str_replace(' ', '', $smtpSenha);
        $mail->SMTPSecure = "tls"; // Habilita criptografia STARTTLS na troca de mensagens
        $mail->Port = (int)$smtpPorta;
        
        // Relaxa a verificação rígida de certificados SSL locais (evita erros de OpenSSL no WAMP/XAMPP em Windows)
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );
        
        // Define codificação UTF-8 para suportar acentuação do português no assunto e corpo do e-mail
        $mail->CharSet = "UTF-8";
        // Define o remetente oficial do projeto e o destinatário (e-mail do autor do causo)
        $mail->setFrom(trim($smtpUsuario), "Caminhos da História");
        $mail->addAddress(trim($para));
        // Habilita formatação HTML no corpo do e-mail (tags <b>, <p>, <a> com link de reenvio)
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body = $mensagem;

        // Dispara o e-mail e armazena true/false na variável de controle
        $emailEnviado = $mail->send();
    } catch (Exception $e) {
        // Captura falhas de rede ou autenticação sem derrubar o painel do moderador
        $emailEnviado = false;
        $erroEmail = $mail->ErrorInfo;
    }

} else {
    // Registra o motivo pelo qual o envio SMTP autenticado não pôde ser usado
    if (trim($smtpHost) == "") {
        $erroEmail = "Variável \$smtpHost está vazia no config.php.";
    } else {
        $erroEmail = "Pasta PHPMailer não encontrada na raiz do projeto.";
    }

    // Fallback (plano B): tenta o envio simples nativo do PHP caso o sistema esteja em servidor Linux com Sendmail
    $cabecalhos = "MIME-Version: 1.0\r\n";
    $cabecalhos .= "Content-Type: text/html; charset=UTF-8\r\n";
    $cabecalhos .= "From: nao-responda@caminhosdahistoria.com.br\r\n";

    $emailEnviado = @mail($para, $assunto, $mensagem, $cabecalhos);
}
?>