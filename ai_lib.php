<?php
/**
 * PROTOCOLO LACERDA v8.0 // BIBLIOTECA DE REDACAO (IA + fallback)
 * Usada pelo ai.php (botao no admin) e pelo cron_notify.php (envio automatico).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/compat.php';

function lc_ai_copy($titulo, $descricao, $tipo, $categoria = '')
{
    $fallback = lc_copy_fallback($titulo, $descricao, $tipo);

    if (!AI_ENABLED || AI_API_KEY === '' || !function_exists('curl_init')) {
        return $fallback + ['fonte' => 'template'];
    }

    $tipoTxt = ($tipo === 'video') ? 'video' : 'fotografia';
    $prompt =
        "Es o assistente de comunicacao do portfolio \"" . SITE_NAME . "\", de " . OWNER_NAME . ", " .
        "estudante de Engenharia de Computacao e editor de video/fotografia.\n" .
        "Escreve o aviso de email para os inscritos sobre uma nova publicacao.\n\n" .
        "DADOS DA OBRA\n" .
        "- Titulo: $titulo\n" .
        "- Tipo: $tipoTxt\n" .
        "- Categoria: $categoria\n" .
        "- Descricao do autor: " . ($descricao !== '' ? $descricao : '(sem descricao)') . "\n\n" .
        "REGRAS\n" .
        "- Portugues do Brasil, primeira pessoa (o autor a falar).\n" .
        "- Tom: tecnico-cinematografico, direto, sem exageros de marketing, sem emojis, sem hashtags.\n" .
        "- Assunto: maximo 60 caracteres, sem ponto final.\n" .
        "- Corpo: 2 a 4 frases curtas, texto simples (sem HTML, sem markdown), no maximo 480 caracteres.\n" .
        "- Nao inventes dados tecnicos que nao foram fornecidos.\n\n" .
        "Responde APENAS com JSON valido, sem markdown e sem texto extra, no formato:\n" .
        "{\"assunto\":\"...\",\"corpo\":\"...\"}";

    $payload = json_encode([
        'model'      => AI_MODEL,
        'max_tokens' => 600,
        'messages'   => [['role' => 'user', 'content' => $prompt]],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-api-key: ' . AI_API_KEY,
            'anthropic-version: 2023-06-01',
        ],
    ]);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$raw || $code >= 400) return $fallback + ['fonte' => 'template (API indisponivel)'];

    $data = json_decode($raw, true);
    $txt = '';
    if (!empty($data['content']) && is_array($data['content'])) {
        foreach ($data['content'] as $blk) {
            if (($blk['type'] ?? '') === 'text') $txt .= $blk['text'];
        }
    }
    $txt = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($txt)));
    if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];

    $j = json_decode($txt, true);
    if (!empty($j['assunto']) && !empty($j['corpo'])) {
        return [
            'assunto' => mb_substr(trim($j['assunto']), 0, 120),
            'corpo'   => trim($j['corpo']),
            'fonte'   => 'IA (' . AI_MODEL . ')',
        ];
    }
    return $fallback + ['fonte' => 'template (resposta invalida)'];
}

function lc_copy_fallback($titulo, $descricao, $tipo)
{
    $tipoTxt = ($tipo === 'video') ? 'um novo video' : 'uma nova fotografia';
    $extra = '';
    if (trim((string)$descricao) !== '') {
        $extra = ' ' . rtrim(mb_substr(trim(preg_replace('/\s+/', ' ', $descricao)), 0, 220), ' .') . '.';
    }
    return [
        'assunto' => 'Nova memoria arquivada: ' . mb_substr($titulo, 0, 70),
        'corpo'   => "Acabei de arquivar $tipoTxt no " . SITE_NAME . ": \"$titulo\"." . $extra .
                     "\n\nEsta ja no ar, com os dados tecnicos completos. Da uma olhada quando puderes.",
    ];
}