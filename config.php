<?php
/**
 * PROTOCOLO LACERDA v8.0 // CONFIGURACAO CENTRAL
 * >>> ESTE E O UNICO FICHEIRO QUE PRECISAS DE EDITAR ANTES DO DEPLOY <<<
 */

/* ============ 1. BASE DE DADOS (copiado do db.php antigo do htdocs) ============ */
define('DB_HOST',    'sql204.infinityfree.com');
define('DB_NAME',    'if0_40949511_portfolio_db');
define('DB_USER',    'if0_40949511');
define('DB_PASS',    'Gdml22052007');
define('DB_CHARSET', 'utf8mb4');

/* ============ 2. SITE ============ */
define('SITE_URL',   'https://portifolio-gabriel.42web.io');
define('SITE_NAME',  'portifolio de gabriel');
define('OWNER_NAME', 'Gabriel de Morais Lacerda');
define('TIMEZONE',   'America/Fortaleza');

/* ============ 3. ADMIN (login agora e no servidor, nao mais no JavaScript) ============ */
define('ADMIN_PASS',   'Gddml22052007$');   // <<< TROCA ISTO DEPOIS DO PRIMEIRO LOGIN
define('SESSION_NAME', 'lacerda_sys');
define('CRON_KEY',     'O-GFaKcJlj-oosIZ_JrCdI5u39LRhGQt'); // usada pelo cron_notify.php — não partilhes este valor

/* ============ 4. EMAIL / NEWSLETTER ============ */
// MAIL_METHOD: 'auto' (usa SMTP se estiver configurado, senao usa mail()), 'smtp' ou 'mail'
define('MAIL_METHOD',   'auto');
define('MAIL_FROM',     'gabrieldemoraislacerda@gmail.com');
define('MAIL_FROM_NAME','Gabriel Lacerda');
define('MAIL_REPLY_TO', 'gabrieldemoraislacerda@gmail.com');

// SMTP (Gmail)
define('SMTP_HOST',   'smtp.gmail.com');
define('SMTP_PORT',   587);
define('SMTP_USER',   'gabrieldemoraislacerda@gmail.com');
define('SMTP_PASS',   'escpimwbyorlblas'); // senha de app (16 dígitos, sem espaços)
define('SMTP_SECURE', 'tls');   // tls | ssl | none

define('MAIL_BATCH',  8);       // emails enviados por requisicao (evita timeout na hospedagem)
define('MAIL_SLEEP',  0);       // micro-pausa entre emails, em segundos (0 = sem pausa)

/* ============ 5. IA (opcional - gera o texto do aviso automaticamente) ============ */
define('AI_ENABLED', true);
define('AI_API_KEY', '');                 // chave da Anthropic (sk-ant-...). Vazio = usa texto padrao
define('AI_MODEL',   'claude-sonnet-5');  // modelo usado para escrever o aviso

/* ============ 6. THUMBNAILS / CAPAS ============ */
define('THUMB_TTL',        60 * 60 * 24 * 30); // 30 dias de cache
define('THUMB_FAIL_TTL',   60 * 30);           // 30 min antes de tentar de novo se falhar
define('THUMB_MAX_WIDTH',  1200);
define('IG_OEMBED_TOKEN',  ''); // opcional: token oEmbed do Facebook (deixa vazio que o scraper resolve)

/* ============ 7. PIX (botao apoiar meu cafe) ============ */
define('PIX_KEY',       '06051684310');
define('PIX_NAME',      'GABRIEL DE MORAIS LACERDA');
define('PIX_CITY',      'JOAO PESSOA');
define('WHATSAPP_NUM',  '5588999608067');

date_default_timezone_set(TIMEZONE);
