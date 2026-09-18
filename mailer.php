<?php
/**
 * PROTOCOLO LACERDA v8.0 // MOTOR DE EMAIL
 * Cliente SMTP escrito do zero (sem Composer / sem PHPMailer) com fallback para mail().
 * Suporta TLS (STARTTLS), SSL implicito e conexao reutilizada para envios em lote.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/compat.php';

class LacerdaMailer
{
    public  $lastError = '';
    private $method;
    private $sock = null;

    public function __construct()
    {
        $m = MAIL_METHOD;
        if ($m === 'auto') $m = (SMTP_HOST !== '' && SMTP_USER !== '') ? 'smtp' : 'mail';
        $this->method = $m;
    }

    public function method() { return $this->method; }

    /* ---------------- API PUBLICA ---------------- */
    public function send($to, $subject, $html, $text = '', $unsubUrl = '')
    {
        if ($text === '') {
            $text = trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
        }
        list($headers, $body) = $this->buildMime($to, $subject, $html, $text, $unsubUrl);

        if ($this->method === 'smtp') return $this->smtpSend($to, $headers, $body);
        return $this->phpMailSend($to, $subject, $headers, $body);
    }

    public function close()
    {
        if ($this->sock) { @$this->cmd('QUIT', [221]); @fclose($this->sock); $this->sock = null; }
    }

    /* ---------------- MIME ---------------- */
    private function enc($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; }

    private function buildMime($to, $subject, $html, $text, $unsubUrl)
    {
        $b = '=_LCD_' . md5(uniqid('', true));
        $h = [];
        $h[] = 'From: ' . $this->enc(MAIL_FROM_NAME) . ' <' . MAIL_FROM . '>';
        $h[] = 'Reply-To: ' . (MAIL_REPLY_TO ?: MAIL_FROM);
        $h[] = 'To: ' . $to;
        $h[] = 'Subject: ' . $this->enc($subject);
        $h[] = 'Date: ' . date('r');
        $h[] = 'Message-ID: <' . md5(uniqid('', true)) . '@' . parse_url(SITE_URL, PHP_URL_HOST) . '>';
        $h[] = 'MIME-Version: 1.0';
        $h[] = 'X-Mailer: Protocolo-Lacerda-v8';
        if ($unsubUrl) {
            $h[] = 'List-Unsubscribe: <' . $unsubUrl . '>';
            $h[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }
        $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';

        $body  = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($text), 76, "\r\n");
        $body .= "\r\n--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($html), 76, "\r\n");
        $body .= "\r\n--$b--\r\n";

        return [$h, $body];
    }

    /* ---------------- mail() ---------------- */
    private function phpMailSend($to, $subject, $headers, $body)
    {
        $hh = [];
        foreach ($headers as $line) {
            if (stripos($line, 'To: ') === 0 || stripos($line, 'Subject: ') === 0) continue;
            $hh[] = $line;
        }
        $ok = @mail($to, $this->enc($subject), $body, implode("\r\n", $hh), '-f' . MAIL_FROM);
        if (!$ok) $this->lastError = 'funcao mail() falhou (host pode bloquear envio local)';
        return $ok;
    }

    /* ---------------- SMTP ---------------- */
    private function connect()
    {
        if ($this->sock) return true;

        $secure = strtolower(SMTP_SECURE);
        $host   = ($secure === 'ssl' ? 'ssl://' : '') . SMTP_HOST . ':' . SMTP_PORT;
        $ctx    = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);

        $this->sock = @stream_socket_client($host, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->sock) { $this->lastError = "Ligacao SMTP falhou: $errstr ($errno)"; $this->sock = null; return false; }
        stream_set_timeout($this->sock, 20);

        if (!$this->expect([220])) return false;
        $me = parse_url(SITE_URL, PHP_URL_HOST) ?: 'localhost';

        if (!$this->cmd("EHLO $me", [250])) { if (!$this->cmd("HELO $me", [250])) return false; }

        if ($secure === 'tls') {
            if (!$this->cmd('STARTTLS', [220])) return false;
            $ok = @stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT
                | (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT : 0));
            if (!$ok) { $this->lastError = 'STARTTLS falhou'; return false; }
            if (!$this->cmd("EHLO $me", [250])) return false;
        }

        if (SMTP_USER !== '') {
            if (!$this->cmd('AUTH LOGIN', [334]))                  return false;
            if (!$this->cmd(base64_encode(SMTP_USER), [334]))      return false;
            if (!$this->cmd(base64_encode(SMTP_PASS), [235]))      return false;
        }
        return true;
    }

    private function smtpSend($to, $headers, $body)
    {
        if (!$this->connect()) return false;

        if (!$this->cmd('MAIL FROM:<' . MAIL_FROM . '>', [250]))   { $this->reset(); return false; }
        if (!$this->cmd('RCPT TO:<' . $to . '>', [250, 251]))      { $this->reset(); return false; }
        if (!$this->cmd('DATA', [354]))                            { $this->reset(); return false; }

        $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $data = preg_replace('/^\./m', '..', $data);           // dot-stuffing
        $data = str_replace(["\r\n", "\n"], "\r\n", $data);

        fwrite($this->sock, $data . "\r\n.\r\n");
        if (!$this->expect([250])) { $this->reset(); return false; }
        return true;
    }

    private function reset() { @$this->cmd('RSET', [250]); }

    private function cmd($c, $codes)
    {
        fwrite($this->sock, $c . "\r\n");
        return $this->expect($codes);
    }

    private function expect($codes)
    {
        $resp = '';
        while ($line = fgets($this->sock, 1024)) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        $code = (int)substr(trim($resp), 0, 3);
        if (!in_array($code, $codes)) { $this->lastError = 'SMTP: ' . trim($resp); return false; }
        return true;
    }
}

