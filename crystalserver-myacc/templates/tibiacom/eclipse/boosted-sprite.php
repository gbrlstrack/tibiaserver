<?php
defined('MYAAC') or die('Direct access not allowed!');

function eclipse_boosted_sprite_style(string $url): string
{
    if (!defined('CACHE') || !function_exists('curl_init') || !function_exists('imagecreatefromgif')
        || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
        return '';
    }

    // Keep this cache available even when MyAAC's general cache is disabled.
    $file = @fopen(CACHE . 'eclipse-boosted-v1-' . hash('sha256', $url) . '.json', 'c+');
    if ($file === false) {
        return '';
    }

    try {
        if (!flock($file, LOCK_SH | LOCK_NB)) {
            return '';
        }
        $cached = json_decode(stream_get_contents($file, 1024), true);
        if (is_string($cached['style'] ?? null) && ($cached['expires'] ?? 0) > time()) {
            return $cached['style'];
        }

        // Another request can finish a cold cache entry without blocking this page.
        if (!flock($file, LOCK_EX | LOCK_NB)) {
            return '';
        }

        rewind($file);
        $cached = json_decode(stream_get_contents($file, 1024), true);
        if (is_string($cached['style'] ?? null) && ($cached['expires'] ?? 0) > time()) {
            return $cached['style'];
        }

        $bounds = eclipse_boosted_gif_bounds(eclipse_fetch_boosted_gif($url));
        $style = '';
        if ($bounds !== null) {
            [$width, $height, $left, $top, $right, $bottom] = $bounds;
            // Fit the visible pixels within the frame and limit enlargement of small sprites.
            $scale = min(1.25, 72 / max($right - $left, $bottom - $top));
            $style = sprintf(
                '--eclipse-sprite-width: %.4F%%; --eclipse-sprite-height: %.4F%%; --eclipse-sprite-x: %.4F%%; --eclipse-sprite-y: %.4F%%',
                $width * $scale,
                $height * $scale,
                -50 * ($left + $right) / $width,
                -50 * ($top + $bottom) / $height
            );
        }

        rewind($file);
        ftruncate($file, 0);
        fwrite($file, json_encode(['expires' => time() + ($style === '' ? 300 : 604800), 'style' => $style]));
        return $style;
    } finally {
        fclose($file);
    }
}

function eclipse_fetch_boosted_gif(string $url): string
{
    $curl = curl_init($url);
    if ($curl === false) {
        return '';
    }

    $gif = '';
    curl_setopt_array($curl, [
        CURLOPT_CONNECTTIMEOUT_MS => 500,
        CURLOPT_TIMEOUT_MS => 1200,
        CURLOPT_FAILONERROR => true,
        CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$gif): int {
            $size = strlen($chunk);
            if (strlen($gif) + $size > 256 * 1024) {
                return 0;
            }
            $gif .= $chunk;
            return $size;
        },
    ]);
    return curl_exec($curl) === true && curl_getinfo($curl, CURLINFO_HTTP_CODE) === 200 ? $gif : '';
}

function eclipse_boosted_gif_bounds(string $gif): ?array
{
    $length = strlen($gif);
    if ($length < 14 || !in_array(substr($gif, 0, 6), ['GIF87a', 'GIF89a'], true)) {
        return null;
    }

    ['width' => $width, 'height' => $height, 'flags' => $flags] = unpack('vwidth/vheight/Cflags', $gif, 6);
    if (min($width, $height) < 1 || max($width, $height) > 256) {
        return null;
    }

    $offset = 13 + eclipse_gif_palette_size($flags);
    $palette = substr($gif, 13, $offset - 13);
    $control = '';
    $left = $width;
    $top = $height;
    $right = $bottom = $frames = 0;
    $opaqueBackground = false;

    // Walk GIF data blocks (GIF89a sections 17–23) and let GD decode each image's pixels.
    while ($offset < $length) {
        $block = $gif[$offset++];
        if ($block === "\x3B") {
            if ($opaqueBackground) {
                return [$width, $height, 0, 0, $width, $height];
            }
            return $right > $left && $bottom > $top ? [$width, $height, $left, $top, $right, $bottom] : null;
        }

        if ($block === "\x21" && $offset < $length) {
            $label = $gif[$offset++];
            $start = $offset;
            $offset = eclipse_gif_skip_sub_blocks($gif, $offset);
            if ($label === "\xF9" && $offset - $start === 6 && $gif[$start] === "\x04") {
                $control = "\x21" . $label . substr($gif, $start, 6);
            } elseif ($label === "\x01") {
                return null;
            }
            continue;
        }

        if ($block !== "\x2C" || $offset + 9 >= $length || ++$frames > 64) {
            return null;
        }

        ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'flags' => $frameFlags] =
            unpack('vx/vy/vw/vh/Cflags', $gif, $offset);
        if (min($w, $h) < 1 || $x + $w > $width || $y + $h > $height) {
            return null;
        }

        $start = $offset + 9;
        $offset = eclipse_gif_skip_sub_blocks($gif, $start + eclipse_gif_palette_size($frameFlags) + 1);
        if ($offset >= $length) {
            return null;
        }

        // Decode the image at its own size. Its original origin is applied to the bounds below.
        $frameGif = 'GIF89a' . pack('vv', $w, $h) . substr($gif, 10, 3) . $palette . $control
            . "\x2C" . pack('vvvvC', 0, 0, $w, $h, $frameFlags) . substr($gif, $start, $offset - $start) . "\x3B";
        $frame = @imagecreatefromstring($frameGif);
        if ($frame === false) {
            return null;
        }

        $control = '';
        $transparent = imagecolortransparent($frame);
        if ($transparent === -1) {
            $opaqueBackground = $opaqueBackground || $frames === 1;
            $left = min($left, $x);
            $top = min($top, $y);
            $right = max($right, $x + $w);
            $bottom = max($bottom, $y + $h);
            continue;
        }

        // Retained pixels in delta frames have already contributed in their original frames.
        for ($row = 0; $row < $h; ++$row) {
            for ($column = 0; $column < $w; ++$column) {
                if (imagecolorat($frame, $column, $row) !== $transparent) {
                    $left = min($left, $x + $column);
                    $top = min($top, $y + $row);
                    $right = max($right, $x + $column + 1);
                    $bottom = max($bottom, $y + $row + 1);
                }
            }
        }
    }

    return null;
}

function eclipse_gif_palette_size(int $flags): int
{
    return ($flags & 0x80) ? 3 * (2 << ($flags & 7)) : 0;
}

function eclipse_gif_skip_sub_blocks(string $gif, int $offset): int
{
    $length = strlen($gif);
    while ($offset < $length) {
        $size = ord($gif[$offset++]);
        if ($size === 0) {
            return $offset;
        }
        $offset += $size;
    }
    return $length;
}
