# Roles y permisos

Implementado con Spatie Laravel Permission 8.5 (modelos propios `App\Models\Rol` y `App\Models\Permiso`).

## Principios

1. **Catálogo controlado** (`app/Support/Permisos/CatalogoPermisos.php`). Un permiso existe solo si respalda una
   capacidad implementada. La interfaz asigna/revoca permisos del catálogo; no puede inventar nombres.
2. Nomenclatura `modulo.recurso.accion` (`seguridad.usuarios.crear`). Acciones previstas: consultar, crear, editar,
   eliminar, archivar, aprobar, cancelar, autorizar_descuentos, exportar, importar, consultar_costos,
   consultar_finanzas, gestionar_credenciales, reembolsar, configurar.
3. Al agregar un módulo: declarar sus permisos en el catálogo, ejecutar `php artisan krea:sincronizar-permisos`
   (idempotente; no altera los permisos que el propietario ajustó en roles existentes) y proteger rutas con policies.
4. El superadministrador obtiene todos los permisos del catálogo vía `Gate::before`, pero las reglas de las policies
   (roles de sistema inmutables, bitácora inmutable, no auto-desactivarse) se evalúan para todos.

## Permisos vigentes

Generado desde `CatalogoPermisos` (161 permisos, 2026-12-22, tras la ola 3). Cada módulo declara los suyos en
`app/Support/Permisos/Modulos/<Modulo>.php`; tras cambiarlos ejecutar `php artisan krea:sincronizar-permisos`.

Visibilidad de datos sensibles:

- Precios de adquisición (órdenes, recepciones, cotizaciones, historial de proveedor): `compras.precios.consultar`
  o quien prepara órdenes (`compras.ordenes.gestionar`); el historial también con `inventario.costos.consultar`
  (`App\Support\Permisos\VisibilidadPreciosCompra`).
- Costos en la auditoría: `catalogo.productos.consultar_costos`, `inventario.costos.consultar`,
  `produccion.costos.consultar`, o `compras.precios.consultar` en el módulo de compras.
- Datos personales y sueldos de empleados se registran en la auditoría como `[OCULTO]`
  (`OcultaValoresEnAuditoria`); su consulta exige `personal.datos_sensibles.consultar` / `personal.compensaciones.consultar`
  y queda auditada.
- Costos y márgenes comerciales: `comercial.costos.consultar`, `comercial.margenes.consultar`; los comprobantes nunca los incluyen.

