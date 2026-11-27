<?php
// =============================================
// enviar-email.php — envia um e-mail
//
// Antes de usar este arquivo, a página precisa ter criado as variáveis:
//   $para      (e-mail de quem vai receber)
//   $assunto   (assunto do e-mail)
//   $mensagem  (texto do e-mail, pode ter HTML)
//
// Depois de usar, a variável $emailEnviado fica
// true (enviou) ou false (não conseguiu enviar).
// =============================================

$emailEnviado = false;

if ($smtpHost != "" && file_exists("PHPMailer/src/PHPMailer.php")) {

    // Envio de verdade pelo Gmail (precisa da pasta PHPMailer na raiz do projeto)
    require "PHPMailer/src/Exception.php";
    require "PHPMailer/src/PHPMailer.php";
    require "PHPMailer/src/SMTP.php";

    $mail = new PHPMailer\PHPMailer\PHPMailer();
    $mail->isSMTP();
    $mail->Host = $smtpHost;
    $mail->SMTPAuth = true;
    $mail->Username = $smtpUsuario;
    $mail->Password = $smtpSenha;
    $mail->SMTPSecure = "tls";
    $mail->Port = $smtpPorta;
	$mail->SMTPOptions = array(
        'ssl' => array(
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        )
    );
    $mail->CharSet = "UTF-8";
    $mail->setFrom($smtpUsuario, "Caminhos da História");
    $mail->addAddress($para);
    $mail->isHTML(true);
    $mail->Subject = $assunto;
    $mail->Body = $mensagem;

    $emailEnviado = $mail->send();

} else {

    // Envio simples do PHP (o @ esconde o aviso de erro caso o servidor não envie e-mails)
    $cabecalhos = "MIME-Version: 1.0\r\n";
    $cabecalhos = $cabecalhos . "Content-Type: text/html; charset=UTF-8\r\n";
    $cabecalhos = $cabecalhos . "From: nao-responda@caminhosdahistoria.com.br\r\n";

    $emailEnviado = @mail($para, $assunto, $mensagem, $cabecalhos);
}
?>