/* =========================================================================
   TEMPLATE HTML DO EMAIL (estetica HUD, compativel com Gmail/Outlook)
   ========================================================================= */
function lc_email_html($titulo, $mensagem, $imgUrl, $linkUrl, $unsubUrl, $tag = 'NOVA MEMORIA')
{
    $msg = nl2br(htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8'));
    $tit = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
    $tag = htmlspecialchars($tag, ENT_QUOTES, 'UTF-8');
    $ano = date('Y');
    $site = htmlspecialchars(SITE_URL, ENT_QUOTES, 'UTF-8');

    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $tit . '</title></head>
<body style="margin:0;padding:0;background:#05070a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#05070a;padding:28px 12px;">
<tr><td align="center">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#0a0c10;border:1px solid #1a1f26;border-top:4px solid #00ffcc;">

    <tr><td style="padding:18px 26px;border-bottom:1px dashed #1a1f26;">
      <span style="font-family:\'Courier New\',monospace;font-size:10px;color:#00ffcc;letter-spacing:3px;">
      ' . htmlspecialchars(strtoupper(SITE_NAME)) . ' // TRANSMISSAO</span>
      <span style="float:right;font-family:\'Courier New\',monospace;font-size:10px;color:#3a4450;letter-spacing:2px;">' . date('d.m.Y') . '</span>
    </td></tr>

    <tr><td style="padding:26px 26px 0 26px;">
      <div style="display:inline-block;background:#ff3333;color:#fff;font-family:Arial,Helvetica,sans-serif;
      font-weight:900;font-size:10px;letter-spacing:3px;padding:6px 14px;">' . $tag . '</div>
    </td></tr>

    <tr><td style="padding:16px 26px 0 26px;">
      <h1 style="margin:0;font-family:Georgia,\'Times New Roman\',serif;font-style:italic;font-size:30px;line-height:1.2;color:#ffffff;">' . $tit . '</h1>
    </td></tr>

    ' . ($imgUrl ? '<tr><td style="padding:22px 26px 0 26px;">
      <a href="' . htmlspecialchars($linkUrl, ENT_QUOTES) . '" style="text-decoration:none;">
      <img src="' . htmlspecialchars($imgUrl, ENT_QUOTES) . '" width="548" alt="' . $tit . '"
      style="width:100%;max-width:548px;display:block;border:1px solid #1a1f26;"></a>
    </td></tr>' : '') . '

    <tr><td style="padding:22px 26px 0 26px;">
      <div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.7;color:#b9c3cf;">' . $msg . '</div>
    </td></tr>

    <tr><td style="padding:28px 26px 6px 26px;" align="center">
      <a href="' . htmlspecialchars($linkUrl, ENT_QUOTES) . '"
      style="display:inline-block;background:#00ffcc;color:#000000;text-decoration:none;font-family:Arial,Helvetica,sans-serif;
      font-weight:900;font-size:12px;letter-spacing:2px;padding:16px 34px;">VER NO PORTFOLIO &rsaquo;&rsaquo;</a>
    </td></tr>

    <tr><td style="padding:26px;">
      <div style="border-top:1px solid #1a1f26;padding-top:18px;font-family:\'Courier New\',monospace;font-size:10px;color:#3a4450;letter-spacing:1px;line-height:1.8;">
        ' . htmlspecialchars(OWNER_NAME) . ' // ' . $ano . '<br>
        <a href="' . $site . '" style="color:#3a4450;text-decoration:none;">' . $site . '</a><br>
        ' . ($unsubUrl ? '<a href="' . htmlspecialchars($unsubUrl, ENT_QUOTES) . '" style="color:#555;text-decoration:underline;">Cancelar estes avisos</a>' : '') . '
      </div>
    </td></tr>

  </table>
</td></tr></table></body></html>';
}

function lc_email_text($titulo, $mensagem, $linkUrl, $unsubUrl)
{
    return strtoupper(SITE_NAME) . " // NOVA MEMORIA\n\n" . $titulo . "\n\n" . $mensagem
        . "\n\nVer no portfolio: " . $linkUrl
        . ($unsubUrl ? "\n\nCancelar avisos: " . $unsubUrl : '');
}

function lc_unsub_url($token) { return rtrim(SITE_URL, '/') . '/unsubscribe.php?t=' . urlencode($token); }
