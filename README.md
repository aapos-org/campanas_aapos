# Campañas AAPOS

Plataforma interna de email marketing: audiencias, campañas, reportes y migración desde Mailchimp.

> **Estado:** Fase 3 — migración de Mailchimp (extracción cifrada, ensayo en seco, carga y verificación) y Módulo 2 (formularios con doble opt-in, preferencias y baja en un clic). Fases anteriores: conexiones de envío y Módulo 1.
> Las decisiones de arquitectura están en [`docs/DECISIONES.md`](docs/DECISIONES.md).

## Stack

| Capa     | Tecnología                                                                                        |
| -------- | ------------------------------------------------------------------------------------------------- |
| Backend  | PHP 8.4, Laravel 13, Fortify (login + 2FA), spatie/laravel-permission, spatie/laravel-activitylog |
| Frontend | Inertia 3 + Vue 3 + TypeScript, Tailwind CSS 4, componentes shadcn-vue                            |
| Datos    | PostgreSQL 18, Redis (colas, caché, sesiones)                                                     |
| Colas    | Laravel Horizon                                                                                   |
| Calidad  | Pest, Larastan (nivel 8), Pint, vue-tsc, Vite+ lint/format, `composer audit`                      |

## Desarrollo local

Requisitos: **Docker** (Docker Desktop en macOS). No hace falta PHP ni PostgreSQL instalados en el equipo.

```bash
cp .env.example .env
```

```bash
docker run --rm -v "$PWD":/app -w /app composer:latest composer install --ignore-platform-req=ext-*
```

```bash
./vendor/bin/sail up -d
```

```bash
./vendor/bin/sail artisan key:generate && ./vendor/bin/sail artisan migrate --seed && ./vendor/bin/sail artisan storage:link
```

```bash
./vendor/bin/sail npm ci && ./vendor/bin/sail npm run build
```

Abre <http://localhost:8080>. Cuentas de demostración (contraseña `password`, solo entorno local):

| Correo                 | Rol                                                |
| ---------------------- | -------------------------------------------------- |
| `admin@campanas.test`  | Administrador (se le pedirá activar 2FA al entrar) |
| `editor@campanas.test` | Editor                                             |
| `lector@campanas.test` | Solo lectura                                       |

Servicios auxiliares:

| Servicio                              | URL / puerto                                              |
| ------------------------------------- | --------------------------------------------------------- |
| Aplicación                            | <http://localhost:8080>                                   |
| Mailpit (correos de prueba)           | <http://localhost:8025>                                   |
| Horizon (colas, solo administradores) | <http://localhost:8080/horizon>                           |
| PostgreSQL                            | `localhost:54320` (usuario `sail`, contraseña `password`) |
| Redis                                 | `localhost:63790`                                         |

`sail up -d` también arranca dos contenedores de fondo con la misma imagen de la aplicación:

- **`horizon`**: procesa las colas (envíos de campañas, importaciones, webhooks).
- **`scheduler`**: ejecuta `schedule:work` (campañas programadas, decisión A/B, automatizaciones y métricas de Horizon).

Ambos se reinician solos si fallan o si Docker se reinicia (`restart: unless-stopped`). Horizon no recarga el código PHP: después de cambiarlo, reinícialo con:

```bash
./vendor/bin/sail restart horizon
```

Para ver qué están haciendo:

```bash
./vendor/bin/sail logs -f horizon scheduler
```

Para desarrollo con recarga en caliente del frontend usa `./vendor/bin/sail npm run dev` (Vite en el puerto 5174). No ejecutes `sail artisan horizon` ni `schedule:work` a mano: ya corren en sus contenedores, y un segundo programador despacharía tareas por duplicado.

### Probar envíos reales desde tu equipo

Las imágenes de los correos, el píxel de apertura, los enlaces rastreados y el de baja apuntan a `APP_URL`. Con `http://localhost:8080` los destinatarios no ven las imágenes y no se registran aperturas ni clics (el checklist de envío lo avisa). Para probar con buzones reales:

1. Expón la app con un túnel **sin página de aviso** y pon su dirección en `APP_URL` (y `TRUSTED_PROXIES=*`). El plan gratuito de ngrok muestra su aviso (ERR_NGROK_6024) a los navegadores y al proxy de imágenes de Gmail, así que las imágenes y las aperturas no llegan; sí sirve un plan de pago de ngrok o un túnel rápido de Cloudflare (`cloudflared tunnel --url http://localhost:8080`).
2. Reinicia los procesos de fondo para que lean la nueva dirección:

```bash
./vendor/bin/sail restart horizon scheduler
```

Entregas, rebotes y quejas de spam solo llegan por los webhooks de ElasticEmail: con una conexión de Gmail esas tarjetas quedan en 0.

