# Openpay México — guía de integración para KREA LAB

Investigación realizada el 2026-12-02. Cada afirmación técnica cita su fuente oficial. Lo que no se
pudo confirmar en una fuente oficial se marca **NO VERIFICADO**. No se inventaron endpoints,
parámetros ni mecanismos de seguridad.

Fuentes principales (abreviaturas usadas abajo):

| Clave     | URL                                                                               |
| --------- | --------------------------------------------------------------------------------- |
| [API]     | https://documents.openpay.mx/docs/api/ (versión estática: `/docs/api/index.html`) |
| [WH]      | https://documents.openpay.mx/docs/webhooks                                        |
| [3DS]     | https://documents.openpay.mx/docs/three-d-secure                                  |
| [JS]      | https://documents.openpay.mx/docs/openpay-js                                      |
| [AF]      | https://documents.openpay.mx/docs/fraud-tool                                      |
| [TIENDA]  | https://documents.openpay.mx/docs/charge-store                                    |
| [BANCO]   | https://documents.openpay.mx/docs/bank-charge                                     |
| [PRUEBAS] | https://documents.openpay.mx/docs/testing                                         |
| [SDK]     | https://github.com/open-pay/openpay-php                                           |
| [PKG]     | https://packagist.org/packages/openpay/sdk                                        |

> Nota: el sitio `documents.openpay.mx` es una SPA; el contenido se extrajo de la referencia
> estática `/docs/api/index.html` y de los bundles oficiales del propio sitio.

---

## 1. Ambientes y autenticación

| Ambiente   | URI base                         | Fuente                 |
| ---------- | -------------------------------- | ---------------------- |
| Sandbox    | `https://sandbox-api.openpay.mx` | [API] `#api-endpoints` |
| Producción | `https://api.openpay.mx`         | [API] `#api-endpoints` |

- Endpoint = URI base + `/v1/{MERCHANT_ID}` + recurso. Ej.: `POST https://sandbox-api.openpay.mx/v1/{MERCHANT_ID}/charges` — [API] `#api-endpoints`.
- Las credenciales de producción son **distintas** y se generan cuando se aprueba la solicitud de paso a producción — [API] `#api-endpoints`.
- Autenticación: **HTTP Basic**, usuario = llave privada (`sk_…`), contraseña vacía. Todas las peticiones por **HTTPS** — [API] `#autenticaci-n`.
- Cuerpo y respuestas en **JSON**, incluidos los errores — [API] `#introducci-n`.
- **Obligatorio** enviar el header `X-Forwarded-For` con la IP del dispositivo del cliente en toda integración por SDK o API directa (disposición antifraude) — [API] `#cargos`.

| Dato                           | Dónde se usa                                                          | ¿Puede llegar al navegador? |
| ------------------------------ | --------------------------------------------------------------------- | --------------------------- |
| `MERCHANT_ID`                  | Servidor (URL del API) y navegador (`OpenPay.setId`) — [JS]           | Sí                          |
| Llave pública (`pk_…`)         | Solo navegador con Openpay.js (`OpenPay.setApiKey`) — [JS], [PRUEBAS] | Sí                          |
| Llave privada (`sk_…`)         | Solo servidor (HTTP Basic) — [API] `#autenticaci-n`                   | **Nunca**                   |
| Usuario/contraseña del webhook | Solo servidor                                                         | **Nunca**                   |

- "Nunca debes utilizar tu llave privada con esta librería, debido a que la llave es visible del lado del cliente" — [JS].
- Error `1010` / HTTP 403: se usó la llave pública donde se requiere la privada, **o la privada desde JavaScript** — [API] `#generales`.

## 2. SDK oficial de PHP

