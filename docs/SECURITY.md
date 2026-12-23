# Seguridad

Documento del área de Seguridad, auditoría y operación. Despliegue y operación: `docs/DEPLOYMENT.md`.
Permisos: `docs/PERMISSIONS.md`. Pagos: `docs/OPENPAY.md`.

## 1. Modelo de amenazas

### Activos

| Activo                                                                | Dónde vive                                                         | Impacto si se compromete                    |
| --------------------------------------------------------------------- | ------------------------------------------------------------------ | ------------------------------------------- |
| Cuentas del personal (ERP) y del superadministrador                   | `users`, roles y permisos de Spatie                                | Control total del negocio                   |
| Credenciales de Openpay (llave privada, webhook)                      | `configuraciones_pasarela` cifradas con `APP_KEY`; respaldo `.env` | Cobros/reembolsos fraudulentos              |
| `APP_KEY`                                                             | `.env` del servidor                                                | Descifrado de credenciales y sesiones       |
| Costos, márgenes, precios de compra                                   | Catálogo, inventario, compras, producción, maquinaria              | Ventaja competitiva, negociación            |
| Datos personales y sueldos del personal (CURP, RFC, NSS, domicilio)   | `empleados`, `compensaciones_empleado` (cifrados donde aplica)     | Daño a personas, obligación legal (LFPDPPP) |
| Datos de clientes (contacto, direcciones, RFC)                        | `clientes`, `direcciones_cliente`, pedidos                         | Daño a personas, reputación                 |
| Archivos privados (diseños, expedientes, cotizaciones de proveedores) | `storage/app/private`                                              | Fuga de información                         |
| Bitácora de auditoría                                                 | `registros_auditoria` (inmutable)                                  | Pérdida de trazabilidad                     |
| Datos de tarjeta                                                      | **Nunca** llegan al servidor: openpay.js tokeniza en el navegador  | —                                           |

### Actores

- **Visitante anónimo / bot**: tienda pública, registro, login, recuperación, búsqueda, carrito, webhook.
- **Cliente autenticado**: portal `/cuenta`, checkout, pago.
- **Personal con rol limitado**: ERP con permisos parciales; puede intentar ver más de lo que su rol permite
  (costos, sueldos) o escalar privilegios.
- **Administrador / superadministrador**: máximo privilegio; amenaza de error humano o cuenta robada.
- **Openpay**: llama al webhook; sus mensajes no se creen sin re-consultar el cargo.
- **Quien obtenga un respaldo, un registro o acceso a la base**: no debe encontrar secretos en claro.

### Superficies y amenazas → medidas

| Superficie / amenaza                                            | Medidas (sección)                                                                                                |
| --------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Fuerza bruta y relleno de credenciales en el login              | Límite por correo+IP y por IP; 2FA obligatoria en ERP; passkeys (§2, §4)                                         |
| Enumeración de cuentas                                          | Mensaje genérico en login; respuesta neutra en recuperación de contraseña (§4)                                   |
| Abuso de registro, recuperación, búsqueda, carrito, exportación | Limitadores por ruta (§4)                                                                                        |
| XSS / inyección de scripts                                      | Vue escapa por omisión; Markdown restringido; CSP con nonce sin `unsafe-inline` en scripts (§3)                  |
| Clickjacking                                                    | `frame-ancestors 'self'` y `X-Frame-Options: SAMEORIGIN` (§3)                                                    |
| Robo de sesión                                                  | Cookies `secure` (producción), `HttpOnly`, `SameSite=lax`, regeneración al iniciar sesión, HSTS (§2, §3)         |
| CSRF                                                            | Middleware `web`; solo el webhook está exento y usa Basic + re-consulta del cargo                                |
| Escalación de privilegios en el ERP                             | `PrevenirEscalacionPrivilegios`, policies, `Gate::before` restringido (§5)                                       |
| Quedarse sin superadministrador                                 | Regla del último superadministrador con bloqueo transaccional; el personal no se autoelimina (§5)                |
| Fuga de costos/sueldos/datos personales en props de Inertia     | Controladores filtran por permiso; prueba automática sobre todas las rutas GET del ERP (§7)                      |
| Fuga de secretos o datos sensibles por la bitácora              | Clasificador único: secretos/datos personales/sueldos nunca se guardan; costos solo se muestran con permiso (§6) |
| Manipulación de la bitácora                                     | Inmutabilidad en modelo, builder y triggers de BD (§6)                                                           |
| Webhook falsificado o repetido                                  | Basic con `hash_equals`, límite por IP, idempotencia, re-consulta del cargo (docs/OPENPAY.md §9.3)               |
| Pagos marcados por redirección                                  | Solo `completed` confirmado consultando el cargo (docs/OPENPAY.md)                                               |
| Archivos privados accesibles por URL                            | Disco `local` fuera de `public/`, descargas por ruta autorizada; verificado por `krea:verificar-entorno` (§8)    |
| Configuración insegura en producción                            | `krea:verificar-entorno` (§8); simulador de pagos prohibido fuera de local/testing                               |

