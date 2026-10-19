<?php

use Illuminate\Support\Facades\DB;

/*
 * Las pruebas corren contra el mismo motor que producción (mysql:8.4). En la
 * máquina de desarrollo convive el MariaDB de XAMPP en el puerto 3306: si un
 * .env lo apuntara allí, la suite pasaría contra otro motor y algunas pruebas
 * —como la de claves foráneas— podrían pasar en vacío.
 */

it('corre en MySQL 8.4, no en el MariaDB de XAMPP', function () {
    $conexion = DB::connection();

    expect($conexion->getDriverName())->toBe('mysql')
        ->and($conexion->isMaria())->toBeFalse()
        ->and($conexion->getServerVersion())->toStartWith('8.4.');
});
