# Centrodrogas — Despliegue

**Documento:** 11 · **Versión:** 1.2 · **Fecha:** 19 de noviembre de 2026 · *v1.2: lo que se encontró al desplegar (MySQL con *Command* vacío, el nginx del sistema delante en vez de Traefik, datos de la droguería pendientes)* · *v1.1: lo que encontró la revisión de seguridad (php-fpm solo local, credenciales de migración solo en `migrar`, compuerta por la rama `produccion`, código de solo lectura)*
**Depende de:** 03 — Arquitectura (§12, despliegue e integración continua)
**Para:** quien despliega y opera el servidor.

Decisiones del propietario (19 de noviembre de 2026): Dokploy en el VPS, como los otros proyectos; la aplicación como *Compose* desde el repositorio; MySQL como servicio de base de datos de Dokploy, aparte; el subdominio `centrodrogas.manuelcardenas.online` (registro A → `2.25.154.18`, ya resuelve); el correo, antes de la demo. Lo primero que sale es el **panel para el personal**: la tienda abre al público en el sprint 4, y hasta entonces nada se indexa en los buscadores.

**Estado (19-11-2026): desplegado.** `https://centrodrogas.manuelcardenas.online` responde con HTTPS y las cabeceras de §5; la app ve la IP real del cliente (comprobado con la sesión del administrador); administrador #1 creado con los dos pasos; maestro del INVIMA importado (36 973 registros en 23 s, 2 022 institucionales excluidos, ninguna fila omitida). Copias diarias cifradas en Backblaze B2, con la restauración probada (§2.6, 22-11-2026). Falta: los pendientes de §7. El cierre de puertos y el reinicio del servidor por el kernel nuevo los hace Sebastián, que administra el VPS (§7 #9).

---

## 1. Qué corre

```
Internet ─► nginx del VPS (80/443, HTTPS con certbot; el mismo de los otros proyectos)
              │
              ▼  centrodrogas.manuelcardenas.online → 127.0.0.1:9180 → app:8080
              (sin pasar por el Traefik de Dokploy: ver §2.3)
   ┌──────────────── compose «centrodrogas» (rama produccion) ────────────────┐
   │ migrar     corre una vez por despliegue y termina: migra y siembra         │
   │ app        nginx + php-fpm 8.4 (php-fpm solo escucha dentro del contenedor)│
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
| *Advanced → Command* | **vacío** |
| *Advanced → Arguments* | una sola fila: `--log-bin-trust-function-creators=1` |

Dokploy pasa *Command* como el `ENTRYPOINT` del contenedor (partido por espacios) y *Arguments* como su `CMD`. Con *Command* vacío queda el script de entrada de la imagen, que al ver un argumento que empieza por `-` lo antepone con `mysqld`. Con algo en *Command* (la opción, o un espacio de más) el contenedor sale con el código 127 y se reinicia sin parar. El argumento permite crear los triggers sin el privilegio SUPER (sin él, `migrate` falla con el error 1419). Al arrancar, en la terminal del servicio MySQL (*Docker Terminal*, `mysql -u root -p`), crear los dos usuarios (doc 03 §6.5, pendiente 7) y quitar el que creó Dokploy, que tiene todos los permisos y nadie usa:

```sql
-- Primero, que el argumento llegó: debe dar 1.
SELECT @@log_bin_trust_function_creators;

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

**Copias de seguridad:** en este VPS van desde el servidor (§2.6): la cuenta de Dokploy no puede crear destinos S3. Con una cuenta que sí pueda: *Backups* del servicio → un destino S3 (Backblaze B2 o Cloudflare R2 tienen plan gratuito) y una copia diaria a las 3:00 a. m. con retención de 30 días. **Antes de que el regente empiece a clasificar el maestro:** su trabajo y las actas no se pueden perder. Probar una restauración una vez.

### 2.3 Quién llega a la app, y la IP del cliente

**En este VPS, los puertos 80 y 443 son de un nginx del sistema** (Ubuntu, con certbot), que atiende todos los sitios del servidor. El Traefik de Dokploy está detrás, en `9080`/`9443`, y los otros proyectos le llegan con `proxy_pass http://127.0.0.1:9080`. **Centrodrogas no pasa por Traefik:** Traefik no confía en el nginx del sistema, así que reescribiría `X-Forwarded-For` (todos los clientes tendrían la misma IP: el límite de intentos de ingreso bloquearía a todos a la vez, y la bitácora no diría desde dónde) y `X-Forwarded-Proto` (Laravel creería que es `http` y armaría enlaces sin HTTPS). Cambiar la configuración de Traefik tocaría los sitios de los demás.