| Dato                | Valor                                                                                | Fuente                                           |
| ------------------- | ------------------------------------------------------------------------------------ | ------------------------------------------------ |
| Paquete             | `openpay/sdk`                                                                        | [PKG]                                            |
| Última versión      | `3.1.1` (2024-10-28)                                                                 | [PKG] (`repo.packagist.org/p2/openpay/sdk.json`) |
| Requisitos          | `php >=5.2.1`, `ext-curl`, `ext-hash`                                                | `composer.json` de [SDK]                         |
| `minimum-stability` | `dev`; `require-dev` usa `phpunit/phpunit 4.8.*`                                     | `composer.json` de [SDK]                         |
| Último commit       | 2024-10-28: "Se agrega compatibilidad con php8.3", soporte IPv6 en `X-Forwarded-For` | historial de [SDK]                               |
| Repositorio         | No archivado; 19 issues/PR abiertos al 2026-12-02                                    | API de GitHub de [SDK]                           |

- **Compatibilidad con PHP 8.4: NO VERIFICADO.** La restricción `>=5.2.1` no excluye 8.4, pero el
  último cambio declarado es "compatibilidad con php8.3" y no hay commits desde 2024-10. Habría que
  probarlo en nuestro entorno (deprecaciones de 8.4 incluidas).
- Diseño del SDK (leído en el código fuente de [SDK]):
    - `Openpay::getInstance($id, $apiKey, $country, $publicIp)`; `$publicIp` se envía como `X-Forwarded-For` (`Openpay/Data/OpenpayApiConnector.php`).
    - Merchant ID, llave, país, IP y modo sandbox se guardan en **propiedades estáticas** (`Openpay/Data/Openpay.php`); el modo sandbox también se lee de la variable de entorno `OPENPAY_PRODUCTION_MODE`.
    - Timeout cURL fijo de 80 s y `CURLOPT_SSL_VERIFYPEER = TRUE`.

**Recomendación: cliente HTTP directo con `Illuminate\Support\Facades\Http`, sin SDK.** Motivos:

1. El estado global estático es frágil en workers de cola y procesos largos, y choca con la
   configuración por base de datos (credenciales cambiables desde el ERP).
2. Agregar una dependencia requiere aprobación (AGENTS.md); la superficie que usamos es pequeña
   (crear cargo, obtener cargo, capturar, reembolsar, listar por `order_id`).
3. PHP 8.4 no está verificado y el mantenimiento es esporádico.
4. `Http::fake()` permite pruebas Pest deterministas sin red.
5. Controlamos timeouts, reintentos, registro sin secretos y el header `X-Forwarded-For`.

## 3. Pagos con tarjeta

### 3.1 Tokenización con Openpay.js (navegador)

- Librería: `https://js.openpay.mx/openpay.v1.min.js` — [JS].
- Configuración: `OpenPay.setId('MERCHANT_ID')`, `OpenPay.setApiKey('PUBLIC_API_KEY')`, `OpenPay.setSandboxMode(true|false)` — [JS].
- Crear token: `OpenPay.token.create({...}, onSuccess, onError)` o `OpenPay.token.extractFormAndCreate(form, onSuccess, onError)` con inputs `data-openpay-card="card_number|holder_name|expiration_year|expiration_month|cvv2"` — [JS].
- La tarjeta va directo a Openpay, no pasa por nuestro servidor (reduce el alcance PCI) — [JS], [API] `#tokens`.
- El token es **de un solo uso**, se crea a nivel comercio y no se liga a un cliente — [API] `#tokens`.
- Validadores de cliente disponibles: `OpenPay.card.validateCardNumber`, `validateCVC`, `cardType` — [JS].
- **Regla para KREA LAB:** el formulario de tarjeta jamás debe enviar número/CVV a Laravel; solo `token_id` y `device_session_id`.

### 3.2 Device session id (antifraude)

