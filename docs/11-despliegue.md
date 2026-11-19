# Centrodrogas — Despliegue

**Documento:** 11 · **Versión:** 1.1 · **Fecha:** 19 de noviembre de 2026 · *v1.1: lo que encontró la revisión de seguridad (php-fpm solo local, credenciales de migración solo en `migrar`, compuerta por la rama `produccion`, código de solo lectura)*
**Depende de:** 03 — Arquitectura (§12, despliegue e integración continua)
**Para:** quien despliega y opera el servidor.

Decisiones del propietario (19 de noviembre de 2026): Dokploy en el VPS, como los otros proyectos; la aplicación como *Compose* desde el repositorio; MySQL como servicio de base de datos de Dokploy, aparte; el subdominio `centrodrogas.manuelcardenas.online` (registro A → `2.25.154.18`, ya resuelve); el correo, antes de la demo. Lo primero que sale es el **panel para el personal**: la tienda abre al público en el sprint 4, y hasta entonces nada se indexa en los buscadores.

---

## 1. Qué corre

```
Internet ─► Traefik (Dokploy, HTTPS con Let's Encrypt)
              │
              ▼  centrodrogas.manuelcardenas.online → app:8080
   ┌──────────────── compose «centrodrogas» (rama produccion) ────────────────┐
   │ migrar     corre una vez por despliegue y termina: migra y siembra         │
   │ app        nginx + php-fpm 8.2 (php-fpm solo escucha dentro del contenedor)│
   │ worker     queue:work (la importación del INVIMA)                          │
   │ scheduler  schedule:work (la importación del día 5)                        │
   │            volumen compartido: storage/app (el archivo del INVIMA)         │
   └───────────────────────────────┬──────────────────────────────────────────┘
                                   ▼ red interna (dokploy-network)
                        MySQL 8.4 (servicio de Dokploy, aparte)
```

- **Una imagen, cuatro papeles** (`Dockerfile`, `docker/arrancar.sh`). `migrar` migra con el usuario que migra y siembra lo base (droguería, roles, categorías: idempotente). La app, el worker y el programador arrancan solo si `migrar` terminó bien: si una migración falla, el despliegue se detiene y los contenedores anteriores siguen sirviendo.
- **Solo `migrar` tiene las credenciales del usuario que migra.** Los otros tres las reciben vacías: si la app tuviera una falla, no alcanzaría los triggers de lo inmutable ni la bitácora.
- **El código es de solo lectura** dentro del contenedor (de root), y nginx solo ejecuta `index.php`: una falla que permitiera escribir un archivo no deja un PHP ejecutable.
- **php-fpm escucha solo en `127.0.0.1`**: ningún otro contenedor de la red de Dokploy (los otros proyectos incluidos) puede mandarle peticiones.
- **La base de datos no está en el compose:** un despliegue nunca la toca, y sus copias se programan en Dokploy.
- **Cola, caché y sesiones van en la base de datos** (`database`): sin Redis por ahora.
- **Los logs van a la salida estándar** y Docker los rota (10 MB × 5 por servicio). Sin log de accesos: llevaría las búsquedas.

## 2. Una sola vez

### 2.1 El DNS

Hecho: registro **A** `centrodrogas` → `2.25.154.18` (TTL 3600). Resuelve.

### 2.2 La base de datos

En Dokploy, dentro de un proyecto nuevo **Centrodrogas**: *Create Service → Database → MySQL*.

| Campo | Valor |
|---|---|
| Imagen | `mysql:8.4` |
| Base de datos | `centrodrogas` |
| Clave de root | larga, generada (`openssl rand -hex 32`); se guarda en el gestor de contraseñas y **no va a la aplicación** |
| Puerto externo | **ninguno**: solo la red interna |
| Comando / argumentos (avanzado) | `--log-bin-trust-function-creators=1` |

El argumento permite crear los triggers sin el privilegio SUPER (sin él, `migrate` falla con el error 1419). Al arrancar, en la terminal del servicio MySQL (*Docker Terminal*, `mysql -u root -p`), crear los dos usuarios (doc 03 §6.5, pendiente 7) y quitar el que creó Dokploy, que tiene todos los permisos y nadie usa:

```sql
-- El que migra: crea y cambia tablas y triggers. Solo lo usa el servicio `migrar`.
CREATE USER 'centrodrogas_migrador'@'%' IDENTIFIED BY 'clave-generada-1';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER
  ON centrodrogas.* TO 'centrodrogas_migrador'@'%';

-- El de la aplicación: solo lee y escribe datos. No crea ni borra tablas, y los
-- triggers impiden corregir o borrar lo inmutable.
CREATE USER 'centrodrogas_app'@'%' IDENTIFIED BY 'clave-generada-2';
GRANT SELECT, INSERT, UPDATE, DELETE ON centrodrogas.* TO 'centrodrogas_app'@'%';

-- El que creó Dokploy al crear el servicio (su nombre está en la ficha del servicio):
DROP USER 'el-usuario-de-dokploy'@'%';
```

