<?php
function sendEmail($to, $subject, $message) {
    $headers  = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: EventHub <no-reply@eventhub.com>" . "\r\n";

    // Try to send email; return success/failure
    return mail($to, $subject, $message, $headers);
}
?>