Por eso el compose publica la app **solo en `127.0.0.1:9180`** (variable `PUERTO_LOCAL` si hiciera falta otro), y el nginx del sistema le pasa las peticiones ahí, con el HTTPS y las cabeceras que fija él mismo (§2.5). A ese puerto solo llega el propio servidor: Docker lo conecta con la app desde la puerta de enlace de `docker_gwbridge`, y esa es la única dirección de la que la app acepta `X-Forwarded-*`:

```sh
docker network inspect docker_gwbridge --format '{{(index .IPAM.Config 0).Gateway}}'
```

**En este servidor (19-11-2026): `172.16.8.1`** → `PROXIES_DE_CONFIANZA=172.16.8.1`. Confiar en todos los rangos privados dejaría que otro contenedor inventara IPs y se saltara el límite de intentos. Se comprueba con la bitácora (§5, «La IP real»).

Sin terminal del servidor, la puerta de enlace se lee desde la terminal de cualquier contenedor de Dokploy: `cat /proc/net/route`, la fila de `eth1` con destino `00000000` (en hexadecimal y con los bytes al revés: `010810AC` → `172.16.8.1`).

### 2.4 La aplicación

*Create Service → Compose*, desde el repositorio de GitHub (con la integración de GitHub de Dokploy, porque es privado), **rama `produccion`**, archivo `./docker-compose.yml`, **autodeploy encendido**. A `produccion` solo llega lo que pasó el CI (§3): Dokploy despliega cada vez que el CI la mueve.

**Domains: ninguno.** El dominio y el HTTPS los pone el nginx del sistema (§2.5). Un dominio en Dokploy haría que Traefik también sirviera la app por `9080`, que en este VPS está abierto a internet: una entrada sin HTTPS y sin las cabeceras de §2.5.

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
PROXIES_DE_CONFIANZA=           # la puerta de enlace de docker_gwbridge (§2.3), no todos los rangos privados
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

### 2.5 El nginx del sistema y el HTTPS