### Riesgos residuales aceptados

- **Enumeración por registro**: el alta pública responde «el correo ya está registrado». Se mitiga con el límite de
  registro (5/min y 30/h por IP); eliminarla exigiría un alta por enlace de correo (cambio de experiencia).
- **`style-src-attr 'unsafe-inline'`**: Vue, reka-ui y Three.js fijan estilos de elementos. Los atributos `style`
  no ejecutan código; los `<style>` y `<script>` sí exigen nonce.
- **Dominios de Openpay NO VERIFICADOS** en la CSP del paso de pago (§3).
- Un usuario de base de datos con `TRIGGER`/`DROP` puede retirar los triggers de inmutabilidad (§6).
- Sin WAF ni detección de anomalías; los límites son por IP (detrás de un proxy hay que configurar `trustProxies`).

## 2. Autenticación y sesiones

| Control                | Implementación                                                                                                                                          |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Autenticación          | Fortify: login, verificación de correo, restablecimiento, 2FA TOTP con confirmación, passkeys                                                           |
| 2FA obligatoria en ERP | `App\Http\Middleware\AccesoErp` redirige a Seguridad sin 2FA confirmada. **En producción se exige siempre**, aunque `KREA_EXIGIR_2FA_ERP=false`         |
| Cuentas desactivadas   | `AsegurarUsuarioActivo` cierra la sesión (cubre passkeys y «recordarme»); al desactivar se borran sesiones de BD; `Gate::before` niega todo a inactivos |
| Sesión                 | Fortify regenera el identificador al iniciar sesión e invalida al cerrar. Cookie `secure` por omisión en producción, `HttpOnly`, `SameSite=lax`         |
| Registro público       | Solo crea clientes (rol Cliente)                                                                                                                        |
| Altas administrativas  | Contraseña aleatoria de 40 caracteres + enlace de restablecimiento; nadie conoce la contraseña del nuevo usuario                                        |
| Autoeliminación        | Solo clientes. El personal (acceso al ERP) y los superadministradores se desactivan desde el ERP (`ProfileDeleteRequest`)                               |
| Mass assignment        | `activo`, `email_verified_at`, roles y contraseñas nunca se asignan desde `fillable`                                                                    |
| SQL injection / XSS    | Eloquent con parámetros enlazados; Vue escapa; `v-html` solo con contenido saneado (`MarkdownRestringido`)                                              |
| Correlación            | `X-Correlation-Id` por solicitud (Context de Laravel, se propaga a colas)                                                                               |

## 3. Cabeceras de seguridad y CSP

`App\Http\Middleware\CabecerasSeguridad` (middleware global, `config/seguridad.php`) en toda respuesta:

| Cabecera                     | Valor                                                                                        |
| ---------------------------- | -------------------------------------------------------------------------------------------- |
| `Content-Security-Policy`    | Ver abajo; nonce aleatorio de 40 caracteres por solicitud                                    |
| `X-Content-Type-Options`     | `nosniff`                                                                                    |
| `Referrer-Policy`            | `strict-origin-when-cross-origin`                                                            |
| `Permissions-Policy`         | `camera=(), microphone=(), geolocation=(), usb=(), payment=()` (`payment=(self)` en el pago) |
| `X-Frame-Options`            | `SAMEORIGIN` (además de `frame-ancestors 'self'`)                                            |
| `Cross-Origin-Opener-Policy` | `same-origin`                                                                                |
| `Strict-Transport-Security`  | `max-age=31536000; includeSubDomains`, **solo en producción y por HTTPS**                    |

Política base:

```
default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self';
script-src 'self' 'nonce-…'; style-src 'self' 'nonce-…'; style-src-attr 'unsafe-inline';
img-src 'self' data: blob: [CSP_ORIGENES_IMAGENES]; font-src 'self' data:; connect-src 'self';
frame-src 'self'; worker-src 'self' blob:; manifest-src 'self'
```

