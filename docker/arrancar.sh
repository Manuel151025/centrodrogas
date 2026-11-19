#!/bin/sh
# Arranque de los contenedores de Centrodrogas (doc 11). La misma imagen hace
# cuatro papeles, según el primer argumento:
#
#   migrar     una sola vez por despliegue, y termina: migra con el usuario
#              que migra y siembra lo base. Es el único contenedor con esas
#              credenciales. Si falla, la web no arranca (compose:
#              service_completed_successfully): mejor caída que con el
#              esquema a medias.
#   web        php-fpm + nginx.
#   worker     la cola (la importación del INVIMA y lo que venga).
#   scheduler  las tareas programadas (la importación de cada mes).
set -eu

cd /var/www/html

# El volumen de storage/app llega vacío la primera vez.
mkdir -p storage/app/private/invima
chown www-data:www-data storage/app storage/app/private storage/app/private/invima

artisan() {
  su-exec www-data php artisan "$@"
}

papel="${1:-web}"

case "$papel" in
  migrar)
    artisan migrate --force --database=migraciones
    artisan db:seed --force
    ;;
  web)
    artisan optimize
    exec supervisord -c /etc/supervisord.conf
    ;;
  worker)
    # Solo la configuración: las vistas compiladas son de la web.
    artisan config:cache
    # --timeout por encima del tope del job más largo (ImportarMaestroInvimaJob, 280 s);
    # --max-time: se reinicia cada hora, para no acumular memoria.
    exec su-exec www-data php artisan queue:work --sleep=3 --tries=3 --timeout=290 --max-time=3600
    ;;
  scheduler)
    artisan config:cache
    exec su-exec www-data php artisan schedule:work
    ;;
  *)
    echo "Papel desconocido: $papel (migrar, web, worker o scheduler)" >&2
    exit 1
    ;;
esac