Por SSH, una sola vez. El sitio, en `/etc/nginx/sites-available/centrodrogas.manuelcardenas.online`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name centrodrogas.manuelcardenas.online;

    client_max_body_size 20m;

    location / {
        proxy_pass http://127.0.0.1:9180;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        # Se reemplazan, no se agregan: el cliente no puede colar una IP ni un esquema.
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto https;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Forwarded-Port 443;
        proxy_read_timeout 120s;
    }
}
```

```sh
sudo ln -s /etc/nginx/sites-available/centrodrogas.manuelcardenas.online /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d centrodrogas.manuelcardenas.online --redirect
```

`certbot` agrega el `listen 443 ssl` con el certificado, deja el puerto 80 redirigiendo a HTTPS y programa la renovación, como en los otros sitios del servidor. `X-Forwarded-Proto https` va fijo porque, después de `certbot`, ese bloque solo atiende HTTPS.

### 2.6 Las copias desde el servidor

Root corre cada noche [`docker/servidor/copia-centrodrogas.sh`](../docker/servidor/copia-centrodrogas.sh):
1. `mysqldump --single-transaction` dentro del contenedor MySQL, con `centrodrogas_copias@localhost` (solo `SELECT, SHOW VIEW, TRIGGER, LOCK TABLES`);
2. comprueba la copia (`gzip -t` y «Dump completed»);
3. la sube con rclone al remoto `copias`, un *crypt* sobre Backblaze B2 (bucket privado `centrodrogas-copias-qge83w`, solo la última versión de cada archivo), así que sale cifrada del servidor;
4. borra las de más de 30 días.

**Dónde está cada secreto:**
- la clave del usuario de copias, en `/etc/centrodrogas-copias.env` (root, 600), generada en el servidor y nunca mostrada;
- la llave de B2 (restringida al bucket) y la clave del cifrado, en la configuración de rclone de root.

**La clave del cifrado y la llave de B2 también van en el gestor de contraseñas del responsable:** sin la del cifrado, las copias no sirven si se pierde el servidor.

**Programación:** `/etc/cron.d/centrodrogas-copias`, cada hora en punto, pero solo actúa cuando son las 3 en Colombia (`TZ=America/Bogota`), sin depender de la zona horaria del servidor. Corre con `nice -n 19 ionice -c3`, porque el VPS es compartido con otros proyectos. El resultado se anota en `/var/log/centrodrogas-copias.log`, una línea `OK …` o `ERROR …` por día.

```cron
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
0 * * * * root [ "$(TZ=America/Bogota date +\%H)" = "03" ] && nice -n 19 ionice -c3 /usr/local/sbin/copia-centrodrogas.sh >> /var/log/centrodrogas-copias.log 2>&1
```

**Costo (medido el 22-11-2026):** unos 7 s y 4,6 MB comprimida, con el maestro completo; nada queda en el disco del VPS. 30 copias son unos 150 MB en B2, dentro del plan gratuito de 10 GB. Revisarlo si una copia pasa de unos cientos de MB.

**Restauración probada (22-11-2026):** la copia bajada de B2, descifrada y cargada en una base aparte dio lo mismo que producción: 36 973 registros del maestro, 1 usuario y 12 triggers.

**Para restaurar** (como root en el VPS; la clave de root de MySQL se escribe con `read -rs`, nunca dentro del comando):

```sh
read -rs -p "Clave root de MySQL: " ROOT_MYSQL; echo
C=$(docker ps -q -f name=centrodrogas-centrodrogasmysql)
rclone ls copias:                                   # elegir la copia
U=centrodrogas-AAAA-MM-DDTHHMMSSZ.sql.gz
# 1. Primero en una base aparte, para revisarla:
docker exec -e MYSQL_PWD="$ROOT_MYSQL" $C mysql -u root -e "CREATE DATABASE centrodrogas_restauracion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
rclone cat "copias:$U" | gunzip | docker exec -i -e MYSQL_PWD="$ROOT_MYSQL" $C mysql -u root centrodrogas_restauracion
# 2. Para reemplazar producción: detener la app en Dokploy (Stop), cargar la copia en `centrodrogas`
#    de la misma forma, y volver a desplegar. Lo que pasó después de la copia se pierde.
unset ROOT_MYSQL
```

**Si se pierde el servidor:** en otro equipo, `rclone config` con los mismos remotos `b2` (la llave de B2 del gestor) y `copias` (la clave del cifrado del gestor), y `rclone cat copias:<archivo> | gunzip > centrodrogas.sql`.

**Al pegar en un campo oculto (`read -rs`):** nada de flechas. Una flecha deja secuencias `ESC[A` dentro del valor: así llegó roto el keyID de B2 la primera vez (`401 bad_auth_token`). Se ve sin mostrar el secreto con `rclone config dump | python3 -c '…'`, imprimiendo solo los caracteres que no son letras ni números.

## 3. Cada despliegue

1. Merge (o avance) a `main` y push.
2. El CI corre el formato, la suite completa en MySQL 8.4, la auditoría de dependencias de producción y la construcción de la imagen. **Si algo falla, no se despliega.**
3. Si todo pasa, el job «Pasar a producción» empuja **ese mismo commit** a la rama `produccion`. Dokploy la despliega: construye la imagen, corre `migrar` y, si terminó bien, reinicia la app, el worker y el programador. El worker tiene 5 minutos para terminar la importación en curso antes de detenerse.
4. **Si el cambio trae migraciones:** antes de avanzar `main`, una copia manual de la base: en el VPS, `sudo /usr/local/sbin/copia-centrodrogas.sh` (§2.6). La copia diaria puede tener casi un día.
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
| HTTPS | `http://…` | redirige a `https://` (nginx del sistema, `certbot --redirect`) |
| Cabeceras | `curl -sI https://…/up` | `Strict-Transport-Security`, `X-Frame-Options: DENY`, `X-Robots-Tag: noindex, nofollow` |
| Buscadores | `https://…/robots.txt` | `Disallow: /` |
| Solo `index.php` | `https://…/cualquier.php` | 404 |
| php-fpm aislado | terminal de app: `netstat -tln` | `127.0.0.1:9000`, nunca `0.0.0.0:9000` ni `:::9000` |
| Sin claves de migración | terminal de app: `env \| grep DB_MIGRACION` | vacías |
| La IP real | entrar al panel y mirar la bitácora del ingreso | la IP del celular o del computador, no una de la red interna |
| La cola | logs del servicio `worker` tras importar el maestro | «Importación del maestro INVIMA terminada» con los conteos |
| El programador | terminal de `scheduler`: `su-exec www-data php artisan schedule:list` | `catalogo:importar-maestro` el día 5 a las 2:00 |
| Sin datos en el log | un error de base de datos | «Error de base de datos» con el SQL con `?`, sin valores |
| Copias | en el VPS: `sudo tail /var/log/centrodrogas-copias.log` y `sudo rclone ls copias:` | una línea `OK` por día y 30 copias como máximo; una restauración probada (§2.6) |

### 5.1 Monitoreo

Servicios externos gratuitos, para que avisen aunque se caiga el VPS entero (decisión del propietario, 22-11-2026). Los avisos llegan al correo del desarrollador.

| Qué | Dónde | Cuándo avisa |
|---|---|---|
| La app | UptimeRobot, monitor «Centrodrogas · app (/up)», cada 5 min | `/up` no responde 200 |
| La base y las sesiones | UptimeRobot, «Centrodrogas · base de datos (/login)», cada 5 min | `/login` falla. Abre una sesión, que se guarda en MySQL: si la base se cae, `/up` puede seguir en verde y este no |
| La copia diaria | Healthchecks.io, «Centrodrogas · copia diaria», cron `0 3 * * *` en `America/Bogota`, gracia de 1 h | la copia no avisa que terminó antes de las 4:00 a. m., o avisa que falló. El script manda `/start`, el ping de éxito y `/fail` |

La URL de ping de Healthchecks está en `/etc/centrodrogas-copias.env` (`COPIAS_AVISO_URL`), no en el repositorio: quien la tenga puede marcar la copia como hecha. Para cambiarla: borrar el check y crearlo de nuevo, y reemplazar la línea con `read -rs`, como en §2.6.

## 6. Volver atrás

Dokploy no guarda imágenes anteriores de un compose: cada despliegue construye de nuevo. Para deshacer un despliegue, **revertir el commit en `main` y hacer push**: el CI prueba la reversión y la pasa a `produccion`. Si el despliegue que se deshace traía migraciones, la reversión del código no las deshace: restaurar la copia manual del paso 3.4, o corregir hacia adelante con una migración nueva, que casi siempre es lo más sano.

## 7. Pendientes

| # | Pendiente | Cuándo | Quién decide |
|---|---|---|---|
| 1 | **Correo:** un servicio SMTP (Brevo, Resend) con el dominio verificado; con `MAIL_MAILER` distinto de `log`, la recuperación por enlace se enciende sola | Antes de la demo | Propietario |
| 2 | ✅ *Hecho el 22-11-2026: PHP 8.4 en desarrollo, CI e imagen (ADR-01).* ~~PHP 8.2 deja de recibir parches de seguridad el 31 de diciembre de 2026~~ | — | — |
| 3 | **Retención de la bitácora** (doc 03 §6.2 pendiente 1): cuánto se guarda y cómo se purga; también de los logs de Docker | Antes de clientes | Asesoría legal |
| 4 | **CSP de scripts** con nonce: hoy las cabeceras cubren marcos, formularios y objetos, no los scripts en línea de Livewire y Alpine | Con la tienda (sprint 4) | — |
| 5 | ✅ *Hecho el 22-11-2026 (§5.1).* ~~Monitoreo~~ | — | — |
| 6 | `failed_jobs` guarda el texto completo de la excepción de un job que falla (puede llevar el SQL con valores). Está en la base, con los mismos controles que los datos, no en los logs; revisarlo con la retención | Con el #3 | — |
| 7 | El dominio propio de la droguería, si lo compra: se agrega en *Domains* y se cambia `APP_URL`, sin perder datos | Cuando lo compre | Propietario |
| 8 | **Datos reales del establecimiento.** El primer despliegue (19-11-2026) sembró la droguería con razón social y NIT marcados como pendientes, y sin dirección, teléfonos ni correo. Hoy ninguna pantalla los muestra. Cambiar las `DROGUERIA_*` del entorno **no** los corrige: el sembrador solo actúa si no hay droguería. Se corrigen con un `UPDATE droguerias …` en la terminal de MySQL, o en la pantalla de la droguería (M18) cuando exista | Antes de abrir la tienda (sprint 4) | Propietario |
| 9 | **Puertos del VPS abiertos a internet** (visto el 19-11-2026): el panel de Dokploy en `:3010` (sin HTTPS: la clave del panel viaja en claro) y Traefik en `:9080`/`:9443` responden desde afuera, saltándose el nginx del sistema. No afecta a Centrodrogas (no tiene dominio en Traefik y su puerto es solo de `127.0.0.1`), pero sí a la cuenta de Dokploy que la despliega. Cerrarlos a internet: Docker se salta `ufw`, así que va con reglas en la cadena `DOCKER-USER` o publicando esos puertos en `127.0.0.1`. Es del servidor compartido: **se le pasó a Sebastián** (22-11-2026) con el script y la unidad de systemd de `docker/servidor/`, junto con el reinicio por el kernel 6.8.0-149 pendiente | Pronto | Sebastián (administra el VPS) |
