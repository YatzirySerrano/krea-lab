/**
 * Carga de Openpay.js y openpay-data.js desde su CDN oficial, solo en la página de pago (docs/OPENPAY.md §3.1–3.2).
 * Los datos de la tarjeta van directo a Openpay: a nuestro servidor solo llegan `token_id` y `device_session_id`.
 *
 * CSP necesaria en la página de pago: `script-src https://js.openpay.mx`; los dominios de `connect-src`/`frame-src`
 * que usan las librerías están NO VERIFICADOS (docs/OPENPAY.md §9.4).
 */

type RespuestaToken = { data: { id: string } };
type ErrorToken = { data?: { description?: string; error_code?: number } };

type OpenPayGlobal = {
    setId(id: string): void;
    setApiKey(llave: string): void;
    setSandboxMode(sandbox: boolean): void;
    deviceData: { setup(): string };
    token: {
        create(
            datos: Record<string, string>,
            exito: (respuesta: RespuestaToken) => void,
            error: (respuesta: ErrorToken) => void,
        ): void;
    };
};

declare global {
    interface Window {
        OpenPay?: OpenPayGlobal;
    }
}

function cargarScript(src: string): Promise<void> {
    return new Promise((resolve, reject) => {
        if (document.querySelector(`script[src="${src}"]`)) {
            resolve();

            return;
        }

        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () =>
            reject(new Error('No se pudo cargar el módulo de pago.'));
        document.head.appendChild(script);
    });
}

export type ConfiguracionOpenpay = {
    merchantId: string;
    llavePublica: string;
    sandbox: boolean;
    script: string;
    scriptAntifraude: string;
};

/** Inicializa Openpay y devuelve el `device_session_id` del antifraude. */
export async function iniciarOpenpay(
    configuracion: ConfiguracionOpenpay,
): Promise<string> {
    await cargarScript(configuracion.script);
    await cargarScript(configuracion.scriptAntifraude);

    const openpay = window.OpenPay;

    if (!openpay) {
        throw new Error('No se pudo cargar el módulo de pago.');
    }

    openpay.setId(configuracion.merchantId);
    openpay.setApiKey(configuracion.llavePublica);
    openpay.setSandboxMode(configuracion.sandbox);

    return openpay.deviceData.setup();
}

export type DatosTarjeta = {
    card_number: string;
    holder_name: string;
    expiration_year: string;
    expiration_month: string;
    cvv2: string;
};

/** Tokeniza la tarjeta en Openpay. La forma exacta de la respuesta (`data.id`) debe confirmarse en sandbox. */
export function tokenizarTarjeta(datos: DatosTarjeta): Promise<string> {
    return new Promise((resolve, reject) => {
        const openpay = window.OpenPay;

        if (!openpay) {
            reject(new Error('El módulo de pago no está listo.'));

            return;
        }

        openpay.token.create(
            datos,
            (respuesta) => resolve(respuesta.data.id),
            (error) =>
                reject(
                    new Error(
                        error.data?.description ??
                            'No se pudo validar la tarjeta.',
                    ),
                ),
        );
    });
}