## Calidad y pruebas

Todo el flujo de calidad (el mismo que corre GitHub Actions en cada PR):

```bash
./vendor/bin/sail composer ci
```

Incluye Pint, Larastan, lint y formato del frontend, verificación de tipos TypeScript, la suite de Pest (sobre PostgreSQL, base `testing`) y `composer audit`.

Solo las pruebas:

```bash
./vendor/bin/sail artisan test
```

## Conexiones de envío

| Tipo                  | Uso           | Requisitos                                                                                                                                       |
| --------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| ElasticEmail (API v4) | Envíos reales | Clave de API con permisos de envío por HTTP, ver cuenta y ver ajustes; dominio con SPF, DKIM y DMARC                                             |
| Gmail (SMTP)          | Pruebas       | Verificación en dos pasos y contraseña de aplicación                                                                                             |
| Gmail (OAuth)         | Pruebas       | `GOOGLE_CLIENT_ID` y `GOOGLE_CLIENT_SECRET` (app OAuth interna de Workspace); URI de redirección `https://<dominio>/connections/google/callback` |

Gmail limita los envíos diarios; la aplicación lleva la cuenta por conexión y no supera el límite configurado.

Las importaciones se procesan en la cola `imports` (Horizon, supervisor `supervisor-imports`). En desarrollo las procesa el contenedor `horizon` que arranca con `sail up -d`.

## Migración desde Mailchimp

Guía paso a paso en [`docs/MIGRACION.md`](docs/MIGRACION.md): `mailchimp:extract` → `mailchimp:load --dry-run` → `mailchimp:load` → `mailchimp:verify`.

## Formularios públicos

Cada formulario tiene una página alojada (`/f/{código}`) y códigos para insertar (JavaScript, iframe o HTML). Para el captcha opcional configura `TURNSTILE_SITE_KEY` y `TURNSTILE_SECRET_KEY` (Cloudflare Turnstile). Los correos de confirmación salen por la conexión de envío predeterminada.

## Segmentos, pruebas A/B y automatizaciones

- **Segmentos** (_Contactos → Segmentos_): grupos dinámicos por etiquetas, campos, estado, fecha de alta y actividad en campañas, con conteo en vivo. Una campaña puede dirigirse a un segmento de su audiencia.
- **Pruebas A/B** (paso _Configuración_ de la campaña): asunto, remitente o contenido; se envía una muestra, y tras la espera la versión ganadora va al resto (`campaigns:decide-ab`).
- **Automatizaciones** (_Campañas → Automatizaciones_): disparadores «se suscribe», «se agrega una etiqueta» y «fecha de un campo», con pasos de correo, espera, etiquetas y condiciones. Las ejecuta `automations:run` cada minuto.

Ambos comandos los corre el _scheduler_ (`php artisan schedule:run` cada minuto en cron) y requieren Horizon activo.

## API, webhooks salientes y límites

- **API REST** `/api/v1` con tokens por permisos (_Administración → API_) y documentación OpenAPI en `/docs/api`. Detalles en `docs/API.md`.
- **Webhooks salientes** firmados (_Administración → Webhooks salientes_).
- **Límites de uso** (contactos, envíos por mes, tope diario por conexión) en _Administración → Organización_; consumo en la página _Uso_ del menú. Estructura multi-tenant en `docs/MULTITENANT.md`.

## Primer administrador en un servidor nuevo

No existe registro público: los usuarios los invita un administrador. En una instalación nueva:

```bash
php artisan migrate --force && php artisan db:seed --force
```

```bash
php artisan app:create-admin admin@tu-dominio.org --name="Nombre Apellido"
```

El comando crea la organización si no existe, asigna el rol de administrador y muestra un enlace de un solo uso para definir la contraseña. Al entrar, se exigirá activar la verificación en dos pasos.

## Seguridad (resumen)

- Inicio de sesión con límite de intentos: 5/min por correo+IP, **bloqueo de 15 min** tras 10 fallos por cuenta, 30/min por IP.
- 2FA (TOTP) obligatoria para administradores; códigos de recuperación.
- Roles: Administrador, Editor, Solo lectura (permisos en `app/Enums`).
- Content-Security-Policy estricta con _nonce_ (sin `unsafe-inline` ni `unsafe-eval` en scripts) y cabeceras de endurecimiento.
- Registro de auditoría (`audit_logs`) de accesos, cambios de usuarios y 2FA; visible en **Administración → Auditoría**.
- Todas las tablas principales llevan `organization_id` con _scope_ global (preparado para multi-tenant).

## Despliegue

La guía de despliegue en Debian 13 con Apache + PHP-FPM, Supervisor y respaldos se entrega en la Fase 7 (`docs/DESPLIEGUE.md`).