**Las claves, siempre con `openssl rand -hex 32`**: sin `$` ni comillas, que el compose interpretaría.

**Copias de seguridad:** *Backups* del servicio → un destino S3 (Backblaze B2 o Cloudflare R2 tienen plan gratuito) y una copia diaria a las 3:00 a. m. con retención de 30 días. **Antes de que el regente empiece a clasificar el maestro:** su trabajo y las actas no se pueden perder. Probar una restauración una vez.

### 2.3 La red de confianza

Traefik llega a la app por la red `dokploy-network`. Solo esa red debe poder decir cuál es la IP del cliente (`X-Forwarded-For`): confiar en todos los rangos privados dejaría que otro contenedor inventara IPs y se saltara el límite de intentos de ingreso. En el servidor (terminal de Dokploy, *Settings → Server → Terminal*, o por SSH):

```sh
docker network inspect dokploy-network --format '{{(index .IPAM.Config 0).Subnet}}'
```

Esa subred (por ejemplo `10.0.1.0/24`) es `PROXIES_DE_CONFIANZA`.

### 2.4 La aplicación

*Create Service → Compose*, desde el repositorio de GitHub (con la integración de GitHub de Dokploy, porque es privado), **rama `produccion`**, archivo `./docker-compose.yml`, **autodeploy encendido**. A `produccion` solo llega lo que pasó el CI (§3): Dokploy despliega cada vez que el CI la mueve.

**Domains:** servicio `app`, puerto `8080`, host `centrodrogas.manuelcardenas.online`, HTTPS con Let's Encrypt.

**Environment** (Dokploy lo escribe en el `.env` junto al compose; nunca entra en la imagen ni en git):

```dotenv
APP_NAME=Centrodrogas
APP_ENV=production
APP_KEY=                       # php artisan key:generate --show (en local), una vez; no cambiarla nunca
APP_DEBUG=false
APP_URL=https://centrodrogas.manuelcardenas.online
APP_LOCALE=es
APP_FALLBACK_LOCALE=es

SITIO_INDEXABLE=false           # true cuando la tienda abra (sprint 4)
PROXIES_DE_CONFIANZA=           # la subred de dokploy-network (§2.3), no todos los rangos privados
LOG_CHANNEL=stderr
LOG_LEVEL=info

DB_CONNECTION=mysql
DB_HOST=                        # el nombre interno del servicio MySQL («Internal Host» en Dokploy)
DB_PORT=3306
DB_DATABASE=centrodrogas
DB_USERNAME=centrodrogas_app
DB_PASSWORD=                    # clave-generada-2
DB_MIGRACION_USUARIO=centrodrogas_migrador
DB_MIGRACION_CLAVE=             # clave-generada-1 (solo la recibe el servicio migrar)

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=300        # por encima de los 280 s de la importación del INVIMA
CACHE_STORE=database
FILESYSTEM_DISK=local
MAIL_MAILER=log                 # sin correo todavía: la recuperación por correo queda apagada (§4)

IDENTIDAD_CLAVE_HUELLA=         # openssl rand -hex 32, una vez; cambiarla obliga a recalcular las huellas

# Obligatorios: sin razón social ni NIT, `migrar` falla y no hay despliegue.
DROGUERIA_NOMBRE=Centrodrogas
DROGUERIA_RAZON_SOCIAL=
DROGUERIA_NIT=
DROGUERIA_DIRECCION=
DROGUERIA_TELEFONO=
DROGUERIA_WHATSAPP=
DROGUERIA_EMAIL=
DROGUERIA_CIUDAD=Florencia
DROGUERIA_DEPARTAMENTO=Caquetá
DROGUERIA_URL_ETS=
```

`APP_KEY` e `IDENTIDAD_CLAVE_HUELLA` cifran y firman datos: si se pierden, lo cifrado no se recupera. Guardarlas también fuera del servidor (un gestor de contraseñas).

## 3. Cada despliegue

1. Merge (o avance) a `main` y push.
2. El CI corre el formato, la suite completa en MySQL 8.4, la auditoría de dependencias de producción y la construcción de la imagen. **Si algo falla, no se despliega.**
3. Si todo pasa, el job «Pasar a producción» empuja **ese mismo commit** a la rama `produccion`. Dokploy la despliega: construye la imagen, corre `migrar` y, si terminó bien, reinicia la app, el worker y el programador. El worker tiene 5 minutos para terminar la importación en curso antes de detenerse.
4. **Si el cambio trae migraciones:** antes de avanzar `main`, una copia manual de la base en Dokploy (*Backups → Run manual backup*). La copia diaria puede tener casi un día.
5. Mirar los logs del servicio `migrar` (la salida de `migrate`, sin errores) y luego los de `app`.