- Librería: `https://js.openpay.mx/openpay-data.v1.min.js`; depende de openpay.js. Llamar primero a `setSandboxMode()` y luego `OpenPay.deviceData.setup(formId, hiddenFieldName)` o `OpenPay.deviceData.setup()` (devuelve el id) — [AF].
- El `device_session_id` se envía al servidor con los datos del pago y el servidor lo reenvía a Openpay — [AF].
- Es **requerido** en el cargo con token, longitud 32 — [API] `#con-id-de-tarjeta-o-token`.
- Si el antifraude rechaza: no hay forma de forzar la aprobación, solo pedir otra tarjeta — [AF]. Excepción: con error `3005`, el **mismo token** se puede reintentar con 3D Secure — [3DS].

### 3.3 Crear cargo con token

`POST /v1/{MERCHANT_ID}/charges` (comercio) o `/v1/{MERCHANT_ID}/customers/{CUSTOMER_ID}/charges` — [API] `#con-id-de-tarjeta-o-token`.

| Campo               | Reglas                                                                 | Fuente       |
| ------------------- | ---------------------------------------------------------------------- | ------------ |
| `method`            | `"card"` (requerido)                                                   | [API]        |
| `source_id`         | id del token o tarjeta guardada (requerido, long. 45)                  | [API]        |
| `amount`            | numérico > 0, **hasta dos decimales** (requerido)                      | [API]        |
| `currency`          | opcional: `MXN` o `USD`                                                | [API]        |
| `description`       | requerido, long. 250                                                   | [API]        |
| `order_id`          | opcional, long. 100, **único entre todas las transacciones**           | [API]        |
| `device_session_id` | requerido, long. 32                                                    | [API]        |
| `capture`           | opcional, default `true`; `false` = preautorización                    | [API]        |
| `customer`          | objeto requerido en cargos a nivel comercio (no crea cliente)          | [API]        |
| `metadata`          | opcional, campos antifraude personalizados (Openpay debe habilitarlos) | [API]        |
| `use_3d_secure`     | opcional, `true` para 3D Secure                                        | [API], [3DS] |
| `redirect_url`      | URL de regreso tras 3D Secure                                          | [API], [3DS] |

- El ejemplo `curl` de [API] incluye un objeto `http_context` (ip, navegador, pantalla, user agent), pero la tabla de parámetros no lo describe: **NO VERIFICADO** si es obligatorio ni cómo se valida.
- Header `X-Forwarded-For` obligatorio — [API] `#cargos`.

### 3.4 3D Secure

Flujo según [3DS]:

1. El servidor crea el cargo con `source_id` (token), `use_3d_secure: "true"` y `redirect_url`.
2. Respuesta: `status: "charge_pending"` y `payment_method: { "type": "redirect", "url": "…/charges/{id}/redirect/" }`. Guardar el `id` de la transacción.
3. Redirigir al cliente a `payment_method.url`; se autentica con su banco.
4. Openpay redirige a `redirect_url?id={TRANSACTION_ID}` (ej.: `http://www.openpay.mx/index.html?id=treqwygvw0hrjuvwbsf5`).
5. El comercio muestra la página de resultado.

Práctica de KREA LAB: el parámetro `id` del regreso **no prueba nada**; en el regreso se hace `GET /charges/{id}` con la llave privada y se verifica que `status`, `amount` y `order_id` coincidan con nuestro intento antes de mostrar "pagado".

### 3.5 Captura (preautorización) y cancelación

- Capturar: `POST /v1/{MERCHANT_ID}/charges/{TRANSACTION_ID}/capture`, `amount` opcional ≤ monto autorizado. Solo cargos a tarjeta — [API] `#confirmar-un-cargo`.
- Cancelar una preautorización = llamar a **Devolver un cargo** — [API] `#confirmar-un-cargo`.

### 3.6 Estados de la transacción

Valores documentados — [API] `#objeto-transaction-status` (en el JSON aparecen en minúsculas, p. ej. `"completed"`, `"charge_pending"`):