- El nonce lo usan `@vite` y `@fonts` (`Vite::useCspNonce`), el `<script>` y el `<style>` de `resources/views/app.blade.php`
  y la barra de progreso de Inertia (`nonce` en `createInertiaApp`, leído de `<meta property="csp-nonce">`).
- Fuentes: autoalojadas por el plugin de fuentes de Vite (`/build`); sin orígenes externos.
- Three.js (héroe 3D): WebGL sin `eval` ni orígenes externos; `blob:`/`data:` permitidos para texturas.
- JSON-LD (`<script type="application/ld+json">`) y los datos de página de Inertia no se ejecutan: no requieren nonce.
- Servidor de Vite en desarrollo: se agrega su origen (y `ws:`) y estilos en línea; nunca en producción.
- Vistas de error del framework (≥ 400 no Inertia): `style-src 'unsafe-inline'` para sus estilos en línea. Las páginas
  de excepción en modo depuración (≥ 500 con `APP_DEBUG`) no llevan CSP.
- **Openpay solo en el paso de pago** (`tienda.pagos.show`, configurable en `seguridad.csp.rutas_openpay`):
  `script-src https://js.openpay.mx` (documentado en docs/OPENPAY.md §3.1–3.2) y
  `connect-src https://api.openpay.mx https://sandbox-api.openpay.mx`. Como la CSP pertenece al documento y no a la
  visita Inertia, una visita Inertia a esa ruta se responde con `409 X-Inertia-Location`: el navegador carga el
  documento completo con la política de pago. El resto del sitio, el portal y el ERP no permiten Openpay.
- **NO VERIFICADO**: a qué dominios se conectan o qué marcos incrustan openpay.js y openpay-data.js (antifraude). Puede
  requerir más orígenes en `connect-src`, `frame-src` o `img-src`. Procedimiento: en staging con sandbox,
  `CSP_SOLO_REPORTE=true` y `CSP_URI_REPORTE`, completar un pago, agregar los dominios reportados a
  `CSP_OPENPAY_EXTRA` (se suman a script/connect/frame solo en el pago), documentarlos aquí y volver a aplicar la política.
- `form-action 'self'`: si un flujo 3DS de Openpay enviara un formulario a su dominio, también debe agregarse (NO VERIFICADO).

Pruebas: `tests/Feature/Seguridad/CabecerasSeguridadTest.php` (cabeceras, nonce único, Openpay solo en pago, 409,
HSTS solo en producción HTTPS, modo solo-reporte) y `tests/Browser/PoliticaContenidoTest.php`, que hace que Chromium
reporte cada violación a una ruta de prueba y exige cero en tienda, héroe 3D, autenticación, ERP y una compra completa
con el simulador (los bloqueos de CSP no aparecen como errores de JavaScript, así que `assertNoSmoke` no los detecta).

## 4. Límites de abuso y enumeración

| Superficie                                 | Límite                                  | Dónde                                          |
| ------------------------------------------ | --------------------------------------- | ---------------------------------------------- |
| Login                                      | 5/min por correo+IP **y** 20/min por IP | `FortifyServiceProvider` (`login`)             |
| Desafío 2FA                                | 5/min por intento de login              | `FortifyServiceProvider` (`two-factor`)        |
| Passkeys                                   | 10/min por credencial+IP                | `FortifyServiceProvider` (`passkeys`)          |
| Registro                                   | 5/min y 30/h por IP                     | `LimitarAbuso` → `registro`                    |
| Recuperación y restablecimiento            | 5/min por IP y 10/h por correo          | `LimitarAbuso` → `recuperacion-contrasena`     |
| Búsqueda pública (`/buscar`)               | 60/min por IP                           | `LimitarAbuso` → `busqueda-publica`            |
| Carrito (agregar, cambiar, quitar)         | 60/min por usuario o IP                 | `LimitarAbuso` → `carrito` (+ `throttle:60,1`) |
| Exportaciones (toda ruta `*.exportar[.*]`) | 10/min por usuario                      | `LimitarAbuso` → `exportaciones`               |
| Checkout y pago                            | 10/min                                  | `routes/tienda.php`                            |
| Webhook de Openpay                         | 120/min por IP                          | `PagosServiceProvider` (`webhooks-openpay`)    |
| Cambio de contraseña                       | 6/min                                   | `routes/settings.php`                          |

Contrato para nuevas exportaciones (módulo de Reportes): nombrar la ruta `….exportar` o `….exportar.<formato>`;
queda limitada sin tocar código de Seguridad. Límites ajustables en `config/seguridad.php`.