| Permiso                                       | Descripción                                                                                                | Sensible |
| --------------------------------------------- | ---------------------------------------------------------------------------------------------------------- | -------- |
| `erp.acceder`                                 | Ingresar al ERP administrativo                                                                             |          |
| `comercial.clientes.consultar`                | Consultar clientes, su saldo y sus pedidos                                                                 |          |
| `comercial.clientes.crear`                    | Registrar clientes                                                                                         |          |
| `comercial.clientes.editar`                   | Editar datos y direcciones de clientes                                                                     |          |
| `comercial.pedidos.consultar`                 | Consultar pedidos                                                                                          |          |
| `comercial.pedidos.crear`                     | Crear pedidos administrativos                                                                              |          |
| `comercial.pedidos.editar`                    | Editar pedidos en borrador y el estado de fabricación                                                      |          |
| `comercial.pedidos.confirmar`                 | Confirmar pedidos                                                                                          |          |
| `comercial.pedidos.cancelar`                  | Cancelar pedidos y cobrar cargos por cancelación                                                           | Sí       |
| `comercial.pedidos.entregar`                  | Registrar entregas (reconoce la venta y descarga inventario)                                               |          |
| `comercial.pedidos.autorizar_descuentos`      | Otorgar descuentos por línea o globales                                                                    | Sí       |
| `comercial.ventas.consultar`                  | Consultar ventas reconocidas y notas de venta                                                              |          |
| `comercial.notas_credito.consultar`           | Consultar notas de crédito                                                                                 |          |
| `comercial.notas_credito.crear`               | Emitir notas de crédito internas (devoluciones y bonificaciones)                                           | Sí       |
| `comercial.costos.consultar`                  | Ver costos de pedidos y ventas                                                                             | Sí       |
| `comercial.margenes.consultar`                | Ver utilidad bruta y márgenes de pedidos y ventas                                                          | Sí       |
| `comercial.cotizaciones.consultar`            | Consultar cotizaciones a clientes y sus versiones                                                          |          |
| `comercial.cotizaciones.crear`                | Crear y editar borradores, nuevas versiones y cancelar cotizaciones                                        |          |
| `comercial.cotizaciones.enviar`               | Enviar cotizaciones al cliente con enlace de consulta pública                                              |          |
| `comercial.cotizaciones.autorizar_descuentos` | Otorgar descuentos por línea o globales en cotizaciones                                                    | Sí       |
| `comercial.cotizaciones.convertir`            | Convertir una cotización aceptada en pedido confirmado                                                     |          |
| `punto_venta.vender`                          | Vender en mostrador desde su propia sesión de caja e imprimir tickets                                      |          |
| `punto_venta.sesiones.operar`                 | Abrir su sesión de caja y hacer su corte                                                                   |          |
| `punto_venta.efectivo.registrar`              | Registrar entradas y salidas de efectivo en su sesión de caja                                              |          |
| `punto_venta.descuentos.aplicar`              | Otorgar descuentos manuales por línea en el mostrador                                                      | Sí       |
| `punto_venta.ventas.cancelar`                 | Cancelar ventas del día por reversa (nota de crédito y reembolso)                                          | Sí       |
| `punto_venta.sesiones.supervisar`             | Hacer el corte de sesiones de otros cajeros                                                                | Sí       |
| `punto_venta.cortes.consultar`                | Consultar sesiones, cortes, tickets y el reporte de ventas de todas las cajas                              |          |
| `punto_venta.cajas.administrar`               | Crear y editar cajas y sus cuentas financieras                                                             | Sí       |
| `punto_venta.promociones.gestionar`           | Crear y editar promociones y cupones                                                                       |          |
| `posventa.devoluciones.consultar`             | Consultar devoluciones, su línea de tiempo y evidencia                                                     |          |
| `posventa.devoluciones.crear`                 | Capturar devoluciones en el ERP y adjuntar evidencia                                                       |          |
| `posventa.devoluciones.autorizar`             | Aprobar o rechazar solicitudes de devolución                                                               |          |
| `posventa.devoluciones.recibir`               | Registrar la recepción e inspección de lo devuelto                                                         |          |
| `posventa.devoluciones.resolver`              | Resolver devoluciones (nota de crédito, reembolso o reposición con movimiento de inventario)               | Sí       |
| `posventa.devoluciones.cancelar`              | Cancelar devoluciones antes de recibir la mercancía                                                        |          |
| `posventa.garantias.consultar`                | Consultar garantías y reclamaciones                                                                        |          |
| `posventa.garantias.crear`                    | Capturar reclamaciones de garantía en el ERP y adjuntar evidencia                                          |          |
| `posventa.garantias.diagnosticar`             | Registrar el diagnóstico de una reclamación y rechazarla con motivo                                        |          |
| `posventa.garantias.resolver`                 | Resolver reclamaciones (reparación, reposición con salida de inventario o nota de crédito)                 | Sí       |
| `posventa.politicas.configurar`               | Configurar ventanas de devolución, regla de personalizados, vigencias de garantía y de cotización          | Sí       |
| `tienda.pasarela.consultar`                   | Consultar la configuración de la pasarela de pagos (sin ver llaves ni contraseñas)                         |          |
| `tienda.pasarela.configurar`                  | Editar credenciales, métodos de pago y reservas de la pasarela                                             | Sí       |
| `tienda.envios.consultar`                     | Consultar envíos de pedidos de la tienda                                                                   |          |
| `tienda.envios.gestionar`                     | Actualizar estado, paquetería y guía de envíos                                                             |          |
| `tienda.metodos_envio.gestionar`              | Administrar métodos, zonas y tarifas de envío                                                              |          |
| `tienda.carritos.consultar`                   | Consultar carritos y reservas de inventario activas                                                        |          |
| `tienda.eventos_pasarela.consultar`           | Consultar intentos de pago y eventos recibidos de la pasarela                                              |          |
| `tienda.eventos_pasarela.reintentar`          | Reprocesar manualmente un evento de la pasarela                                                            | Sí       |
| `catalogo.productos.consultar`                | Consultar productos                                                                                        |          |
| `catalogo.productos.crear`                    | Crear y duplicar productos                                                                                 |          |
| `catalogo.productos.editar`                   | Editar productos, variantes, multimedia y personalización                                                  |          |
| `catalogo.productos.publicar`                 | Publicar, despublicar y archivar productos                                                                 |          |
| `catalogo.productos.editar_precios`           | Modificar precios de venta                                                                                 | Sí       |
| `catalogo.productos.consultar_costos`         | Ver y editar costos estimados de productos                                                                 | Sí       |
| `catalogo.categorias.gestionar`               | Gestionar categorías y subcategorías                                                                       |          |
| `catalogo.colecciones.gestionar`              | Gestionar colecciones                                                                                      |          |
| `catalogo.atributos.gestionar`                | Gestionar atributos y sus valores                                                                          |          |
| `inventario.materiales.consultar`             | Consultar materiales e insumos                                                                             |          |
| `inventario.materiales.gestionar`             | Crear y editar materiales e insumos                                                                        |          |
| `inventario.almacenes.gestionar`              | Gestionar almacenes y sus ubicaciones internas                                                             |          |
| `inventario.existencias.consultar`            | Consultar existencias, lotes y movimientos; recibir alertas de inventario bajo                             |          |
| `inventario.lotes.gestionar`                  | Registrar lotes y editar sus fechas de fabricación, caducidad y notas                                      |          |
| `inventario.costos.consultar`                 | Ver costos y valoración de inventario                                                                      | Sí       |
| `inventario.movimientos.ajustar`              | Registrar ajustes, mermas e inventario inicial                                                             | Sí       |
| `inventario.movimientos.transferir`           | Transferir existencias entre almacenes y ubicaciones                                                       |          |
| `inventario.conteos.consultar`                | Consultar conteos físicos e imprimir hojas de conteo                                                       |          |
| `inventario.conteos.gestionar`                | Crear, iniciar, capturar y cancelar conteos físicos                                                        |          |
| `inventario.conteos.cerrar`                   | Cerrar conteos físicos y generar los ajustes de inventario por diferencia                                  | Sí       |
| `compras.proveedores.consultar`               | Consultar proveedores                                                                                      |          |
| `compras.proveedores.gestionar`               | Crear y editar proveedores                                                                                 |          |
| `compras.ordenes.consultar`                   | Consultar órdenes de compra                                                                                |          |
| `compras.ordenes.gestionar`                   | Crear, editar y enviar órdenes de compra                                                                   |          |
| `compras.ordenes.cancelar`                    | Cancelar órdenes de compra                                                                                 | Sí       |
| `compras.precios.consultar`                   | Consultar precios de adquisición e historial de costos de proveedores                                      | Sí       |
| `compras.recepciones.registrar`               | Registrar recepciones de mercancía                                                                         |          |
| `compras.solicitudes.consultar`               | Consultar solicitudes de compra                                                                            |          |
| `compras.solicitudes.crear`                   | Crear, editar y enviar a aprobación solicitudes de compra                                                  |          |
| `compras.solicitudes.aprobar`                 | Aprobar o rechazar solicitudes de compra                                                                   | Sí       |
| `compras.cotizaciones.consultar`              | Consultar cotizaciones de proveedores y descargar sus archivos (precios solo con permiso de precios)       |          |
| `compras.cotizaciones.gestionar`              | Registrar y comparar cotizaciones de proveedores y seleccionar la ganadora                                 |          |
| `produccion.recetas.consultar`                | Consultar recetas y sus versiones (sin costos)                                                             |          |
| `produccion.recetas.editar`                   | Crear recetas y editar versiones en borrador                                                               |          |
| `produccion.recetas.activar`                  | Activar y retirar versiones de receta                                                                      | Sí       |
| `produccion.costos.consultar`                 | Consultar costeo estándar, tarifas, márgenes y precios sugeridos                                           | Sí       |
| `produccion.tarifas.editar`                   | Registrar nuevas vigencias de tarifas de costeo                                                            | Sí       |
| `produccion.ordenes.consultar`                | Consultar el tablero, las órdenes de producción y su hoja de trabajo (sin costos)                          |          |
| `produccion.ordenes.planificar`               | Crear órdenes de producción, planificarlas (congela receta y costo estándar), asignar máquina y liberarlas |          |
| `produccion.ordenes.dividir`                  | Dividir órdenes de producción y crear divisiones nuevas de una línea de pedido                             |          |
| `produccion.ordenes.ejecutar`                 | Iniciar, pausar y reanudar órdenes; registrar tiempos, consumo real, control de calidad y terminación      |          |
| `produccion.ordenes.cancelar`                 | Cancelar órdenes de producción que aún no inician                                                          |          |
| `produccion.ordenes.cancelar_en_proceso`      | Cancelar órdenes en proceso: el material consumido se registra como merma                                  | Sí       |
| `maquinaria.maquinas.consultar`               | Consultar máquinas, su uso, refacciones y documentos no restringidos                                       |          |
| `maquinaria.maquinas.administrar`             | Dar de alta y editar máquinas, tipos, refacciones y planes de mantenimiento; cambiar su estado             |          |
| `maquinaria.mantenimientos.consultar`         | Consultar mantenimientos y alertas; recibir avisos de mantenimiento preventivo                             |          |
| `maquinaria.mantenimientos.registrar`         | Registrar uso de máquinas, mantenimientos e incidencias; atender alertas                                   |          |
| `maquinaria.documentos.gestionar`             | Subir, eliminar y descargar documentos de máquinas, incluidas facturas                                     |          |
| `finanzas.pagos.consultar`                    | Consultar pagos y cobros                                                                                   |          |
| `finanzas.pagos.registrar`                    | Registrar cobros, anticipos y pagos                                                                        |          |
| `finanzas.pagos.cancelar`                     | Cancelar pagos con asiento de reversa                                                                      | Sí       |
| `finanzas.reembolsos.autorizar`               | Autorizar y registrar reembolsos a clientes                                                                | Sí       |
| `finanzas.periodos.cerrar`                    | Cerrar periodos financieros                                                                                |          |
| `finanzas.periodos.reabrir`                   | Reabrir periodos financieros cerrados                                                                      | Sí       |
| `finanzas.reportes.consultar`                 | Consultar CxC, CxP, flujo de efectivo, estado de resultados y periodos                                     | Sí       |
| `finanzas.cuentas.consultar`                  | Consultar cuentas financieras, saldos y libro                                                              |          |
| `finanzas.cuentas.administrar`                | Crear y editar cuentas y categorías financieras                                                            | Sí       |
| `finanzas.gastos.registrar`                   | Registrar gastos, compras y cuentas por pagar y pagarlas                                                   |          |
| `finanzas.gastos.cancelar`                    | Cancelar documentos por pagar con asiento de reversa                                                       | Sí       |
| `finanzas.transferencias.registrar`           | Registrar transferencias entre cuentas propias                                                             |          |
| `finanzas.transferencias.cancelar`            | Cancelar transferencias internas con reversa                                                               | Sí       |
| `finanzas.financiamiento.registrar`           | Registrar préstamos, abonos, aportaciones y retiros de capital                                             | Sí       |
| `finanzas.presupuestos.gestionar`             | Capturar presupuestos por periodo y categoría                                                              |          |
| `personal.empleados.consultar`                | Consultar el directorio y la ficha de empleados (sin datos sensibles)                                      |          |
| `personal.empleados.crear`                    | Dar de alta empleados                                                                                      |          |
| `personal.empleados.editar`                   | Editar datos laborales, horario y contratos de empleados                                                   |          |
| `personal.empleados.dar_baja`                 | Dar de baja y reactivar empleados                                                                          | Sí       |
| `personal.datos_sensibles.consultar`          | Consultar y capturar datos personales sensibles (CURP, RFC, NSS, domicilio, contacto de emergencia)        | Sí       |
| `personal.compensaciones.consultar`           | Consultar sueldos y su historial                                                                           | Sí       |
| `personal.compensaciones.gestionar`           | Registrar cambios de sueldo                                                                                | Sí       |
| `personal.documentos.consultar`               | Consultar y descargar el expediente y los contratos firmados                                               | Sí       |
| `personal.documentos.gestionar`               | Subir y retirar documentos del expediente                                                                  | Sí       |
| `personal.asistencia.consultar`               | Consultar registros de asistencia                                                                          |          |
| `personal.asistencia.registrar`               | Registrar y corregir entradas y salidas                                                                    |          |
| `personal.ausencias.consultar`                | Consultar solicitudes de ausencia y el calendario                                                          |          |
| `personal.ausencias.solicitar`                | Registrar y cancelar solicitudes de vacaciones, permisos y ausencias                                       |          |
| `personal.ausencias.aprobar`                  | Aprobar o rechazar solicitudes de ausencia                                                                 |          |
| `personal.incidencias.gestionar`              | Registrar y eliminar incidencias de empleados                                                              |          |
| `personal.actividades.gestionar`              | Asignar actividades y actualizar su estado                                                                 |          |
| `personal.catalogos.gestionar`                | Administrar departamentos, puestos, horarios y tipos de incidencia                                         |          |
| `contenido.paginas.consultar`                 | Consultar páginas del sitio y su vista previa                                                              |          |
| `contenido.paginas.editar`                    | Crear y editar páginas y sus secciones (borrador)                                                          |          |
| `contenido.paginas.publicar`                  | Publicar y despublicar páginas del sitio                                                                   |          |
| `contenido.legales.aprobar`                   | Aprobar la versión publicada de páginas legales                                                            | Sí       |
| `contenido.medios.gestionar`                  | Subir, editar y eliminar archivos de la biblioteca de medios                                               |          |
| `contenido.lineas.gestionar`                  | Gestionar líneas de negocio y escenas del proceso                                                          |          |
| `contenido.preguntas.gestionar`               | Gestionar preguntas frecuentes                                                                             |          |
| `contenido.banners.gestionar`                 | Gestionar anuncios de la tienda                                                                            |          |
| `contenido.seo.gestionar`                     | Editar SEO de páginas y la configuración SEO global                                                        |          |
| `reportes.ventas.consultar`                   | Consultar reportes de ventas y cobros por canal, producto, categoría, cliente, vendedor y método de pago   |          |
| `reportes.compras.consultar`                  | Consultar el reporte de compras por proveedor (importes solo con permiso de precios de compra)             |          |
| `reportes.inventario.consultar`               | Consultar reportes de existencias, kardex, rotación y lotes (valoración solo con permiso de costos)        |          |
| `reportes.produccion.consultar`               | Consultar reportes de órdenes de producción y uso de máquinas (varianzas solo con permiso de costos)       |          |
| `reportes.posventa.consultar`                 | Consultar reportes de devoluciones y garantías                                                             |          |
| `reportes.personal.consultar`                 | Consultar reportes de asistencia y ausencias (sueldos solo con permiso de compensaciones)                  |          |
| `reportes.exportar`                           | Exportar e imprimir los reportes que puede consultar (CSV, Excel y PDF)                                    | Sí       |
| `configuracion.empresa.consultar`             | Consultar los datos de la empresa                                                                          |          |
| `configuracion.empresa.editar`                | Editar los datos de la empresa                                                                             | Sí       |
| `configuracion.catalogos.gestionar`           | Gestionar unidades de medida, impuestos y categorías de materiales                                         |          |
| `configuracion.folios.gestionar`              | Gestionar series de folios                                                                                 | Sí       |
| `seguridad.usuarios.consultar`                | Consultar usuarios                                                                                         |          |
| `seguridad.usuarios.crear`                    | Crear usuarios administrativos                                                                             |          |
| `seguridad.usuarios.editar`                   | Editar datos de usuarios                                                                                   |          |
| `seguridad.usuarios.activar`                  | Activar o desactivar usuarios                                                                              | Sí       |
| `seguridad.usuarios.asignar_roles`            | Asignar y revocar roles de usuarios                                                                        | Sí       |
| `seguridad.usuarios.cerrar_sesiones`          | Cerrar las sesiones activas de un usuario                                                                  | Sí       |
| `seguridad.roles.consultar`                   | Consultar roles y sus permisos                                                                             |          |
| `seguridad.roles.crear`                       | Crear y duplicar roles                                                                                     | Sí       |
| `seguridad.roles.editar`                      | Editar roles y asignar permisos                                                                            | Sí       |
| `seguridad.roles.eliminar`                    | Eliminar roles sin usuarios                                                                                | Sí       |
| `seguridad.auditoria.consultar`               | Consultar la bitácora de auditoría                                                                         | Sí       |
| `seguridad.auditoria.configurar_retencion`    | Configurar la política de retención de auditoría                                                           | Sí       |

