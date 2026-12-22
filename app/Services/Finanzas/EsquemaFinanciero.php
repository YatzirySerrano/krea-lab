<?php

namespace App\Services\Finanzas;

use Illuminate\Support\Facades\DB;

/**
 * Restricciones de base de datos de las tablas comerciales y financieras (tercera capa de inmutabilidad).
 *
 * Capas: (1) eventos del modelo, (2) builder `ConsultaInmutable`/`ConsultaFinanciera`, (3) triggers y CHECK aquí.
 * MySQL usa CHECK nativos y triggers con `SIGNAL`; SQLite (pruebas) emula los CHECK con triggers `RAISE(ABORT)`.
 * Se invoca solo desde migraciones; los triggers se eliminan con la tabla.
 */
final class EsquemaFinanciero
{
    public const string MENSAJE_INMUTABLE = 'Registro financiero inmutable';

    /**
     * Rechaza todo UPDATE y DELETE (tablas de solo inserción).
     *
     * @param  literal-string  $tabla
     */
    public static function soloInsercion(string $tabla): void
    {
        self::bloquearEliminacion($tabla);
        self::trigger($tabla, 'UPDATE', "{$tabla}_sin_actualizar", null);
    }

    /**
     * @param  literal-string  $tabla
     */
    public static function bloquearEliminacion(string $tabla): void
    {
        self::trigger($tabla, 'DELETE', "{$tabla}_sin_eliminar", null);
    }

    /**
     * Rechaza UPDATE que modifique cualquiera de las columnas indicadas (importes, fechas, cuentas).
     *
     * @param  literal-string  $tabla
     * @param  list<literal-string>  $columnas
     * @param  literal-string|null  $nombre
     */
    public static function protegerColumnas(string $tabla, array $columnas, ?string $nombre = null): void
    {
        $nombre ??= "{$tabla}_importes_inmutables";
        $operador = DB::getDriverName() === 'sqlite' ? 'IS' : '<=>';
        $condicion = '';

        foreach ($columnas as $columna) {
            $condicion .= ($condicion === '' ? '' : ' OR ')."NOT (NEW.{$columna} {$operador} OLD.{$columna})";
        }

        self::trigger($tabla, 'UPDATE', $nombre, $condicion);
    }

    /**
     * Restricción CHECK. En SQLite se emula con triggers antes de INSERT y UPDATE.
     *
     * @param  literal-string  $tabla
     * @param  literal-string  $nombre
     * @param  literal-string  $expresion
     * @param  non-empty-list<literal-string>  $columnas  Columnas que usa la expresión (SQLite las toma de NEW).
     */
    public static function check(string $tabla, string $nombre, string $expresion, array $columnas): void
    {
        match (DB::getDriverName()) {
            'mysql', 'mariadb' => DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$nombre} CHECK ({$expresion})"),
            'sqlite' => (function () use ($tabla, $nombre, $expresion, $columnas): void {
                $fila = '';

                foreach ($columnas as $columna) {
                    $fila .= ($fila === '' ? '' : ', ')."NEW.{$columna} AS {$columna}";
                }

                foreach (['INSERT' => 'i', 'UPDATE' => 'u'] as $operacion => $sufijo) {
                    DB::unprepared(
                        "CREATE TRIGGER {$nombre}_{$sufijo} BEFORE {$operacion} ON {$tabla} FOR EACH ROW "
                        ."WHEN (SELECT NOT ({$expresion}) FROM (SELECT {$fila})) BEGIN SELECT RAISE(ABORT, 'Restricción {$nombre} incumplida'); END"
                    );
                }
            })(),
            default => null,
        };
    }

    /**
     * @param  literal-string  $tabla
     * @param  literal-string  $operacion
     * @param  literal-string  $nombre
     * @param  literal-string|null  $condicion  Condición sobre NEW/OLD que dispara el rechazo; null = siempre.
     */
    private static function trigger(string $tabla, string $operacion, string $nombre, ?string $condicion): void
    {
        $mensaje = self::MENSAJE_INMUTABLE;

        match (DB::getDriverName()) {
            'mysql', 'mariadb' => DB::unprepared($condicion === null
                ? "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON {$tabla} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensaje}'"
                : "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON {$tabla} FOR EACH ROW BEGIN IF {$condicion} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensaje}'; END IF; END"),
            'sqlite' => DB::unprepared(
                "CREATE TRIGGER {$nombre} BEFORE {$operacion} ON {$tabla} FOR EACH ROW "
                .($condicion === null ? '' : "WHEN {$condicion} ")
                ."BEGIN SELECT RAISE(ABORT, '{$mensaje}'); END"
            ),
            default => null,
        };
    }
}
