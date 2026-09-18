<?php
/**
 * PROTOCOLO LACERDA v8.0 // COMPATIBILIDADE
 * Algumas hospedagens baratas nao trazem a extensao mbstring ligada.
 * Sem isto, o site rebentava com "Call to undefined function mb_strimwidth()".
 * Estas versoes de recurso so entram em acao se a extensao real nao existir.
 */

if (!function_exists('mb_strlen')) {
    function mb_strlen($s, $enc = null) {
        return count(preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY));
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $length = null, $enc = null) {
        $chars = preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY);
        $slice = ($length === null) ? array_slice($chars, $start) : array_slice($chars, $start, $length);
        return implode('', $slice);
    }
}

if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth($s, $start, $width, $trim = '', $enc = null) {
        $t = mb_substr((string)$s, $start);
        if (mb_strlen($t) <= $width) return $t;
        return mb_substr($t, 0, max(0, $width - mb_strlen($trim))) . $trim;
    }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower($s, $enc = null) { return strtolower((string)$s); }
}

if (!function_exists('str_contains')) { // PHP < 8
    function str_contains($h, $n) { return $n === '' || strpos($h, $n) !== false; }
}
