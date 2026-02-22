<?php
// api/qrcode.php — Simple QR code generator using Google Charts API
$text = $_GET['text'] ?? '';
$size = min((int)($_GET['size'] ?? 150), 400);
if (!$text) die('');
$url = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . urlencode($text) . '&format=png&color=1e1b4b&bgcolor=ffffff&margin=2';
header('Content-Type: image/png');
header('Cache-Control: public, max-age=86400');
$ctx = stream_context_create(['http'=>['timeout'=>5,'user_agent'=>'FormBuilder/1.0']]);
$img = @file_get_contents($url, false, $ctx);
if ($img) { echo $img; } else {
    // Fallback: generate a simple placeholder
    $im = imagecreate($size, $size);
    $white = imagecolorallocate($im, 255, 255, 255);
    $black = imagecolorallocate($im, 30, 27, 75);
    imagestring($im, 3, 10, $size/2-8, 'QR', $black);
    imagepng($im);
    imagedestroy($im);
}
