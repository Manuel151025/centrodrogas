#!/usr/bin/env bash
#
# Cierra desde internet los puertos del VPS que solo deben usarse por dentro
# (doc 11 §7, pendiente 9). Los dominios no cambian: el nginx del sistema les
# llega por 127.0.0.1, y estas reglas solo miran lo que entra por eth0.
#
#   cerrar-puertos-vps.sh          aplica las reglas (idempotente)
#   cerrar-puertos-vps.sh --abrir  las quita todas (volver atrás)
#
# Lo corre la unidad systemd cerrar-puertos-vps.service al arrancar y cada vez
# que Docker se reinicia: las reglas de iptables no sobreviven a un reinicio.
#
# Por qué así y no con ufw: Docker se salta ufw. Un puerto publicado por Docker
# entra por PREROUTING (DNAT) y FORWARD, no por INPUT; la cadena para filtrarlo
# es DOCKER-USER, y como allí el puerto ya es el del contenedor, se compara con
# el puerto original de la conexión (conntrack --ctorigdstport).

set -euo pipefail

EXTERNA=eth0
MARCA=cerrar-puertos-vps

# Publicados por Docker: Dokploy (3010), Traefik (9080, 9443) y los de verapd.xyz (4000, 5050, 8000).
DOCKER_TCP="3010 4000 5050 8000 9080 9443"
# De dockerd mismo: el control del Swarm (2377) y su comunicación entre nodos (7946, 4789).
# Con un solo servidor en el Swarm no tienen por qué recibir nada de afuera.
SISTEMA_TCP="2377 7946"
SISTEMA_UDP="7946 4789"

quitar() {
    local herramienta=$1 cadena=$2 regla
    $herramienta -S "$cadena" >/dev/null 2>&1 || return 0
    while regla=$($herramienta -S "$cadena" | grep -m1 -- "--comment $MARCA"); do
        # shellcheck disable=SC2086
        $herramienta ${regla/-A/-D}
    done
}

quitar_todas() {
    quitar iptables DOCKER-USER
    quitar iptables INPUT
    quitar ip6tables DOCKER-USER
    quitar ip6tables INPUT
}

quitar_todas

if [ "${1:-}" = "--abrir" ]; then
    echo "Reglas de $MARCA quitadas: los puertos vuelven a estar abiertos."
    exit 0
fi

comentario=(-m comment --comment "$MARCA")

for puerto in $DOCKER_TCP; do
    # IPv4: la conexión llega con DNAT a la IP del contenedor.
    iptables -I DOCKER-USER -i "$EXTERNA" -p tcp -m conntrack --ctorigdstport "$puerto" --ctdir ORIGINAL "${comentario[@]}" -j DROP
    # IPv6: sin IPv6 en las redes de Docker, la atiende docker-proxy en el propio host (INPUT).
    ip6tables -I INPUT -i "$EXTERNA" -p tcp --dport "$puerto" "${comentario[@]}" -j DROP
    if ip6tables -S DOCKER-USER >/dev/null 2>&1; then
        ip6tables -I DOCKER-USER -i "$EXTERNA" -p tcp -m conntrack --ctorigdstport "$puerto" --ctdir ORIGINAL "${comentario[@]}" -j DROP
    fi
done

for puerto in $SISTEMA_TCP; do
    iptables -I INPUT -i "$EXTERNA" -p tcp --dport "$puerto" "${comentario[@]}" -j DROP
    ip6tables -I INPUT -i "$EXTERNA" -p tcp --dport "$puerto" "${comentario[@]}" -j DROP
done

for puerto in $SISTEMA_UDP; do
    iptables -I INPUT -i "$EXTERNA" -p udp --dport "$puerto" "${comentario[@]}" -j DROP
    ip6tables -I INPUT -i "$EXTERNA" -p udp --dport "$puerto" "${comentario[@]}" -j DROP
done

echo "Cerrados desde $EXTERNA: TCP $DOCKER_TCP $SISTEMA_TCP · UDP $SISTEMA_UDP"