| Estado                                                                 | Significado                                                                                       |
| ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `in_progress`                                                          | En proceso (los cargos de tienda y banco nacen así — [API] `#cargo-en-tienda`, `#cargo-en-banco`) |
| `completed`                                                            | Ejecutada correctamente                                                                           |
| `charge_pending`                                                       | Cargo aún no pagado (p. ej. 3D Secure o redirect)                                                 |
| `failed`                                                               | Se intentó pagar y ocurrió un error (`error_message` trae la causa — [API] `#objeto-transacci-n`) |
| `cancelled`                                                            | Cargo no pagado que se canceló                                                                    |
| `refunded`                                                             | Reembolsada                                                                                       |
| `chargeback_pending` / `chargeback_accepted` / `chargeback_adjustment` | Contracargos                                                                                      |

## 4. Pagos en tienda (Paynet) y transferencia (SPEI)

### 4.1 Tienda — `method: "store"`

- `POST /v1/{MERCHANT_ID}/charges` con `method: "store"`, `amount`, `description`, `order_id` opcional, `due_date` opcional (ISO 8601; el servidor la convierte a hora del centro), `customer` — [API] `#cargo-en-tienda`.
- Respuesta: `status: "in_progress"`, `due_date`, y `payment_method` con `type: "store"`, `reference`, `paybin_reference`, `barcode_url`, `barcode_paybin_url` (código de barras Code 128) — [API] `#cargo-en-tienda`.
- Monto máximo por cargo en tienda: **$29,999.99 MXN** — [TIENDA].
- Recibo PDF de Openpay: `{DASHBOARD_PATH}/paynet-pdf/{MERCHANT_ID}/{REFERENCE}`, con `https://sandbox-dashboard.openpay.mx` o `https://dashboard.openpay.mx` — [TIENDA]. Un recibo propio debe incluir el nombre del servicio, los logotipos de las cadenas y el código de barras — [TIENDA].
- La notificación llega "minutos después" de que el cliente paga — [TIENDA].
- `due_date` por omisión (si no se envía): **NO VERIFICADO**.

### 4.2 Banco / SPEI — `method: "bank_account"`

- `POST /v1/{MERCHANT_ID}/charges` con `method: "bank_account"`, `amount`, `description`, `order_id` opcional, `due_date` opcional, `customer` opcional — [API] `#cargo-en-banco`.
- Respuesta: `status: "in_progress"` y `payment_method` con `type: "bank_transfer"`, `agreement` (convenio CIE), `bank`, `clabe`, `name` (referencia de 20 dígitos) — [API] `#cargo-en-banco`, [BANCO].
- Plazo máximo de pago: **30 días** — [BANCO].
- Expiración: un proceso diario marca como expiradas las transacciones usando como pivote el día anterior; viernes, sábado y domingo usan el jueves como pivote y el lunes usa el viernes. Una fecha de vencimiento en viernes se marca expirada hasta el lunes — [API] `#cargo-en-banco`. **Consecuencia:** nuestro sistema no debe asumir expiración exacta; liberar el inventario reservado con nuestra propia regla y reconciliar con `GET /charges/{id}`.
- Recibo PDF: el ejemplo oficial es `https://sandbox-dashboard.openpay.mx/spei-pdf/{MERCHANT_ID}/{TRANSACTION_ID}`; solo existe mientras la transacción esté pendiente — [BANCO].
- Cancelar por API un cargo de tienda o SPEI aún pendiente: **NO VERIFICADO** (no hay endpoint documentado; existe el estado `cancelled`).

## 5. Webhooks

### 5.1 Registro y verificación

- Por dashboard (perfil del comercio → Webhooks → "+Agregar Webhook") o por API: `POST /v1/{MERCHANT_ID}/webhooks` con `url`, `user`, `password`, `event_types`. También `GET`/`DELETE /webhooks/{WEBHOOK_ID}` y `GET /webhooks` — [WH], [API] `#webhooks`.
- Openpay solo invoca webhooks **verificados** (`status: verified|unverified`) — [API] `#webhooks`.
- Al registrarlo, Openpay hace un POST con `{"type":"verification","event_date":"…","verification_code":"UY1qqrxw"}`. Hay que guardar el código, responder **200 OK** y capturarlo en el dashboard ("Verificar"). Se puede pedir otro con "Reenviar Código" — [WH].
- Requisitos del endpoint: solo dominio (no IP), HTTPS con TLS 1.2 y certificado válido de CA pública. Puertos: 443, 8443 y 10443 según [API]; [WH] agrega 1518 y 1519. **Usar 443.**