## 4. La primera vez, después de desplegar

En la terminal del servicio **app** (*Docker Terminal*), como el usuario de la aplicación:

```sh
# La cuenta del administrador: pide los datos y la contraseña sin eco.
su-exec www-data php artisan identidad:crear-administrador

# El maestro del INVIMA: descarga el listado y lo manda a la cola (lo procesa el worker).
su-exec www-data php artisan catalogo:importar-maestro
```

Después, en el panel: entrar con el administrador, configurar los dos pasos (obligatorio) y revisar en «Avisos del INVIMA» que la importación quedó registrada.

**Si alguien olvida la contraseña:** mientras no haya correo, la recuperación por enlace está apagada (el ingreso dice que se le pida al administrador). Se restablece en la terminal del servicio app, que cierra sus sesiones abiertas y deja constancia:

```sh
su-exec www-data php artisan identidad:restablecer-contrasena --email=correo@de.la.cuenta
```

## 5. Verificar

| Qué | Cómo | Esperado |
|---|---|---|
| Salud | `https://centrodrogas.manuelcardenas.online/up` | 200 |
| HTTPS | `http://…` | redirige a `https://` (Traefik) |
| Cabeceras | `curl -sI https://…/up` | `Strict-Transport-Security`, `X-Frame-Options: DENY`, `X-Robots-Tag: noindex, nofollow` |
| Buscadores | `https://…/robots.txt` | `Disallow: /` |
| Solo `index.php` | `https://…/cualquier.php` | 404 |
| php-fpm aislado | terminal de app: `netstat -tln` | `127.0.0.1:9000`, nunca `0.0.0.0:9000` ni `:::9000` |
| Sin claves de migración | terminal de app: `env \| grep DB_MIGRACION` | vacías |
| La IP real | entrar al panel y mirar la bitácora del ingreso | la IP del celular o del computador, no una de la red interna |
| La cola | logs del servicio `worker` tras importar el maestro | «Importación del maestro INVIMA terminada» con los conteos |
| El programador | terminal de `scheduler`: `su-exec www-data php artisan schedule:list` | `catalogo:importar-maestro` el día 5 a las 2:00 |
| Sin datos en el log | un error de base de datos | «Error de base de datos» con el SQL con `?`, sin valores |
| Copias | *Backups* del servicio MySQL | una copia hecha y una restauración probada |

## 6. Volver atrás

Dokploy no guarda imágenes anteriores de un compose: cada despliegue construye de nuevo. Para deshacer un despliegue, **revertir el commit en `main` y hacer push**: el CI prueba la reversión y la pasa a `produccion`. Si el despliegue que se deshace traía migraciones, la reversión del código no las deshace: restaurar la copia manual del paso 3.4, o corregir hacia adelante con una migración nueva, que casi siempre es lo más sano.

## 7. Pendientes

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | **Correo:** un servicio SMTP (Brevo, Resend) con el dominio verificado; con `MAIL_MAILER` distinto de `log`, la recuperación por enlace se enciende sola | Antes de la demo | Propietario |
| 2 | **PHP 8.2 deja de recibir parches de seguridad el 31 de diciembre de 2026.** Pasar a 8.3 o 8.4 en desarrollo, CI e imagen a la vez (ADR-01: producción usa la de desarrollo) | Sprint 3, antes de fin de año | — |
| 3 | **Retención de la bitácora** (doc 03 §6.2 pendiente 1): cuánto se guarda y cómo se purga; también de los logs de Docker | Antes de clientes | Asesoría legal |
| 4 | **CSP de scripts** con nonce: hoy las cabeceras cubren marcos, formularios y objetos, no los scripts en línea de Livewire y Alpine | Con la tienda (sprint 4) | — |
| 5 | **Monitoreo:** un aviso si `/up` deja de responder (Uptime Kuma en el mismo Dokploy, o uno externo) y si fallan los jobs | Antes de clientes | — |
| 6 | `failed_jobs` guarda el texto completo de la excepción de un job que falla (puede llevar el SQL con valores). Está en la base, con los mismos controles que los datos, no en los logs; revisarlo con la retención | Con el #3 | — |
| 7 | El dominio propio de la droguería, si lo compra: se agrega en *Domains* y se cambia `APP_URL`, sin perder datos | Cuando lo compre | Propietario |
