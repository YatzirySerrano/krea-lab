<?php

namespace App\Support\Permisos;

use App\Support\Permisos\Modulos\Catalogo;
use App\Support\Permisos\Modulos\Comercial;
use App\Support\Permisos\Modulos\Compras;
use App\Support\Permisos\Modulos\Configuracion;
use App\Support\Permisos\Modulos\Contenido;
use App\Support\Permisos\Modulos\Erp;
use App\Support\Permisos\Modulos\Finanzas;
use App\Support\Permisos\Modulos\Inventario;
use App\Support\Permisos\Modulos\Maquinaria;
use App\Support\Permisos\Modulos\Personal;
use App\Support\Permisos\Modulos\Posventa;
use App\Support\Permisos\Modulos\Produccion;
use App\Support\Permisos\Modulos\PuntoVenta;
use App\Support\Permisos\Modulos\Reportes;
use App\Support\Permisos\Modulos\Seguridad;
use App\Support\Permisos\Modulos\TiendaEnLinea;

/**
 * Catálogo controlado de permisos y roles iniciales.
 *
 * Un permiso solo existe si representa una capacidad implementada y verificada en el backend.
 * Desde la interfaz únicamente se asignan o revocan permisos de este catálogo; nunca se crean nombres nuevos.
 * Cada módulo declara sus permisos en `app/Support/Permisos/Modulos/<Modulo>.php`; después ejecuta
 * `php artisan krea:sincronizar-permisos`.
 *
 * Formato del nombre: `<modulo>.<recurso>.<accion>` (o `<modulo>.<accion>` para accesos globales).
 */
final class CatalogoPermisos
{
    public const string ROL_SUPERADMINISTRADOR = 'superadministrador';

    public const string ROL_CLIENTE = 'cliente';

    public const string ACCESO_ERP = 'erp.acceder';

    /**
     * Módulos en el orden en que se presentan.
     *
     * @var list<class-string<ModuloPermisos>>
     */
    private const array MODULOS = [
        Erp::class,
        Comercial::class,
        PuntoVenta::class,
        Posventa::class,
        TiendaEnLinea::class,
        Catalogo::class,
        Inventario::class,
        Compras::class,
        Produccion::class,
        Maquinaria::class,
        Finanzas::class,
        Personal::class,
        Contenido::class,
        Reportes::class,
        Configuracion::class,
        Seguridad::class,
    ];

    /** @var array<string, array{modulo: string, descripcion: string, sensible?: bool}>|null */
    private static ?array $permisos = null;

    /**
     * Etiquetas visibles de los módulos con al menos un permiso, en orden de presentación.
     *
     * @return array<string, string>
     */
    public static function modulos(): array
    {
        $conPermisos = array_unique(array_column(self::permisos(), 'modulo'));
        $modulos = [];

        foreach (self::MODULOS as $modulo) {
            if (in_array($modulo::clave(), $conPermisos, true)) {
                $modulos[$modulo::clave()] = $modulo::etiqueta();
            }
        }

        return $modulos;
    }

    /**
     * @return array<string, array{modulo: string, descripcion: string, sensible?: bool}>
     */
    public static function permisos(): array
    {
        if (self::$permisos !== null) {
            return self::$permisos;
        }

        $permisos = [];

        foreach (self::MODULOS as $modulo) {
            foreach ($modulo::permisos() as $nombre => $definicion) {
                $permisos[$nombre] = ['modulo' => $modulo::clave()] + $definicion;
            }
        }

        return self::$permisos = $permisos;
    }

    /**
     * Roles iniciales. `*` otorga todo el catálogo (el superadministrador además pasa por Gate::before).
     *
     * @return array<string, array{etiqueta: string, descripcion: string, sistema: bool, permisos: list<string>|'*'}>
     */
    public static function rolesIniciales(): array
    {
        $base = [
            self::ROL_SUPERADMINISTRADOR => ['etiqueta' => 'Superadministrador', 'descripcion' => 'Acceso total. Rol protegido del sistema.', 'sistema' => true, 'permisos' => '*'],
            'administrador' => ['etiqueta' => 'Administrador', 'descripcion' => 'Administración general del negocio.', 'sistema' => false, 'permisos' => '*'],
            'ventas' => ['etiqueta' => 'Ventas', 'descripcion' => 'Operación comercial y punto de venta.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            'finanzas' => ['etiqueta' => 'Finanzas', 'descripcion' => 'Ingresos, egresos y reportes financieros.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            'compras' => ['etiqueta' => 'Compras', 'descripcion' => 'Proveedores y órdenes de compra.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            'inventario' => ['etiqueta' => 'Inventario', 'descripcion' => 'Existencias, almacenes y movimientos.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            'produccion' => ['etiqueta' => 'Producción', 'descripcion' => 'Órdenes de producción y maquinaria.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            'atencion_cliente' => ['etiqueta' => 'Atención al cliente', 'descripcion' => 'Soporte, cotizaciones y seguimiento.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            'recursos_humanos' => ['etiqueta' => 'Recursos humanos', 'descripcion' => 'Gestión de personal.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            'auditor' => ['etiqueta' => 'Auditor', 'descripcion' => 'Consulta de bitácoras y configuración de seguridad, sin modificar.', 'sistema' => false, 'permisos' => [self::ACCESO_ERP]],
            self::ROL_CLIENTE => ['etiqueta' => 'Cliente', 'descripcion' => 'Cuenta de cliente de la tienda en línea. Sin acceso al ERP.', 'sistema' => true, 'permisos' => []],
        ];

        foreach (self::MODULOS as $modulo) {
            foreach ($modulo::rolesSugeridos() as $rol => $permisos) {
                if (isset($base[$rol]) && is_array($base[$rol]['permisos']) && ! $base[$rol]['sistema']) {
                    $base[$rol]['permisos'] = array_values(array_unique([...$base[$rol]['permisos'], ...$permisos]));
                }
            }
        }

        return $base;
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