### 5.2 Autenticación de los eventos

- **Solo se documenta HTTP Basic**: "Actualmente solo se soporta autenticación HTTP Basic" — [WH]; los campos `user`/`password` del objeto webhook — [API] `#objeto-webhook`.
- **Firma HMAC u otra firma criptográfica: NO VERIFICADO / no documentada.** No se debe implementar ni asumir.
- **Lista de IPs de origen de Openpay: NO VERIFICADO.**
- Si el POST de verificación también trae las credenciales Basic: **NO VERIFICADO** (validar en sandbox).
- Por lo anterior, el cuerpo del webhook es **una pista, no una prueba**: antes de marcar un pedido como pagado se vuelve a consultar `GET /v1/{MERCHANT_ID}/charges/{id}` con la llave privada.

### 5.3 Formato y entrega

- Payload: `type`, `event_date` (ISO 8601), `transaction` (objeto transacción; no viene en `verification`), `verification_code` (solo en `verification`) — [WH].
- **El evento no trae un id propio.** Openpay indica distinguirlo por `type` — [WH].
- Openpay reintenta hasta recibir éxito, así que **una notificación puede llegar más de una vez**. Hay que responder 200 siempre y aceptar tipos desconocidos y campos nuevos — [WH].

Eventos relevantes — [API] `#objeto-webhook`, [WH]:

| Evento                                                                                  | Uso en KREA LAB                                                              |
| --------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| `charge.created`                                                                        | Cargo programado (p. ej. referencia SPEI)                                    |
| `charge.succeeded`                                                                      | Cargo aplicado (tarjeta, banco o tienda) → re-consultar y confirmar          |
| `charge.failed`                                                                         | Cargo falló                                                                  |
| `charge.cancelled`                                                                      | Cargo cancelado                                                              |
| `charge.refunded`                                                                       | Reembolso de un cargo a tarjeta                                              |
| `charge.rescored.to.decline`                                                            | El cargo se recalificó y quedó declinado → re-consultar y revertir si aplica |
| `chargeback.created` / `chargeback.rejected` / `chargeback.accepted`                    | Contracargos (`accepted` = perdido por el comercio según [WH])               |
| `payout.created` / `payout.succeeded` / `payout.failed`                                 | Retiros a la cuenta del comercio (solo informativo)                          |
| `spei.received`, `transfer.succeeded`, `fee.*`, `order.*`, `subscription.charge.failed` | No usados por ahora; registrar e ignorar                                     |

## 6. Reembolsos, idempotencia, errores, moneda y montos

### 6.1 Reembolsos

- `POST /v1/{MERCHANT_ID}/charges/{TRANSACTION_ID}/refund`, con `description` opcional (250) y `amount` opcional (> 0 y ≤ cargo original; si se omite, es total) — [API] `#devolver-un-cargo`.
- **Solo cargos a tarjeta.** Puede tardar de 1 a 3 días hábiles en el estado de cuenta del cliente — [API] `#devolver-un-cargo`.
- La respuesta es el cargo con un objeto `refund` (`transaction_type: "refund"`) — [API] `#devolver-un-cargo`.
- Varios reembolsos parciales sobre el mismo cargo: **NO VERIFICADO**. Hasta probarlo en sandbox, permitir uno solo por cargo.
- Devolución de pagos en tienda o SPEI: no hay método documentado; se resuelve fuera de Openpay.
- Implementación: el reembolso se reserva localmente (`solicitado`, bajo bloqueo; cuenta para «uno por cargo») antes
  de llamar a la pasarela; clave idempotente por solicitud (`openpay:reembolso:{uuid}`). Ver FINANCIAL_RULES §5.3.

