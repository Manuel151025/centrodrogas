<?php

namespace App\Modules\Identidad\Enums;

/**
 * El catálogo inicial de permisos, por recurso y acción (RF02-02). El código
 * pregunta por permisos, nunca por roles: `can('precios.editar')`.
 *
 * Es el catálogo de arranque: crece cuando una ruta o una acción necesita un
 * permiso que no está, no antes. Qué rol lleva cada uno lo decide
 * RolesYPermisosSeeder.
 */
enum PermisoBase: string
{
    case MaestroClasificar = 'maestro.clasificar';
    case ProductosVer = 'productos.ver';
    case ProductosCrear = 'productos.crear';
    case ProductosEditar = 'productos.editar';
    case PreciosEditar = 'precios.editar';
    case InventarioVer = 'inventario.ver';
    case InventarioRegistrarEntrada = 'inventario.registrar_entrada';
    case InventarioAjustar = 'inventario.ajustar';
    case InventarioAjustarControlEspecial = 'inventario.ajustar_control_especial';
    case InventarioDarDeBaja = 'inventario.dar_de_baja';
    case InventarioInicial = 'inventario.inventario_inicial';
    case InventarioBloquearLote = 'inventario.bloquear_lote';
    case ProveedoresGestionar = 'proveedores.gestionar';
    case ProveedoresAutorizar = 'proveedores.autorizar';
    case PedidosVer = 'pedidos.ver';
    case PedidosGestionar = 'pedidos.gestionar';
    case MostradorVender = 'mostrador.vender';
    case FormulasVer = 'formulas.ver';
    case FormulasValidar = 'formulas.validar';
    case EntregasPropias = 'entregas.propias';
    case EntregasGestionar = 'entregas.gestionar';
    case ReportesVer = 'reportes.ver';
    case UsuariosGestionar = 'usuarios.gestionar';
    case ConfiguracionEditar = 'configuracion.editar';
}
