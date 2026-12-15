# chat-whatsapp

Asistente IA de atención al cliente 24/7 sobre WhatsApp (caso inicial: pedidos de restaurante).
El plan completo está en [PLAN.md](PLAN.md).

```
chat-whatsapp/
  PLAN.md      plan del proyecto
  backend/     Symfony 7.4 (PHP 8.5.13): núcleo (src/Core) + adaptador de WhatsApp (src/Channel/WhatsApp)
  web/         (fase 6) Next.js con JavaScript y SCSS
```

## Estado: fase 0

Funciona el circuito completo con un **motor de eco**: WhatsApp → webhook (con verificación de firma) →
núcleo → respuesta por la Cloud API. En la fase 1 el eco se sustituye por la IA.

## 1. Requisitos de tu máquina

- PHP 8.5.13 o superior con las extensiones `ctype`, `iconv`, `intl` y `curl`.
  En tu PHP están instaladas `iconv` e `intl` pero **desactivadas**: quita el `;` de estas líneas en
  `/etc/php/php.ini`:
  ```
  extension=iconv
  extension=intl
  ```
- Para la fase 1 (base de datos): el paquete `php-pgsql` y activar `extension=pdo_pgsql`.
- Docker, para PostgreSQL y Redis (`backend/compose.yaml`).
- Un túnel HTTPS para que Meta llegue a tu máquina: `cloudflared` o `ngrok`.
- Opcional: [Symfony CLI](https://symfony.com/download) (`symfony serve`).

## 2. Configurar Meta (lo haces tú, una vez)

1. Entra en [developers.facebook.com](https://developers.facebook.com/), crea una app de tipo **Business** y añade
   el producto **WhatsApp**. Meta te da un **número de prueba**.
2. En *WhatsApp > API Setup*: registra hasta 5 números destinatarios (el tuyo) y copia el **token de acceso
   temporal** (dura 24 h).
3. En *Configuración de la app > Básica*: copia el **App Secret**.
4. Crea `backend/.env.local` (no se sube a git) con:
   ```
   WHATSAPP_VERIFY_TOKEN=una-frase-que-tu-inventes
   WHATSAPP_APP_SECRET=el-app-secret
   WHATSAPP_ACCESS_TOKEN=el-token-de-acceso
   ```
5. Arranca el servidor y el túnel:
   ```
   cd backend
   php -S 127.0.0.1:8000 -t public      # o: symfony serve
   cloudflared tunnel --url http://127.0.0.1:8000
   ```
6. En *WhatsApp > Configuration > Webhook*: URL `https://<tu-tunel>/webhook/whatsapp`, *Verify token* = el mismo
   `WHATSAPP_VERIFY_TOKEN`. Pulsa *Verificar y guardar* y suscríbete al campo **messages**.
7. Escribe al número de prueba desde tu WhatsApp: debería responderte `Eco: <tu mensaje>`.

Si algo falla, mira `backend/var/log/dev.log`.

## 3. Tests

```
cd backend
php bin/phpunit
```

Los tests nunca llaman a Meta: `tests/Support/GraphApiRecorder.php` simula la Graph API.