### 6.2 Idempotencia

- No hay header de idempotencia documentado (**NO VERIFICADO** que exista).
- Mecanismo documentado: `order_id` único entre todas las transacciones; si se repite, error **1006 / 409 Conflict** — [API] `#generales`.
- Búsqueda: `GET /v1/{MERCHANT_ID}/charges?order_id=…` — [API] `#listado-de-cargos`.
- **Estrategia:** `order_id = "KL-{intento_pago.uuid}"`, generado antes de llamar. Ante timeout o error de red no se reintenta a ciegas: se consulta por `order_id`, y si existe se adopta ese cargo.

### 6.3 Errores

Objeto: `category` (`request` | `internal` | `gateway`), `error_code`, `description`, `http_code`, `request_id`, `fraud_rules[]` — [API] `#objeto-error`.

| Código               | HTTP      | Causa                                                                                                                    |
| -------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------ |
| 1000 / 1004          | 500 / 503 | Error interno / servicio no disponible (reintentable con consulta por `order_id`)                                        |
| 1001 / 1003          | 400 / 422 | Petición o parámetros inválidos                                                                                          |
| 1002 / 1010          | 401 / 403 | Autenticación incorrecta / uso de llave equivocada                                                                       |
| 1005                 | 404       | Recurso no existe                                                                                                        |
| 1006                 | 409       | `order_id` duplicado                                                                                                     |
| 3001–3005, 3009–3011 | 402       | Tarjeta declinada, vencida, sin fondos, robada, fraudulenta (3005 = rechazo antifraude), perdida, restringida o retenida |
| 3006 / 3008 / 3012   | 412       | No permitida / no soportada en línea / requiere autorización del banco                                                   |
| 2004–2009            | 4xx       | Validaciones de tarjeta (Luhn, vencimiento, CVV; 2007 = tarjeta de prueba en producción)                                 |

Lista completa: [API] `#c-digos-de-error`. Al cliente se le muestra un mensaje genérico; `request_id` se guarda para soporte.

### 6.4 Moneda y montos

- Monedas: `MXN` y `USD`; el default es `MXN` — [API] `#con-id-de-tarjeta-o-token`, `#objeto-transacci-n`. KREA LAB enviará siempre `currency: "MXN"`.
- `amount` es **numérico en pesos con hasta dos decimales, no centavos** — [API]. Nuestro sistema guarda `BIGINT` en centavos (`docs/ARCHITECTURE.md`). Conversión (decisión nuestra):
    - Salida: `$pesos = bcdiv((string) $centavos, '100', 2)`; se manda como número JSON con 2 decimales.
    - Entrada: `(int) bcmul((string) $amount, '100', 0)` a partir de la representación en texto. Comparar siempre en centavos enteros contra `intentos_pago.monto_centavos`.

## 7. Comisiones

