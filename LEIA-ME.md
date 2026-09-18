# PROTOCOLO LACERDA v8.0 — DEPLOY

Sobe **tudo** para a raiz do site (`public_html/` ou `www/`) e edita **um único ficheiro**: `config.php`.
Nada de SQL manual, nada de Composer, nada de PHPMailer. As tabelas novas nascem sozinhas no primeiro acesso.

---

## 1. Editar `config.php`

| Bloco | O que pôr |
|---|---|
| **1. Base de dados** | `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` — copia exatamente do teu `db.php` antigo. **É a tua base atual, não cries outra.** |
| **2. Site** | `SITE_URL` = endereço do site **sem barra no final** (ex.: `https://www.protocololacerda.com`). Isto é o que vai nos links dos emails. |
| **3. Admin** | `ADMIN_PASS` — troca já. A senha saiu do JavaScript, agora o login é no servidor. `CRON_KEY` = qualquer texto secreto teu. |
| **4. Email** | `MAIL_FROM` e os `SMTP_*`. Com Gmail: `SMTP_HOST=smtp.gmail.com`, `SMTP_PORT=587`, `SMTP_SECURE=tls`, `SMTP_USER` = teu gmail, `SMTP_PASS` = **senha de app de 16 dígitos** (não é a senha normal da conta). Se deixares o SMTP vazio ele tenta o `mail()` da hospedagem. |
| **5. IA** | `AI_API_KEY` (opcional). Com chave, a IA escreve o assunto e o texto do aviso. Sem chave, entra um texto padrão que funciona igual. |
| **7. PIX** | Já preenchido com os teus dados. |

---

## 2. Permissões

```
chmod 775 uploads
chmod 775 cache
chmod 775 cache/thumbs
```

Se a hospedagem for chata: `755` também serve, desde que o dono seja o utilizador do PHP.

---

## 3. A tua foto

Mantém na raiz do site o ficheiro:

```
WhatsApp Image 2026-01-20 at 16.41.47-Photoroom.png
```

É a foto do cabeçalho. Se mudares o nome, muda também na linha 461 do `index.php`.

---

## 4. Primeiro acesso

1. Abre `https://teusite.com/` → a grelha carrega com as capas reais (a primeira vez demora uns segundos porque está a buscar e a guardar as imagens).
2. Abre `https://teusite.com/admin.php` → ecrã de login HUD → entra com a `ADMIN_PASS`.
3. No painel, desce até **CENTRAL DE TRANSMISSÃO** e carrega em **IMPORTAR EMAILS DO BANCO**. Ele varre todas as tabelas da tua base à procura de emails válidos e enche a lista de inscritos sozinho.
4. Usa **ENVIAR TESTE** para o teu próprio email antes de disparar para toda a gente.

---

## 5. Como avisar os inscritos

**Automático:** ao guardar uma memória nova no admin, deixa marcado *"Avisar os inscritos por email depois de guardar"*. Ele leva-te direto para a Central de Transmissão já com o texto escrito.

**Manual:** Central de Transmissão → escolhe o projeto → **GERAR COM IA** → **PRÉ-VISUALIZAR** → **TRANSMITIR**. O envio vai em lotes de 8 com barra de progresso, por isso não há timeout mesmo com muitos inscritos.

**Piloto automático (opcional):** no cPanel, cron job de 30 em 30 minutos:

```
*/30 * * * * curl -s "https://teusite.com/cron_notify.php?key=A_TUA_CRON_KEY" > /dev/null
```

Ou, se tiveres PHP na linha de comandos:

```
*/30 * * * * php /home/utilizador/public_html/cron_notify.php
```

Assim qualquer publicação nova é anunciada sozinha, sem tocares em nada.

---

## 6. Se uma capa não aparecer

O banner rosa "VER NO INSTAGRAM" acabou. Agora o `thumb.php` vai buscar a imagem real e guarda-a em cache. Mas se um post estiver **privado** ou o Instagram bloquear:

1. Admin → edita a memória → campo **CAPA PERSONALIZADA** → cola o link direto de uma imagem.
2. Carrega em **LIMPAR CACHE DE CAPAS** no topo do painel.

Enquanto isso, o cartão mostra um placeholder escuro da estética HUD — nunca um banner colorido.

---

## 7. Ficheiros

| Ficheiro | Para que serve |
|---|---|
| `config.php` | **o único que editas** |
| `index.php` | o portfólio (layout intacto, 3 cartões por linha) |
| `admin.php` | painel + dashboard + Central de Transmissão |
| `thumb.php` | motor de capas reais com cache |
| `db.php` | ligação + migração automática da base |
| `auth.php` | login do admin no servidor |
| `mailer.php` | cliente SMTP próprio |
| `newsletter_send.php` | importar / adicionar / enviar campanhas |
| `subscribe.php` / `unsubscribe.php` | inscrição no rodapé e cancelamento |
| `ai.php` / `ai_lib.php` | redator automático do aviso |
| `cron_notify.php` | piloto automático |
| `api.php` | `action=save`, `action=feed`, `action=stats` |
| `compat.php` | remendos para hospedagens sem mbstring |
| `.htaccess` | protege os ficheiros internos |
| `uploads/` `cache/` | deixa ficar, precisam de escrita |

---

## 8. Modo de manutenção

Continua igual: o botão no admin cria o `maintenance.lock`. Enquanto o ficheiro existir, o `index.php` mostra o ecrã de manutenção logo na primeira linha. Apaga o ficheiro (ou carrega no botão outra vez) para voltar ao ar.
