<?php

namespace App\Support\Permisos;

/**
 * Catálogo controlado de permisos y roles iniciales.
 *
 * Un permiso solo existe si representa una capacidad implementada y verificada en el backend.
 * Desde la interfaz únicamente se asignan o revocan permisos de este catálogo; nunca se crean nombres nuevos.
 * Al incorporar un módulo, registra aquí sus permisos y ejecuta `php artisan krea:sincronizar-permisos`.
 *
 * Formato del nombre: `<modulo>.<recurso>.<accion>` (o `<modulo>.<accion>` para accesos globales).
 */
final class CatalogoPermisos
{
    public const string ROL_SUPERADMINISTRADOR = 'superadministrador';

    public const string ROL_CLIENTE = 'cliente';

    public const string ACCESO_ERP = 'erp.acceder';

    /**
     * Etiquetas visibles de cada módulo, en el orden en que se presentan.
     *
     * @return array<string, string>
     */
    public static function modulos(): array
    {
        return [
            'erp' => 'Acceso general',
            'seguridad' => 'Seguridad y administración',
            'configuracion' => 'Configuración',
            'catalogo' => 'Catálogo',
            'inventario' => 'Inventario',
            'compras' => 'Compras',
        ];
    }

    /**
     * @return array<string, array{modulo: string, descripcion: string, sensible?: bool}>
     */
    public static function permisos(): array
    {
        return [
            self::ACCESO_ERP => ['modulo' => 'erp', 'descripcion' => 'Ingresar al ERP administrativo'],

            'seguridad.usuarios.consultar' => ['modulo' => 'seguridad', 'descripcion' => 'Consultar usuarios'],
            'seguridad.usuarios.crear' => ['modulo' => 'seguridad', 'descripcion' => 'Crear usuarios administrativos'],
            'seguridad.usuarios.editar' => ['modulo' => 'seguridad', 'descripcion' => 'Editar datos de usuarios'],
            'seguridad.usuarios.activar' => ['modulo' => 'seguridad', 'descripcion' => 'Activar o desactivar usuarios', 'sensible' => true],
            'seguridad.usuarios.asignar_roles' => ['modulo' => 'seguridad', 'descripcion' => 'Asignar y revocar roles de usuarios', 'sensible' => true],
            'seguridad.usuarios.cerrar_sesiones' => ['modulo' => 'seguridad', 'descripcion' => 'Cerrar las sesiones activas de un usuario', 'sensible' => true],

            'seguridad.roles.consultar' => ['modulo' => 'seguridad', 'descripcion' => 'Consultar roles y sus permisos'],
            'seguridad.roles.crear' => ['modulo' => 'seguridad', 'descripcion' => 'Crear y duplicar roles', 'sensible' => true],
            'seguridad.roles.editar' => ['modulo' => 'seguridad', 'descripcion' => 'Editar roles y asignar permisos', 'sensible' => true],
            'seguridad.roles.eliminar' => ['modulo' => 'seguridad', 'descripcion' => 'Eliminar roles sin usuarios', 'sensible' => true],

            'seguridad.auditoria.consultar' => ['modulo' => 'seguridad', 'descripcion' => 'Consultar la bitácora de auditoría', 'sensible' => true],
            'seguridad.auditoria.configurar_retencion' => ['modulo' => 'seguridad', 'descripcion' => 'Configurar la política de retención de auditoría', 'sensible' => true],

            'configuracion.empresa.consultar' => ['modulo' => 'configuracion', 'descripcion' => 'Consultar los datos de la empresa'],
            'configuracion.empresa.editar' => ['modulo' => 'configuracion', 'descripcion' => 'Editar los datos de la empresa', 'sensible' => true],
            'configuracion.catalogos.gestionar' => ['modulo' => 'configuracion', 'descripcion' => 'Gestionar unidades de medida, impuestos y categorías de materiales'],
            'configuracion.folios.gestionar' => ['modulo' => 'configuracion', 'descripcion' => 'Gestionar series de folios', 'sensible' => true],

            'catalogo.productos.consultar' => ['modulo' => 'catalogo', 'descripcion' => 'Consultar productos'],
            'catalogo.productos.crear' => ['modulo' => 'catalogo', 'descripcion' => 'Crear y duplicar productos'],
            'catalogo.productos.editar' => ['modulo' => 'catalogo', 'descripcion' => 'Editar productos, variantes, multimedia y personalización'],
            'catalogo.productos.publicar' => ['modulo' => 'catalogo', 'descripcion' => 'Publicar, despublicar y archivar productos'],
            'catalogo.productos.editar_precios' => ['modulo' => 'catalogo', 'descripcion' => 'Modificar precios de venta', 'sensible' => true],
            'catalogo.productos.consultar_costos' => ['modulo' => 'catalogo', 'descripcion' => 'Ver y editar costos estimados de productos', 'sensible' => true],
            'catalogo.categorias.gestionar' => ['modulo' => 'catalogo', 'descripcion' => 'Gestionar categorías y subcategorías'],
            'catalogo.colecciones.gestionar' => ['modulo' => 'catalogo', 'descripcion' => 'Gestionar colecciones'],
            'catalogo.atributos.gestionar' => ['modulo' => 'catalogo', 'descripcion' => 'Gestionar atributos y sus valores'],

            'inventario.materiales.consultar' => ['modulo' => 'inventario', 'descripcion' => 'Consultar materiales e insumos'],
            'inventario.materiales.gestionar' => ['modulo' => 'inventario', 'descripcion' => 'Crear y editar materiales e insumos'],
            'inventario.almacenes.gestionar' => ['modulo' => 'inventario', 'descripcion' => 'Gestionar almacenes'],
            'inventario.existencias.consultar' => ['modulo' => 'inventario', 'descripcion' => 'Consultar existencias y movimientos; recibir alertas de inventario bajo'],
            'inventario.costos.consultar' => ['modulo' => 'inventario', 'descripcion' => 'Ver costos y valoración de inventario', 'sensible' => true],
            'inventario.movimientos.ajustar' => ['modulo' => 'inventario', 'descripcion' => 'Registrar ajustes, mermas e inventario inicial', 'sensible' => true],
            'inventario.movimientos.transferir' => ['modulo' => 'inventario', 'descripcion' => 'Transferir existencias entre almacenes'],

            'compras.proveedores.consultar' => ['modulo' => 'compras', 'descripcion' => 'Consultar proveedores'],
            'compras.proveedores.gestionar' => ['modulo' => 'compras', 'descripcion' => 'Crear y editar proveedores'],
            'compras.ordenes.consultar' => ['modulo' => 'compras', 'descripcion' => 'Consultar órdenes de compra'],
            'compras.ordenes.gestionar' => ['modulo' => 'compras', 'descripcion' => 'Crear, editar y enviar órdenes de compra'],
            'compras.ordenes.cancelar' => ['modulo' => 'compras', 'descripcion' => 'Cancelar órdenes de compra', 'sensible' => true],
            'compras.recepciones.registrar' => ['modulo' => 'compras', 'descripcion' => 'Registrar recepciones de mercancía'],
        ];
    }