Enumeración: el login responde siempre «credenciales no coinciden»; la recuperación de contraseña responde siempre
«Si el correo corresponde a una cuenta, te enviaremos un enlace…» (`RespuestaNeutraRecuperacionContrasena`), exista o
no la cuenta y aunque el envío esté limitado. Registro: ver riesgos residuales (§1).

Pruebas: `tests/Feature/Seguridad/LimitesAbusoTest.php`.

## 5. Autorización y prevención de escalación de privilegios

`App\Actions\Seguridad\PrevenirEscalacionPrivilegios` (probado en `EscalacionPrivilegiosTest`):

- Fuera del superadministrador, nadie otorga a un rol o a una persona permisos que no posee.
- Nadie salvo un superadministrador modifica sus propios roles. Retirar privilegios siempre es posible con el permiso de la acción.
- Acciones de usuario independientes: datos, roles, estado y sesiones, cada una con ruta, policy y prueba.
- Cuentas desactivadas: `User::hasPermissionTo()` devuelve falso (el `Gate::before` de Spatie corre antes que el de la app).
- `Gate::before` de la aplicación solo concede al superadministrador nombres del catálogo; las habilidades de policy
  (bitácora inmutable, roles de sistema, no auto-desactivarse) se evalúan siempre.
- Cerrar sesiones elimina las filas de `sessions` y rota `remember_token`.
- **Último superadministrador**: no se le puede retirar el rol ni desactivar. La comprobación corre dentro de la
  transacción con `lockForUpdate` sobre los superadministradores activos, de modo que dos retiros simultáneos no dejan
  el sistema sin superadministrador. El superadministrador (y todo el personal) no puede eliminar su cuenta desde
  Ajustes. Solo un superadministrador otorga o retira ese rol.

## 6. Auditoría y clasificador de datos sensibles

`App\Services\Auditoria\RegistradorAuditoria` es el único escritor de `registros_auditoria`. Registra usuario, acción,
módulo, entidad, valores anteriores/nuevos, contexto, motivo, IP, agente, correlación y origen.

**Clasificador único** `App\Services\Auditoria\ClasificadorDatosAuditoria` (categorías en `App\Enums\CategoriaDatoAuditoria`),
declarativo por módulo de auditoría y columna (`*` = todos los módulos):

