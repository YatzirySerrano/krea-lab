<?php

namespace App\Services\Pagos;

use RuntimeException;

/**
 * El cargo consultado en la pasarela no coincide con el intento local (orden, monto o moneda). Nunca se aplica un
 * pago con discrepancias: el evento queda en `error` y se revisa en el ERP.
 */
class DiscrepanciaPagoPasarela extends RuntimeException {}
