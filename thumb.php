<?php
/**
 * PROTOCOLO LACERDA v8.0 // MOTOR DE CAPAS (THUMB ENGINE)
 * Resolve a imagem REAL de Instagram / TikTok / YouTube / Drive / Vimeo / ficheiro local,
 * guarda em cache no servidor e serve como imagem pura.
 * FIM DOS BANNERS ROSA "VER NO INSTAGRAM".
 *
 * Uso: thumb.php?u=<url do post>&c=<url de capa manual, opcional>&f=1 (forcar refresh)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/compat.php';
@ini_set('display_errors', '0');
@set_time_limit(30);

define('LC_TDIR', __DIR__ . '/cache/thumbs');
if (!is_dir(LC_TDIR)) @mkdir(LC_TDIR, 0775, true);

$u     = isset($_GET['u']) ? trim($_GET['u']) : '';
$capa  = isset($_GET['c']) ? trim($_GET['c']) : '';
$force = isset($_GET['f']);

$key  = md5('v8|' . $capa . '|' . $u);
$bin  = LC_TDIR . '/' . $key . '.bin';
$meta = LC_TDIR . '/' . $key . '.meta';
$fail = LC_TDIR . '/' . $key . '.fail';

/* ---------- CACHE HIT ---------- */
if (!$force && is_file($bin) && is_file($meta) && (time() - filemtime($bin) < THUMB_TTL)) {
    lc_serve(file_get_contents($bin), trim(file_get_contents($meta)), $key);
}
if (!$force && is_file($fail) && (time() - filemtime($fail) < THUMB_FAIL_TTL)) {
    lc_placeholder($u);
}

/* ---------- RESOLUCAO ---------- */
$candidates = [];
if ($capa !== '') $candidates[] = $capa;
$candidates = array_merge($candidates, lc_candidates($u));
$candidates = array_values(array_unique(array_filter($candidates)));

foreach ($candidates as $src) {
    $img = lc_fetch_image($src);
    if ($img) {
        list($data, $mime) = $img;
        list($data, $mime) = lc_optimize($data, $mime);
        @file_put_contents($bin, $data);
        @file_put_contents($meta, $mime);
        @unlink($fail);
        lc_serve($data, $mime, $key);
    }
}
@file_put_contents($fail, date('c'));
lc_placeholder($u);

/* =========================================================================
   FUNCOES
   ========================================================================= */

