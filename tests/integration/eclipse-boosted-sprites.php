<?php
// Run with php -d extension=gd tests/integration/eclipse-boosted-sprites.php.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('MYAAC', true);
require __DIR__ . '/../../crystalserver-myacc/templates/tibiacom/eclipse/boosted-sprite.php';

function portraitTestFrame(int $x, int $y, int $pixelX, int $pixelY): string
{
    // Two-color local palette, with the second color used as the transparent index.
    $image = imagecreate(3, 3);
    $visible = imagecolorallocate($image, 255, 0, 0);
    $transparent = imagecolorallocate($image, 0, 0, 0);
    imagefill($image, 0, 0, $transparent);
    imagesetpixel($image, $pixelX, $pixelY, $visible);
    ob_start();
    imagegif($image);
    $gif = ob_get_clean();
    $descriptor = 19; // Header and logical screen descriptor, followed by the two-color palette.
    return "\x21\xF9\x04\x05\x08\x00\x01\x00\x2C" . pack('vvvvC', $x, $y, 3, 3, 0x80)
        . substr($gif, 13, 6) . substr($gif, $descriptor + 10, -1);
}

$screen = 'GIF89a' . pack('vvCCC', 16, 16, 0, 0, 0);
$first = portraitTestFrame(6, 7, 1, 2);
$second = portraitTestFrame(12, 4, 2, 0);
$cases = [
    'single frame with padding' => [$screen . $first . "\x3B", [16, 16, 7, 9, 8, 10]],
    'all frames with distinct offsets' => [$screen . $first . $second . "\x3B", [16, 16, 7, 4, 15, 10]],
    'truncated animation' => [$screen . $first . substr($second, 0, -2), null],
    'frame outside the logical screen' => [$screen . portraitTestFrame(15, 15, 2, 2) . "\x3B", null],
    'provider error body' => ['<html>Not found</html>', null],
];

foreach ($cases as $name => [$gif, $expected]) {
    $bounds = eclipse_boosted_gif_bounds($gif);
    if ($bounds !== $expected) {
        throw new RuntimeException($name . ': expected ' . json_encode($expected) . ', got ' . json_encode($bounds));
    }
}
echo "PASS: animated GIF bounds and invalid image fallbacks\n";