## Roles iniciales

| Rol                                                                                      | Sistema        | Permisos iniciales                                                                                                                                 |
| ---------------------------------------------------------------------------------------- | -------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Superadministrador                                                                       | Sí (protegido) | Todo el catálogo, siempre                                                                                                                          |
| Administrador                                                                            | No             | Todo el catálogo al crearse (editable)                                                                                                             |
| Ventas, Finanzas, Compras, Inventario, Producción, Atención al cliente, Recursos humanos | No             | `erp.acceder` más los `rolesSugeridos()` de cada módulo (ventas 13, finanzas 20, compras 13, inventario 12, producción 10, atención 9, RR. HH. 18) |
| Auditor                                                                                  | No             | `erp.acceder`, consultar usuarios, roles, auditoría, datos de la empresa y conteos físicos                                                         |
| Cliente                                                                                  | Sí             | Ninguno (sin acceso al ERP)                                                                                                                        |

Un rol puede **restringirse** (`roles.activo = false`, con motivo auditado): deja de otorgar permisos de inmediato
sin quitárselo a los usuarios. Los roles de sistema no se restringen.

## Reglas de protección (probadas en `tests/Feature/Admin`)

- Nadie otorga permisos o roles que excedan los suyos; nadie (salvo superadministrador) cambia sus propios roles.
- Datos, roles, estado y sesiones de un usuario son acciones independientes con permisos propios.

- Solo un superadministrador otorga o retira el rol de superadministrador y gestiona cuentas de superadministrador.
- No es posible retirar el rol ni desactivar al último superadministrador activo.
- Nadie puede desactivarse a sí mismo. La desactivación exige motivo, se audita y cierra sesiones.
- Roles de sistema: solo lectura. Roles con usuarios: no se eliminan.
- El registro público asigna exclusivamente el rol Cliente.
- Acceso al ERP: usuario activo + `erp.acceder` + 2FA confirmada (`KREA_EXIGIR_2FA_ERP`, verdadero por defecto).

## Primer superadministrador

```bash
php artisan migrate --seed            # catálogo y roles; no crea usuarios
php artisan krea:crear-superadministrador   # interactivo; contraseña ≥12 con mayúsculas, números y símbolos
```

Después debe iniciar sesión y activar 2FA en Configuración → Seguridad para entrar al ERP.

Pendiente: "activar/restringir" roles completos (requiere filtrar roles inactivos en la resolución de permisos).
