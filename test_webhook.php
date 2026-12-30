<?php

$secret = 'tu-clave-secreta-super-segura-123';
$payload = json_encode(['type' => 'payment.success', 'amount' => 100, 'user_id' => 5]);

// Calcular Firma
$signature = 'sha256=' . hash_hmac('sha256', $payload, $secret);

$ch = curl_init('http://192.168.1.64/api/v1/webhooks/receiver');
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Accept: application/json',
    'X-Hub-Signature-256: ' . $signature // <--- HEADER CLAVE
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
echo "Respuesta Servidor: " . $response . "\n";
curl_close($ch);

/*
Opcion B: Usar Postman
Body (Raw JSON): {"type": "test"}
Pre-request Script (Para generar firma dinámica):
(Es complejo en Postman, mejor usa el script PHP o una herramienta generadora de HMAC online).
Ve a HMAC Generator.
String: {"type": "test"} (o tu JSON exacto, sin espacios extra).
Secret: tu-clave-secreta-super-segura-123.
Algo: SHA256.
Copia el resultado.
Header: X-Hub-Signature-256: sha256=EL_RESULTADO_QUE_COPIASTE
*/