function lc_safe_url($url) {
    $p = @parse_url($url);
    if (!$p || empty($p['scheme']) || empty($p['host'])) return false;
    if (!in_array(strtolower($p['scheme']), ['http', 'https'])) return false;
    $h = strtolower($p['host']);
    if (in_array($h, ['localhost', '127.0.0.1', '::1', '0.0.0.0'])) return false;
    if (preg_match('/^(10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $h)) return false;
    return true;
}

function lc_http($url, $timeout = 12, $extra = []) {
    if (!lc_safe_url($url)) return null;
    $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36';
    $hdr = array_merge([
        'Accept: text/html,application/xhtml+xml,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Sec-Fetch-Mode: navigate',
    ], $extra);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 6,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => $hdr,
        ]);
        $data = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($data !== false && $code < 400) ? $data : null;
    }

    $ctx = stream_context_create([
        'http' => ['timeout' => $timeout, 'follow_location' => 1, 'ignore_errors' => true,
                   'header' => "User-Agent: $ua\r\n" . implode("\r\n", $hdr)],
        'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $d = @file_get_contents($url, false, $ctx);
    return $d === false ? null : $d;
}

function lc_unjson($s) {
    $r = json_decode('"' . str_replace('"', '\"', $s) . '"');
    return $r ?: str_replace('\\/', '/', $s);
}

/** Lista ordenada de URLs candidatas a capa */
function lc_candidates($url) {
    $out = [];
    $url = trim((string)$url);
    if ($url === '' || $url === '#') return $out;

    /* --- FICHEIRO LOCAL --- */
    if (strpos($url, 'http') !== 0) {
        $path = __DIR__ . '/' . ltrim(str_replace('..', '', $url), '/');
        if (is_file($path)) $out[] = 'file://' . $path;
        return $out;
    }

    $low = strtolower($url);

    /* --- GOOGLE DRIVE --- */
    if (strpos($low, 'drive.google.com') !== false || strpos($low, 'docs.google.com') !== false) {
        if (preg_match('#/d/([a-zA-Z0-9_-]{10,})#', $url, $m) || preg_match('#[?&]id=([a-zA-Z0-9_-]{10,})#', $url, $m)) {
            $id = $m[1];
            $out[] = "https://drive.google.com/thumbnail?id=$id&sz=w" . THUMB_MAX_WIDTH;
            $out[] = "https://lh3.googleusercontent.com/d/$id=w" . THUMB_MAX_WIDTH;
        }
        return $out;
    }

    /* --- YOUTUBE --- */
    if (strpos($low, 'youtube.com') !== false || strpos($low, 'youtu.be') !== false) {
        if (preg_match('#(?:youtu\.be/|v/|embed/|shorts/|watch\?v=|&v=)([A-Za-z0-9_-]{6,})#', $url, $m)) {
            $id = $m[1];
            $out[] = "https://i.ytimg.com/vi/$id/maxresdefault.jpg";
            $out[] = "https://i.ytimg.com/vi/$id/sddefault.jpg";
            $out[] = "https://i.ytimg.com/vi/$id/hqdefault.jpg";
        }
        return $out;
    }

    /* --- TIKTOK (oEmbed devolve a capa real do video) --- */
    if (strpos($low, 'tiktok.com') !== false) {
        $j = lc_http('https://www.tiktok.com/oembed?url=' . urlencode($url), 10);
        if ($j) {
            $d = json_decode($j, true);
            if (!empty($d['thumbnail_url'])) $out[] = $d['thumbnail_url'];
        }
        return $out;
    }

    /* --- VIMEO --- */
    if (strpos($low, 'vimeo.com') !== false) {
        $j = lc_http('https://vimeo.com/api/oembed.json?width=1200&url=' . urlencode($url), 10);
        if ($j) {
            $d = json_decode($j, true);
            if (!empty($d['thumbnail_url'])) $out[] = $d['thumbnail_url'];
        }
        return $out;
    }

    /* --- INSTAGRAM: cadeia de 5 estrategias ate arrancar a foto real --- */
    if (strpos($low, 'instagram.com') !== false) {
        $code = '';
        if (preg_match('#instagram\.com/(?:[^/]+/)?(?:p|reel|reels|tv)/([A-Za-z0-9_-]+)#', $url, $m)) $code = $m[1];
        if ($code === '') return $out;

        // 1) oEmbed oficial (se houver token configurado)
        if (IG_OEMBED_TOKEN !== '') {
            $j = lc_http('https://graph.facebook.com/v19.0/instagram_oembed?url=' . urlencode($url)
                . '&fields=thumbnail_url&access_token=' . IG_OEMBED_TOKEN, 10);
            if ($j) {
                $d = json_decode($j, true);
                if (!empty($d['thumbnail_url'])) $out[] = $d['thumbnail_url'];
            }
        }

        // 2) pagina de embed com legenda (contem a imagem em alta, sem login)
        foreach (["https://www.instagram.com/p/$code/embed/captioned/",
                  "https://www.instagram.com/p/$code/embed/"] as $emb) {
            $html = lc_http($emb, 12);
            if (!$html) continue;
            if (preg_match('/class="[^"]*EmbeddedMediaImage[^"]*"[^>]*src="([^"]+)"/i', $html, $m))
                $out[] = html_entity_decode($m[1], ENT_QUOTES);
            if (preg_match('/<img[^>]+src="([^"]+)"[^>]*class="[^"]*EmbeddedMediaImage/i', $html, $m))
                $out[] = html_entity_decode($m[1], ENT_QUOTES);
            if (preg_match('/"display_url"\s*:\s*"([^"]+)"/', $html, $m))
                $out[] = lc_unjson($m[1]);
            if (preg_match('/"thumbnail_src"\s*:\s*"([^"]+)"/', $html, $m))
                $out[] = lc_unjson($m[1]);
            if (preg_match_all('#src="(https://[^"]*(?:cdninstagram|fbcdn)[^"]*)"#i', $html, $mm))
                foreach ($mm[1] as $cand) $out[] = html_entity_decode($cand, ENT_QUOTES);
            if ($out) break;
        }

        // 3) og:image da pagina publica
        if (!$out) {
            $html = lc_http("https://www.instagram.com/p/$code/", 12);
            if ($html && preg_match('/property="og:image"\s+content="([^"]+)"/i', $html, $m))
                $out[] = html_entity_decode($m[1], ENT_QUOTES);
        }

        // 4) endpoint classico de media
        $out[] = "https://www.instagram.com/p/$code/media/?size=l";

        return $out;
    }

    /* --- LINK DIRETO DE IMAGEM OU OUTRO SITE --- */
    if (preg_match('/\.(jpe?g|png|webp|gif|avif|bmp)(\?.*)?$/i', $url)) { $out[] = $url; return $out; }

    // Ultimo recurso: tentar og:image de qualquer site
    $html = lc_http($url, 10);
    if ($html && preg_match('/property="og:image"\s+content="([^"]+)"/i', $html, $m))
        $out[] = html_entity_decode($m[1], ENT_QUOTES);
    $out[] = $url;
    return $out;
}

/** Descarrega e valida que e mesmo uma imagem */
function lc_fetch_image($src) {
    if (strpos($src, 'file://') === 0) {
        $p = substr($src, 7);
        if (!is_file($p)) return null;
        $data = @file_get_contents($p);
    } else {
        $ref = '';
        if (stripos($src, 'cdninstagram') !== false || stripos($src, 'fbcdn') !== false) $ref = 'Referer: https://www.instagram.com/';
        if (stripos($src, 'tiktokcdn') !== false) $ref = 'Referer: https://www.tiktok.com/';
        $data = lc_http($src, 15, $ref ? [$ref] : []);
    }
    if (!$data || strlen($data) < 600) return null;

    $info = @getimagesizefromstring($data);
    if (!$info || empty($info['mime'])) return null;
    if (strpos($info['mime'], 'image/') !== 0) return null;
    if ($info[0] < 60 || $info[1] < 60) return null; // ignora pixels de tracking

    return [$data, $info['mime']];
}

/** Reduz JPEG grande para poupar banda (se GD existir) */
function lc_optimize($data, $mime) {
    if ($mime !== 'image/jpeg' || !function_exists('imagecreatefromstring')) return [$data, $mime];
    $info = @getimagesizefromstring($data);
    if (!$info || $info[0] <= THUMB_MAX_WIDTH) return [$data, $mime];
    $im = @imagecreatefromstring($data);
    if (!$im) return [$data, $mime];
    $new = @imagescale($im, THUMB_MAX_WIDTH);
    if ($new) {
        ob_start(); imagejpeg($new, null, 88); $out = ob_get_clean();
        imagedestroy($new); imagedestroy($im);
        if ($out) return [$out, 'image/jpeg'];
    }
    @imagedestroy($im);
    return [$data, $mime];
}

function lc_serve($data, $mime, $etag) {
    header('Content-Type: ' . ($mime ?: 'image/jpeg'));
    header('Content-Length: ' . strlen($data));
    header('Cache-Control: public, max-age=604800, immutable');
    header('ETag: "' . $etag . '"');
    header('X-Thumb-Engine: protocolo-lacerda-v8');
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH'], '"') === $etag) {
        http_response_code(304); exit;
    }
    echo $data; exit;
}

