<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$BLACKCAT_PRIVATE_KEY = 'sk_live_f469cc8d861cf89b83d95302cb67b1aab0edc1f679566ee3e0982d56327a8a96';
$BLACKCAT_PUBLIC_KEY  = 'pk_live_6f88fac8f7d64985e5aa8857869754a3d738c447693144d90091dbe450622207';
$BLACKCAT_API_URL     = 'https://api.blackcatpay.com.br/v1/payments';

function out(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function pick(array $data, array $paths): ?string {
    foreach ($paths as $path) {
        $current = $data;

        foreach (explode('.', $path) as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                $current = null;
                break;
            }

            $current = $current[$key];
        }

        if ($current !== null && $current !== '') {
            return (string) $current;
        }
    }

    return null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out([
        'ok' => false,
        'error' => 'Método inválido.'
    ], 405);
}

$payload = [
    'amount' => 14999,
    'currency' => 'BRL',
    'payment_method' => 'pix',
    'description' => '3.000 membros + 3.000 membros para Telegram',
    'customer' => [
        'name' => 'Carolina Garcia',
        'email' => 'Carolinagarcii@gmail.com',
        'document' => '37710423809'
    ],
    'metadata' => [
        'service' => 'Membros Telegram',
        'quantity' => 6000,
        'package' => '3000 + 3000 membros Telegram',
        'client_name' => 'Carolina Garcia',
        'client_email' => 'Carolinagarcii@gmail.com',
        'client_cpf' => '37710423809',
        'amount_brl' => '149.99'
    ]
];

try {
    if (!function_exists('curl_init')) {
        out([
            'ok' => false,
            'error' => 'cURL não está habilitado na hospedagem.'
        ], 500);
    }

    $curl = curl_init($BLACKCAT_API_URL);

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $BLACKCAT_PRIVATE_KEY,
            'X-Public-Key: ' . $BLACKCAT_PUBLIC_KEY
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 35
    ]);

    $response = curl_exec($curl);
    $httpCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        out([
            'ok' => false,
            'error' => 'Erro ao gerar cobrança. HTTP ' . $httpCode . ' ' . $curlError . ' ' . (string) $response
        ], 500);
    }

    $json = json_decode((string) $response, true);

    if (!is_array($json)) {
        out([
            'ok' => false,
            'error' => 'Resposta inválida da BlackCatPay.'
        ], 500);
    }

    $pixCopyPaste = pick($json, [
        'pix.copy_paste',
        'pix.copia_cola',
        'pix.qr_code',
        'pix_qr_code',
        'pix_copy_paste',
        'copy_paste',
        'copia_cola',
        'qr_code',
        'data.pix.copy_paste',
        'data.pix.qr_code',
        'data.copy_paste',
        'data.qr_code',
        'payment.pix.copy_paste',
        'payment.qr_code'
    ]);

    $qrImage = pick($json, [
        'pix.qr_code_image',
        'pix.qrcode_image',
        'pix.qr_image',
        'qr_code_image',
        'qrcode_image',
        'qr_image',
        'data.pix.qr_code_image',
        'data.qr_code_image',
        'payment.qr_code_image'
    ]);

    $paymentId = pick($json, [
        'id',
        'payment_id',
        'transaction_id',
        'data.id',
        'data.payment_id',
        'data.transaction_id',
        'payment.id'
    ]);

    $status = pick($json, [
        'status',
        'data.status',
        'payment.status'
    ]) ?? 'pending';

    if (!$pixCopyPaste) {
        out([
            'ok' => false,
            'error' => 'Cobrança criada, mas a BlackCatPay não retornou Pix copia e cola em um campo esperado.',
            'raw' => $json
        ], 500);
    }

    out([
        'ok' => true,
        'id' => $paymentId,
        'status' => $status,
        'pix' => $pixCopyPaste,
        'qr_image' => $qrImage
    ]);
} catch (Throwable $e) {
    out([
        'ok' => false,
        'error' => $e->getMessage()
    ], 500);
}