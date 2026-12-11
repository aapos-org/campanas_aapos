<?php

/**
 * Generates the social icons that MJML does not bring (TikTok, WhatsApp, Telegram, email):
 * white glyphs on a transparent 128×128 PNG; the network color is the background-color of
 * the mj-social-element. Glyphs from Font Awesome 4.7 (SIL OFL 1.1); TikTok is drawn here.
 *
 *   ./vendor/bin/sail php scripts/social-icons.php
 */
$font = __DIR__.'/../node_modules/font-awesome/fonts/fontawesome-webfont.ttf';
$out = __DIR__.'/../public/images/social';
$big = 512;

$canvas = function () use ($big) {
    $img = imagecreatetruecolor($big, $big);
    imagealphablending($img, false);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagealphablending($img, true);

    return $img;
};

$save = function ($img, string $name) use ($big, $out) {
    $small = imagecreatetruecolor(128, 128);
    imagealphablending($small, false);
    imagefill($small, 0, 0, imagecolorallocatealpha($small, 0, 0, 0, 127));
    imagecopyresampled($small, $img, 0, 0, 0, 0, 128, 128, $big, $big);
    imagesavealpha($small, true);
    imagepng($small, "{$out}/{$name}.png", 9);
    echo "{$name}.png\n";
};

$glyph = function (string $char, float $size) use ($canvas, $font, $big) {
    $img = $canvas();
    $white = imagecolorallocate($img, 255, 255, 255);
    $box = imagettfbbox($size, 0, $font, $char);
    $w = $box[2] - $box[0];
    $h = $box[1] - $box[7];
    imagettftext($img, $size, 0, (int) (($big - $w) / 2 - $box[0]), (int) (($big + $h) / 2 - $box[1]), $white, $font, $char);

    return $img;
};

$save($glyph("\u{f232}", 250), 'whatsapp');
$save($glyph("\u{f2c6}", 230), 'telegram');
$save($glyph("\u{f0e0}", 210), 'email');

// TikTok-like note: ring, stem and a curved flag.
$img = $canvas();
$white = imagecolorallocate($img, 255, 255, 255);
$clear = imagecolorallocatealpha($img, 0, 0, 0, 127);
imagefilledellipse($img, 215, 345, 180, 180, $white);
imagealphablending($img, false);
imagefilledellipse($img, 215, 345, 84, 84, $clear);
imagealphablending($img, true);
imagefilledrectangle($img, 262, 95, 312, 345, $white);
$flag = [];
foreach ([100, 50] as $i => $r) {
    foreach (range(0, 30) as $step) {
        $angle = deg2rad(90 + ($i === 0 ? $step : 30 - $step) * 3);
        array_push($flag, (int) round(412 + $r * cos($angle)), (int) round(95 + $r * sin($angle)));
    }
}
imagefilledpolygon($img, $flag, $white);
$save($img, 'tiktok');
