#!/usr/bin/env bash
#
# Copia diaria de la base de Centrodrogas (doc 11 §2.6). Corre en el VPS, como
# root, desde /etc/cron.d/centrodrogas-copias. No va en la imagen de la app.
#
#   1. mysqldump dentro del contenedor MySQL, con un usuario que solo lee.
#   2. Comprueba que la copia está completa (gzip sano y «Dump completed»).
#   3. La sube con rclone al remoto «copias»: un crypt sobre Backblaze B2, así
#      que sale cifrada del servidor (B2 nunca ve los datos en claro).
#   4. Borra en B2 las de más de 30 días.
#   5. Avisa a Healthchecks.io al empezar, al terminar y si falla: si la copia
#      no llega a tiempo, llega un correo (doc 07 #21).
#
# Secretos en /etc/centrodrogas-copias.env (root, 600): COPIAS_CLAVE_MYSQL y,
# si hay monitor, COPIAS_AVISO_URL (la URL de ping: quien la tenga puede marcar
# la copia como hecha, así que no va al repositorio).
# Las llaves de B2 y la clave del cifrado, en la configuración de rclone de root.

set -euo pipefail
umask 077

source /etc/centrodrogas-copias.env

DIAS=30
TEMPORAL=/var/backups/centrodrogas
NOMBRE="centrodrogas-$(date -u +%Y-%m-%dT%H%M%SZ).sql.gz"
AVISO="${COPIAS_AVISO_URL:-}"
ARCHIVO=""

registrar() { echo "$(date -u +%FT%TZ) $*"; }

# Un aviso que no sale no detiene la copia.
avisar() { [ -z "$AVISO" ] || curl -fsS -m 10 --retry 3 -o /dev/null "$AVISO$1" || true; }

terminar() {
    local estado=$?
    [ -z "$ARCHIVO" ] || rm -f "$ARCHIVO"
    [ "$estado" -eq 0 ] || avisar /fail
}
trap terminar EXIT

avisar /start

CONTENEDOR=$(docker ps -q -f name=centrodrogas-centrodrogasmysql | head -n 1)
if [ -z "$CONTENEDOR" ]; then
    registrar "ERROR: no encuentro el contenedor de MySQL de Centrodrogas"
    exit 1
fi

mkdir -p "$TEMPORAL"
ARCHIVO="$TEMPORAL/$NOMBRE"

# --single-transaction: una foto consistente sin bloquear a la app (InnoDB).
# La clave va por el entorno del proceso, no en la línea de comandos (ps la vería).
docker exec -e MYSQL_PWD="$COPIAS_CLAVE_MYSQL" "$CONTENEDOR" \
    mysqldump -u centrodrogas_copias \
        --single-transaction --no-tablespaces --triggers --hex-blob \
        --default-character-set=utf8mb4 --set-gtid-purged=OFF \
        centrodrogas \
    | gzip -9 > "$ARCHIVO"

gzip -t "$ARCHIVO"
if ! zcat "$ARCHIVO" | tail -n 1 | grep -q 'Dump completed'; then
    registrar "ERROR: la copia quedó incompleta; no se sube"
    exit 1
fi

rclone copyto "$ARCHIVO" "copias:$NOMBRE"
rclone delete --min-age "${DIAS}d" copias:

registrar "OK $NOMBRE ($(du -h "$ARCHIVO" | cut -f1))"
avisar ""