/** Placeholder HUD escuro (NUNCA um banner colorido) */
function lc_placeholder($url = '') {
    $p = lc_plat($url);
    $label = ['instagram' => 'IG_FEED', 'tiktok' => 'TT_CLIP', 'youtube' => 'YT_STREAM',
              'drive' => 'DRIVE_FILE', 'vimeo' => 'VIMEO', 'local' => 'LOCAL_FILE'][$p] ?? 'NO_SIGNAL';
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=1800');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="800" viewBox="0 0 800 800">'
       . '<defs><pattern id="g" width="40" height="40" patternUnits="userSpaceOnUse">'
       . '<circle cx="1" cy="1" r="1" fill="#1a1f26"/></pattern></defs>'
       . '<rect width="800" height="800" fill="#05070a"/><rect width="800" height="800" fill="url(#g)"/>'
       . '<g stroke="#00ffcc" stroke-width="3" fill="none" opacity="0.55">'
       . '<path d="M60 130 V60 H130"/><path d="M670 60 H740 V130"/>'
       . '<path d="M740 670 V740 H670"/><path d="M130 740 H60 V670"/></g>'
       . '<circle cx="400" cy="370" r="86" fill="none" stroke="#00ffcc" stroke-width="2" opacity="0.35"/>'
       . '<circle cx="400" cy="370" r="14" fill="#00ffcc" opacity="0.5"/>'
       . '<text x="400" y="510" font-family="monospace" font-size="30" fill="#00ffcc" opacity="0.75" '
       . 'text-anchor="middle" letter-spacing="7">' . htmlspecialchars($label) . '</text>'
       . '<text x="400" y="556" font-family="monospace" font-size="18" fill="#3a4450" '
       . 'text-anchor="middle" letter-spacing="4">PREVIEW INDISPONIVEL // USA CAPA MANUAL</text></svg>';
    exit;
}

function lc_plat($url) {
    $u = strtolower((string)$url);
    if (strpos($u, 'instagram.com') !== false) return 'instagram';
    if (strpos($u, 'tiktok.com') !== false) return 'tiktok';
    if (strpos($u, 'youtu') !== false) return 'youtube';
    if (strpos($u, 'drive.google') !== false) return 'drive';
    if (strpos($u, 'vimeo') !== false) return 'vimeo';
    if ($u !== '' && strpos($u, 'http') !== 0) return 'local';
    return 'none';
}
