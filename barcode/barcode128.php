<?php
/**
 * SIMPLE CODE128 BARCODE GENERATOR
 * Compatible with PHP 7.4 – 8.x
 * Requires GD extension
 */

function barcode($filepath, $text, $height = 110, $showText = true)
{
    $patterns = [
        "212222","222122","222221","121223","121322","131222","122213","122312","132212","221213",
        "221312","231212","112232","122132","122231","113222","123122","123221","223211","221132",
        "221231","213212","223112","312131","311222","321122","321221","312212","322112","322211",
        "212123","212321","232121","111323","131123","131321","112313","132113","132311","211313",
        "231113","231311","112133","112331","132131","113123","113321","133121","313121","211331",
        "231131","213113","213311","213131","311123","311321","331121","312113","312311","332111",
        "314111","221411","431111","111224","111422","121124","121421","141122","141221","112214",
        "112412","122114","122411","142112","142211","241211","221114","413111","241112","134111",
        "111242","121142","121241","114212","124112","124211","411212","421112","421211","212141",
        "214121","412121","111143","111341","131141","114113","114311","411113","411311","113141",
        "114131","311141","411131","211412","211214","211232","2331112"
    ];

    $clean = '';
    foreach (str_split($text) as $char) {
        $ord = ord($char);
        $clean .= ($ord >= 32 && $ord <= 126) ? $char : ' ';
    }
    if ($clean === '') {
        $clean = '0';
    }

    $codes = [];
    $start_code = 104; // Code128 Set B
    $codes[] = $start_code;
    $position = 1;
    $checksum = $start_code;
    foreach (str_split($clean) as $char) {
        $code = ord($char) - 32;
        $codes[] = $code;
        $checksum += $code * $position;
        $position++;
    }
    $checksum = $checksum % 103;
    $codes[] = $checksum;
    $codes[] = 106; // stop

    $pattern = '';
    foreach ($codes as $code) {
        $pattern .= $patterns[$code];
    }

    // ===== PARAMETER PENTING =====
    $scale = 4;       // ❗ LEBAR GARIS (LEBIH TEBAL UNTUK SCAN)
    $quiet = 28;      // ❗ QUIET ZONE

    $width = 0;
    for ($i = 0; $i < strlen($pattern); $i++) {
        $width += intval($pattern[$i]) * $scale;
    }

    $text_padding = $showText ? 18 : 0;
    $img = imagecreatetruecolor($width + ($quiet * 2), $height + $text_padding + 20);
    $white = imagecolorallocate($img, 255, 255, 255);
    $black = imagecolorallocate($img, 0, 0, 0);
    imagefill($img, 0, 0, $white);

    $x = $quiet;
    for ($i = 0; $i < strlen($pattern); $i++) {
        $w = intval($pattern[$i]) * $scale;
        if ($i % 2 == 0) {
            imagefilledrectangle($img, $x, 10, $x + $w, 10 + $height, $black);
        }
        $x += $w;
    }

    if ($showText) {
        $font = 2;
        $text_width = imagefontwidth($font) * strlen($text);
        $canvas_width = $width + ($quiet * 2);
        $text_x = max(0, (int)(($canvas_width - $text_width) / 2));
        $text_y = 10 + $height + 4;
        imagestring($img, $font, $text_x, $text_y, $text, $black);
    }

    imagepng($img, $filepath);
    imagedestroy($img);
}