    /**
     * Roles iniciales. `*` otorga todo el catálogo (el superadministrador además pasa por Gate::before).
     *
     * @return array<string, array{etiqueta: string, descripcion: string, sistema: bool, permisos: list<string>|'*'}>
     */
    public static function rolesIniciales(): array
    {
        $soloErp = [self::ACCESO_ERP];

        return [
            self::ROL_SUPERADMINISTRADOR => [
                'etiqueta' => 'Superadministrador',
                'descripcion' => 'Acceso total. Rol protegido del sistema.',
                'sistema' => true,
                'permisos' => '*',
            ],
            'administrador' => [
                'etiqueta' => 'Administrador',
                'descripcion' => 'Administración general del negocio.',
                'sistema' => false,
                'permisos' => '*',
            ],
            'ventas' => ['etiqueta' => 'Ventas', 'descripcion' => 'Operación comercial y punto de venta.', 'sistema' => false, 'permisos' => $soloErp],
            'finanzas' => ['etiqueta' => 'Finanzas', 'descripcion' => 'Ingresos, egresos y reportes financieros.', 'sistema' => false, 'permisos' => $soloErp],
            'compras' => ['etiqueta' => 'Compras', 'descripcion' => 'Proveedores y órdenes de compra.', 'sistema' => false, 'permisos' => $soloErp],
            'inventario' => ['etiqueta' => 'Inventario', 'descripcion' => 'Existencias, almacenes y movimientos.', 'sistema' => false, 'permisos' => $soloErp],
            'produccion' => ['etiqueta' => 'Producción', 'descripcion' => 'Órdenes de producción y maquinaria.', 'sistema' => false, 'permisos' => $soloErp],
            'atencion_cliente' => ['etiqueta' => 'Atención al cliente', 'descripcion' => 'Soporte, cotizaciones y seguimiento.', 'sistema' => false, 'permisos' => $soloErp],
            'recursos_humanos' => ['etiqueta' => 'Recursos humanos', 'descripcion' => 'Gestión de personal.', 'sistema' => false, 'permisos' => $soloErp],
            'auditor' => [
                'etiqueta' => 'Auditor',
                'descripcion' => 'Consulta de bitácoras y configuración de seguridad, sin modificar.',
                'sistema' => false,
                'permisos' => [
                    self::ACCESO_ERP,
                    'seguridad.usuarios.consultar',
                    'seguridad.roles.consultar',
                    'seguridad.auditoria.consultar',
                    'configuracion.empresa.consultar',
                ],
            ],
            self::ROL_CLIENTE => [
                'etiqueta' => 'Cliente',
                'descripcion' => 'Cuenta de cliente de la tienda en línea. Sin acceso al ERP.',
                'sistema' => true,
                'permisos' => [],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function nombres(): array
    {
        return array_keys(self::permisos());
    }

    public static function existe(string $permiso): bool
    {
        return array_key_exists($permiso, self::permisos());
    }
}