| Categoría      | Al guardar                    | Al mostrar (`AuditoriaController`)                                                                                                                                                                                                                                                   | Ejemplos declarados                                                                                                                                                                            |
| -------------- | ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Secreto`      | Siempre `[OCULTO]`            | `[OCULTO]`                                                                                                                                                                                                                                                                           | `password`, `remember_token`, `two_factor_*`; y toda clave con `password`, `contrasena`, `token`, `secret`, `llave`, `private_key`, `api_key`, `cvv`, `cvc`, `numero_tarjeta`, `recovery_code` |
| `DatoPersonal` | `[OCULTO]` (nulo se conserva) | `[OCULTO]`                                                                                                                                                                                                                                                                           | `curp`, `rfc`, `nss`, `fecha_nacimiento`, `domicilio`, `contacto_emergencia_*`                                                                                                                 |
| `Sueldo`       | `[OCULTO]` (nulo se conserva) | `[OCULTO]`                                                                                                                                                                                                                                                                           | `sueldo_base_centavos`                                                                                                                                                                         |
| `Costo`        | Se guarda                     | Con `catalogo.productos.consultar_costos`, `inventario.costos.consultar`, `produccion.costos.consultar` o `comercial.costos.consultar`; además `compras.precios.consultar` en compras, `maquinaria.maquinas.administrar` en maquinaria y `comercial.margenes.consultar` en comercial | `costo_estimado_centavos`, costos de máquinas y mantenimientos, `valor` de tarifas de costeo                                                                                                   |
| `PrecioCompra` | Se guarda                     | Con `compras.precios.consultar`, `compras.ordenes.gestionar` o `inventario.costos.consultar`                                                                                                                                                                                         | `subtotal/impuestos/total_centavos` y precios unitarios en el módulo de compras                                                                                                                |
| `Publico`      | Se guarda                     | Siempre                                                                                                                                                                                                                                                                              | costo de envío cobrado al cliente (`tienda`), sobreprecio de personalización (`catalogo`), RFC de la empresa (`configuracion`), cuenta de cobros con tarjeta de una caja                       |

- Red de seguridad para claves no declaradas: los fragmentos de secreto se ocultan siempre; `costo`, `margen` y
  `utilidad` se restringen al mostrarse. Se aplica también a claves anidadas del contexto.
- Al mostrar se vuelven a ocultar secretos y datos personales de registros anteriores al clasificador.
- `Auditable` y `OcultaValoresEnAuditoria` siguen excluyendo campos por modelo; el clasificador es la capa común.
- **Cobertura**: `ClasificadorDatosAuditoriaTest` recorre los 75 modelos `Auditable`, lista las columnas cuyo nombre
  coincide con `costo|margen|utilidad|sueldo|salario|llave|password|contrasena|token|secret|curp|rfc|nss|
  fecha_nacimiento|domicilio|contacto_emergencia|tarjeta|clabe|cvv` y falla si alguna se audita sin estar declarada.
  Una columna nueva así exige declararla en el clasificador (o excluirla de la auditoría).
- **Inmutabilidad**: eventos del modelo, builder `ConsultaAuditoria` y triggers `BEFORE UPDATE/DELETE` en MySQL (y
  SQLite en pruebas); sin llave foránea en `usuario_id`. Fuera de alcance: un usuario de BD con `TRIGGER`/`DROP`
  (en producción la app usa uno sin esos privilegios, docs/DEPLOYMENT.md §23).
- Retención configurable en `/admin/configuracion/auditoria` (mínimo 24 meses); **no existe depuración automática**.

## 7. Fugas de datos sensibles en las props de Inertia

`tests/Feature/Seguridad/FugasPropsErpTest.php` crea un rol con **todo** el catálogo salvo los permisos de costos,
márgenes, precios de compra, sueldos, datos personales y reportes financieros (`comercial.costos/margenes.consultar`,
`catalogo.productos.consultar_costos`, `inventario.costos.consultar`, `compras.precios.consultar`,
`compras.ordenes.gestionar`, `produccion.costos.consultar`, `produccion.tarifas.editar`, `maquinaria.maquinas.administrar`,
`maquinaria.mantenimientos.registrar`, `finanzas.reportes.consultar`, `personal.datos_sensibles.consultar`,
`personal.compensaciones.*`). Recorre cada ruta GET con middleware `erp` (`Route::getRoutes()`), resuelve los
parámetros con el registro más reciente de cada modelo, carga también las props diferidas con una recarga parcial y
busca recursivamente claves que coincidan con `costo|margen|utilidad|sueldo|salario|precio_compra|precio_adquisicion|
curp|rfc|nss|fecha_nacimiento|domicilio|contacto_emergencia|password|secret|llave_privada|private_key|api_key` con
valor no nulo. Cinco escenarios de datos (venta de mostrador y pedido entregado; devolución con reembolso y nota de
crédito; orden de compra recibida; solicitud con cotización de proveedor, cotización a cliente, conteo físico y método
de envío; pedido pagado en producción): 114–125 páginas por escenario, **cero fugas**. Una prueba de control confirma
que el mismo detector sí encuentra costos para un superadministrador.

Excepciones documentadas (no son fugas): el RFC de clientes y proveedores en sus fichas y en el detalle/comprobante de
ventas (`admin.comercial.clientes.*`, `admin.comercial.ventas.show|comprobante`, `admin.compras.proveedores.*`): es un
dato fiscal del expediente comercial y de compras. **Pendiente de decisión del líder**: si el RFC de un cliente
persona física debe exigir un permiso adicional.

Rutas no visitadas por falta de datos de fábrica: descargas de archivos (no son Inertia) y
`admin.posventa.garantias.show` (sin fábrica de reclamaciones).

## 8. Operación segura

- `php artisan krea:verificar-entorno` (docs/DEPLOYMENT.md §19): `APP_DEBUG`, `APP_KEY`, HTTPS, sesión, MySQL,
  superadministrador con 2FA, permisos sincronizados, cola y trabajadores, latido del programador, pasarela no
  simulada, discos privados, correo, registros y CSP. Código ≠ 0 ante cualquier falla; nunca imprime secretos.
- Simulador de pagos: la aplicación se niega a arrancar con él fuera de local/testing (`PagosServiceProvider`).
- Respaldos cifrados y restauración ensayada: docs/DEPLOYMENT.md §16.

## 9. Pendientes

- Verificar en sandbox los dominios que usan openpay.js/openpay-data.js y los flujos 3DS (§3, docs/OPENPAY.md §9.4).
- Decidir si el RFC de clientes persona física requiere permiso (§7).
- Exportaciones auditadas de la bitácora (el límite ya aplica a cualquier ruta `*.exportar`).
- Almacenamiento S3 privado y URLs temporales si se adopta (requiere aprobar la dependencia).
- `trustProxies` si se coloca un proxy o CDN delante de Nginx.
