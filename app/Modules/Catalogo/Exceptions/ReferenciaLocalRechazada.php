<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/**
 * No se creó, fusionó o descartó una referencia local del maestro (HU-03.6).
 * `campo` dice a qué dato del formulario corresponde.
 */
final class ReferenciaLocalRechazada extends DomainException
{
    /**
     * @param  list<string>  $principios  los de la lista de control especial que contiene
     * @param  bool  $pideConfirmacion  se acepta si el regente confirma (otra presentación del mismo registro)
     */
    private function __construct(string $mensaje, public readonly string $campo, public readonly array $principios = [], public readonly bool $pideConfirmacion = false)
    {
        parent::__construct($mensaje);
    }

    public static function dato(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }

    public static function yaEstaEnElMaestro(string $campo, string $nombre): self
    {
        return new self("Ya está en el maestro como «{$nombre}»: búsquelo en «Activar un medicamento» en vez de crear una referencia local.", $campo);
    }

    public static function mismoRegistro(string $nombre): self
    {
        return new self("Ese registro sanitario ya está en el maestro («{$nombre}»). Si es la misma presentación, actívela desde ahí. Si es otra presentación del mismo registro, confírmelo para seguir.", 'registro_sanitario', [], true);
    }

    /** @param list<string> $principios */
    public static function controlEspecialSinMotivo(array $principios): self
    {
        return new self('Contiene '.implode(', ', $principios).', de la lista de control especial. Para clasificarlo de otra forma, escriba el motivo.', 'motivo', $principios);
    }

    public static function noSePuedeFusionar(string $mensaje): self
    {
        return new self($mensaje, 'fusion');
    }
}