No se pudo leer la tabla de comisiones renderizada (https://www.openpay.mx/comisiones es una SPA), así que las tarifas quedan **NO VERIFICADO**. Los extractos del buscador sobre openpay.mx mencionan 2.9% + $2.50 MXN + IVA para tarjeta nacional y $8 MXN + IVA para SPEI, y la propia Openpay indica que las comisiones están sujetas a su análisis y aprobación. **Dependen del contrato del comercio**; no se programan en el sistema, se registran como gasto al conciliar.

## 8. Pruebas en sandbox

- Tarjetas válidas, por ejemplo `4111111111111111` (Visa) y `5555555555554444` (Mastercard); vencimiento posterior al mes actual y CVV de 3 dígitos (4 en AMEX). Hay tarjetas que simulan rechazos, antifraude y autenticación selectiva 3DS — [PRUEBAS].
- Sandbox envía webhooks igual que producción — [PRUEBAS].

## 9. Diseño propuesto para KREA LAB

### 9.1 Contrato

```php
namespace App\Services\Pagos;

interface PasarelaPagos
{
    public function crearCargoTarjeta(SolicitudCargoTarjeta $solicitud): ResultadoCargo; // token, device_session_id, 3DS
    public function crearCargoTienda(SolicitudCargoReferencia $solicitud): ResultadoCargo;
    public function crearCargoSpei(SolicitudCargoReferencia $solicitud): ResultadoCargo;
    public function obtenerCargo(string $idCargoPasarela): ResultadoCargo;          // fuente de verdad
    public function buscarCargoPorOrden(string $ordenId): ?ResultadoCargo;          // recuperación tras timeout
    public function capturarCargo(string $idCargoPasarela, ?int $montoCentavos = null): ResultadoCargo;
    public function reembolsarCargo(string $idCargoPasarela, ?int $montoCentavos, string $motivo): ResultadoReembolso;
}
```

- DTOs `readonly` con montos en **centavos**; la conversión a pesos solo existe dentro del adaptador.
- `ResultadoCargo`: `idCargoPasarela`, `ordenId`, `estado` (enum propio `EstadoCargoPasarela`), `montoCentavos`, `moneda`, `urlRedireccion3ds`, `referenciaTienda`, `urlCodigoBarras`, `clabe`, `convenioCie`, `referenciaSpei`, `venceEn`, `codigoError`, `idPeticion`.
- **`OpenpayPasarela`** (`App\Services\Pagos\Openpay\OpenpayPasarela`): `Http::baseUrl(...)->withBasicAuth($llavePrivada, '')->withHeaders(['X-Forwarded-For' => $ipCliente])->timeout(...)->acceptJson()`. Sin SDK. No registra en logs el cuerpo crudo con datos sensibles ni las llaves.
- **`SimuladorPasarela`** — **ADAPTADOR DE PRUEBA, SOLO LOCAL/TESTING.** Responde en memoria o desde una tabla y permite forzar estados. El service provider solo lo enlaza cuando `app()->environment(['local', 'testing'])` y `config('pagos.pasarela') === 'simulador'`; en cualquier otro ambiente lanza una excepción al arrancar. La UI muestra una franja "MODO SIMULADO". Nunca marca pedidos reales como pagados en producción.

### 9.2 Tablas

**`intentos_pago`**: `id`, `uuid` (único), `pedido_id` (FK), `pasarela` (`openpay`/`simulador`), `metodo` (`tarjeta`/`tienda`/`spei`), `orden_id_pasarela` (único, `KL-{uuid}`), `id_cargo_pasarela` (único, nullable), `estado` (enum), `monto_centavos` (BIGINT), `moneda` (`MXN`), `usa_3ds` (bool), `url_redireccion_3ds`, `referencia_pago` (JSON: referencia/código de barras/CLABE/convenio), `vence_en`, `codigo_error`, `id_peticion_pasarela`, `ip_cliente`, `confirmado_en`, timestamps. Un pedido puede tener varios intentos; a lo sumo uno en estado `completado`.

**`eventos_pasarela`**: `id`, `pasarela`, `clave_idempotencia` (**UNIQUE**), `tipo`, `id_cargo_pasarela` (index), `fecha_evento`, `carga_util` (JSON; cast `encrypted:array` si contiene datos personales), `estado_procesamiento` (`pendiente`/`procesado`/`ignorado`/`error`), `procesado_en`, `error`, timestamps.

- Como Openpay **no manda un id de evento** ([WH]), la clave se deriva así: `sha256(tipo | transaction.id | transaction.status | event_date)`. El `INSERT` con índice único descarta duplicados. La idempotencia real la da el paso 4 de §9.3: re-consultar y aplicar transiciones de estado solo hacia adelante.

**Reembolsos:** se registran en la tabla `reembolsos` definida en `docs/FINANCIAL_RULES.md` (decisión vinculante); debe incluir `intento_pago_id` e `id_reembolso_pasarela` (único) para la conciliación con Openpay.

**Configuración**: tabla `configuraciones_pasarela` (una fila por ambiente) con `merchant_id`, `llave_publica`, `llave_privada` (cast `encrypted`), `webhook_usuario`, `webhook_password` (cast `encrypted`), `modo` (`sandbox`/`produccion`), `actualizado_por`. Fallback a `config/services.php` → `env('OPENPAY_MERCHANT_ID')`, `OPENPAY_PRIVATE_KEY`, `OPENPAY_PUBLIC_KEY`, `OPENPAY_WEBHOOK_USER`, `OPENPAY_WEBHOOK_PASSWORD`, `OPENPAY_SANDBOX`. Editarla requiere permiso dedicado y 2FA, y queda en `registros_auditoria` sin guardar valores secretos. Al frontend solo se comparten `merchant_id`, `llave_publica` y `modo`.

### 9.3 Flujo del webhook (`POST /webhooks/openpay`)

1. Ruta fuera de las áreas autenticadas y excluida de CSRF, con rate limiting.
2. Validar Basic auth comparando con `hash_equals` contra la configuración. Si falla → 401 y registrar el intento, sin guardar el cuerpo.
3. `type === "verification"` → guardar `verification_code` (visible en el ERP para el administrador) y responder 200.
4. Otros tipos → insertar en `eventos_pasarela` (si es duplicado, responder 200 sin procesar), responder **200 de inmediato** y despachar el job `ProcesarEventoOpenpay`.
5. El job: si el evento trae `transaction.id`, llama `obtenerCargo(id)` con la llave privada, busca el `intento_pago` por `id_cargo_pasarela` u `orden_id_pasarela` y verifica **`order_id`, `amount` (en centavos) y `currency`**. Luego aplica la transición con `lockForUpdate` dentro de una transacción. Solo `completed` confirmado por el API marca el pedido como pagado. Discrepancias → estado `error` y alerta en el ERP.
6. Tipos desconocidos → `ignorado`, siempre con 200.
7. Un comando programado reconcilia los intentos `pendiente` (tienda/SPEI/3DS) con `GET /charges/{id}` por si se perdió un webhook.

### 9.4 Checklist que requiere credenciales reales de sandbox

- [ ] Autenticación Basic + `X-Forwarded-For` (IPv4 e IPv6) contra `sandbox-api.openpay.mx`.
- [ ] Openpay.js + openpay-data.js en nuestra página de checkout (CSP: permitir `js.openpay.mx` y los dominios a los que se conecten — **NO VERIFICADO** cuáles son).
- [ ] Si `http_context` es necesario o ayuda al antifraude.
- [ ] Cargo con token aprobado, declinado (3001/3003) y antifraude (3005) → reintento 3DS con el mismo token.
- [ ] Flujo 3DS completo y parámetro `id` en `redirect_url`.
- [ ] `order_id` duplicado → 1006 y recuperación con `?order_id=`.
- [ ] Formato real del `amount` en respuestas (decimales, número vs. texto).
- [ ] Cargo en tienda: `due_date` por omisión, recibo `paynet-pdf`, simulación de pago y webhook `charge.succeeded`.
- [ ] Cargo SPEI: datos CLABE/convenio, recibo `spei-pdf`, simulación de pago, expiración.
- [ ] Registro del webhook, recepción del `verification` y si ese POST trae las credenciales Basic.
- [ ] Reintentos y duplicados de webhooks; eventos `charge.refunded`, `charge.cancelled`, `charge.rescored.to.decline`.
- [ ] Reembolso total, parcial y si se permiten varios parciales.
- [ ] Captura parcial y cancelación de una preautorización.
- [ ] Si se adopta el SDK en el futuro: ejecutarlo en PHP 8.4 sin deprecaciones.
- [ ] Comisiones reales del contrato (manual, con Openpay).
