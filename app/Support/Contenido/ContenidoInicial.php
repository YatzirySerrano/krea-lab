<?php

namespace App\Support\Contenido;

use App\Enums\MetodoIntentoPago;
use App\Enums\SuperficieSeccion;
use App\Enums\TipoSeccion;
use Closure;

/**
 * Contenido inicial publicable del sitio (lo usa `krea:publicar-contenido-inicial`).
 *
 * Reglas de redacción: español de México, sobrio y concreto, solo sobre lo que KREA LAB es (impresión 3D y grabado
 * láser; piezas personalizadas, prototipos, regalos y artículos con marca). No contiene precios, plazos, cifras,
 * años de experiencia, clientes, testimonios, garantías, materiales específicos, premios ni productos disponibles:
 * los productos, colecciones, métodos de envío y medios de pago se resuelven en vivo desde el ERP. Los dos textos de
 * marca son los del propietario. Todo es editable después desde el ERP (Tienda en línea → Páginas).
 *
 * Los enlaces a páginas del CMS que no estén publicadas no se muestran (`SerializadorContenido`), por eso «Solicitar
 * cotización» apunta a la página de contacto aunque todavía no esté publicada.
 *
 * @phpstan-type SeccionInicial array{tipo: TipoSeccion, variante: string, superficie: SuperficieSeccion, efectos: array<string, bool>, datos: array<string, mixed>}
 * @phpstan-type PaginaInicial array{seo_descripcion: string|null, secciones: list<SeccionInicial>}
 */
final class ContenidoInicial
{
    public const string TITULAR = 'Si lo puedes imaginar, podemos darle forma';

    public const string ESLOGAN = 'KREA LAB — Hecho para ti.';

    public const string URL_CATALOGO = '/catalogo';

    public const string URL_COTIZAR = '/paginas/contacto';

    /** Páginas que se quedan en borrador: dependen de hechos o textos legales que solo puede aportar el propietario. */
    public const array SIEMPRE_EN_BORRADOR = [
        'nuestra-historia' => 'Requiere la historia real de KREA LAB.',
        'preguntas-frecuentes' => 'Requiere respuestas con datos del propietario (tiempos, materiales, políticas).',
        'corte-laser' => 'La línea de corte láser aún no está disponible.',
        'cambios-y-devoluciones' => 'Texto legal pendiente de redacción y aprobación del propietario.',
        'garantias' => 'Texto legal pendiente de redacción y aprobación del propietario.',
        'aviso-de-privacidad' => 'Texto legal pendiente de redacción y aprobación del propietario.',
        'terminos-y-condiciones' => 'Texto legal pendiente de redacción y aprobación del propietario.',
    ];

    /**
     * Resumen de las líneas de negocio creadas por `ContenidoSeeder` (slug => [resumen, archivo de imagen]).
     *
     * @var array<string, array{resumen: string, imagen: string}>
     */
    public const array LINEAS = [
        'impresion-3d' => [
            'resumen' => 'Piezas construidas capa por capa a partir de un modelo digital: prototipos, piezas funcionales y objetos personalizados.',
            'imagen' => 'impresora-3d.webp',
        ],
        'grabado-laser' => [
            'resumen' => 'Textos, logotipos e ilustraciones grabados con precisión para personalizar regalos y artículos con tu marca.',
            'imagen' => 'grabado-laser-madera.webp',
        ],
        'corte-laser' => [
            'resumen' => 'Piezas cortadas a partir de tu diseño. Esta línea estará disponible próximamente.',
            'imagen' => 'corte-laser.webp',
        ],
    ];

    /**
     * Escenas del proceso de fabricación (descriptivas, sin plazos).
     *
     * @var list<array{palabra: string, frase: string, imagen: string}>
     */
    public const array ESCENAS = [
        ['palabra' => 'Idea', 'frase' => 'Nos cuentas qué quieres crear y para qué lo necesitas.', 'imagen' => 'diseno-boceto.webp'],
        ['palabra' => 'Diseño', 'frase' => 'Preparamos el archivo y elegimos el proceso adecuado para la pieza.', 'imagen' => 'filamento-bobinas.webp'],
        ['palabra' => 'Fabricación', 'frase' => 'La pieza se construye capa por capa o se graba con láser.', 'imagen' => 'impresion-capas.webp'],
        ['palabra' => 'Acabado', 'frase' => 'Revisamos cada detalle, damos el acabado y preparamos la entrega.', 'imagen' => 'acabado-manual.webp'],
    ];

    /**
     * Páginas publicables por slug. `$medio` resuelve el archivo de `database/seeders/medios/` a su id en la
     * biblioteca (null si no se importó). `$metodosPago` son los métodos habilitados en la pasarela.
     *
     * @param  Closure(string): ?int  $medio
     * @param  list<MetodoIntentoPago>  $metodosPago
     * @return array<string, PaginaInicial>
     */
    public static function paginas(Closure $medio, array $metodosPago): array
    {
        $cotizar = ['texto' => 'Solicitar cotización', 'url' => self::URL_COTIZAR];
        $explorar = ['texto' => 'Explorar productos', 'url' => self::URL_CATALOGO];

        $paginas = [
            'inicio' => [
                'seo_descripcion' => 'KREA LAB convierte ideas en productos físicos personalizados con impresión 3D y grabado láser.',
                'secciones' => [
                    self::seccion(TipoSeccion::Hero, 'escena', SuperficieSeccion::Marino, ['revelado' => true, 'parallax' => true, 'escena3d' => true], [
                        'titular' => self::TITULAR,
                        'subtitulo' => 'Impresión 3D y grabado láser para piezas personalizadas, prototipos, regalos y artículos con tu marca.',
                        'eslogan' => self::ESLOGAN,
                        'cta_primario' => $explorar,
                        'cta_secundario' => $cotizar,
                        'medio_respaldo_id' => $medio('impresion-boquilla.webp'),
                    ]),
                    self::seccion(TipoSeccion::Manifiesto, 'centrado', SuperficieSeccion::Crema, ['revelado' => true], [
                        'texto' => 'KREA LAB convierte ideas en productos físicos personalizados. Escuchamos lo que quieres lograr, lo llevamos a un diseño que se pueda fabricar y lo producimos con impresión 3D o grabado láser, pieza por pieza.',
                        'medio_id' => null,
                    ]),
                    self::seccion(TipoSeccion::IndiceLineas, 'lista', SuperficieSeccion::Blanco, ['revelado' => true], [
                        'titulo' => 'Lo que hacemos',
                    ]),
                    self::seccion(TipoSeccion::Galeria, 'mosaico', SuperficieSeccion::Marino, ['revelado' => true, 'parallax' => true], [
                        'titulo' => 'En el taller',
                        'texto' => 'Capas que se depositan una sobre otra y un haz que marca la superficie línea por línea: así toma forma cada encargo.',
                        'imagenes' => self::imagenes($medio, [
                            'grabado-laser-madera.webp' => 'Grabado láser',
                            'impresion-capas.webp' => 'Impresión 3D, capa por capa',
                            'grabado-laser-detalle.webp' => 'Detalle de un grabado',
                            'impresion-piezas.webp' => 'Piezas recién impresas',
                            'acabado-manual.webp' => 'Acabado a mano',
                        ]),
                        'barrido_laser' => true,
                    ]),
                    self::seccion(TipoSeccion::Proceso, 'secuencia', SuperficieSeccion::Crema, ['revelado' => true, 'fijar' => true], [
                        'titulo' => 'De la idea a la pieza',
                    ]),
                    self::seccion(TipoSeccion::Colecciones, 'rejilla', SuperficieSeccion::Blanco, ['revelado' => true], [
                        'titulo' => 'Colecciones',
                        'coleccion_ids' => [],
                    ]),
                    self::seccion(TipoSeccion::Productos, 'rejilla', SuperficieSeccion::Crema, ['revelado' => true], [
                        'titulo' => 'Productos destacados',
                        'texto' => null,
                        'enlace' => ['texto' => 'Ver catálogo', 'url' => self::URL_CATALOGO],
                        'fuente' => 'destacados',
                        'limite' => 8,
                    ]),
                    self::seccionPersonalizacion($medio, $cotizar, ['texto' => 'Conoce la personalización', 'url' => '/servicios/personalizacion']),
                    self::seccion(TipoSeccion::Envios, 'lista', SuperficieSeccion::Crema, ['revelado' => true], [
                        'titulo' => 'Envíos',
                        'texto' => 'Elige cómo recibir tu pedido. El costo de envío se calcula al confirmar la compra, según la dirección de entrega y el contenido del pedido.',
                        'enlace' => ['texto' => 'Más sobre envíos', 'url' => '/paginas/envios'],
                    ]),
                    self::seccion(TipoSeccion::Marquee, 'predeterminada', SuperficieSeccion::Marino, [], [
                        'linea_solida' => 'Impresión 3D · Grabado láser · Piezas personalizadas',
                        'linea_contorno' => 'Hecho para ti',
                    ]),
                    self::llamado('¿Tienes una idea?', 'Cuéntanos qué quieres crear y te ayudamos a darle forma.', $cotizar, $explorar),
                ],
            ],

            'impresion-3d' => self::servicio(
                $medio,
                'Impresión 3D',
                'Piezas que se construyen capa por capa a partir de un modelo digital: prototipos, piezas funcionales, figuras y objetos personalizados.',
                'impresora-3d.webp',
                'Del modelo digital a la pieza',
                "La impresión 3D deposita material capa sobre capa hasta formar la pieza. Sirve para validar una idea antes de producirla, para fabricar piezas únicas o en pocas unidades y para lograr formas que serían difíciles de obtener por otros medios.\n\nSi ya tienes un modelo, lo revisamos contigo; si solo tienes la idea, te ayudamos a definirla.",
                'impresion-capas.webp',
                false,
                ['impresion-boquilla.webp' => 'Boquilla en plena impresión', 'impresion-piezas.webp' => 'Piezas impresas', 'filamento-bobinas.webp' => 'Preparación del material'],
                'Impresión 3D en KREA LAB: prototipos, piezas funcionales y objetos personalizados a partir de un modelo digital.',
            ),
            'grabado-laser' => self::servicio(
                $medio,
                'Grabado láser',
                'Textos, logotipos e ilustraciones grabados con precisión sobre la superficie de la pieza.',
                'grabado-laser-madera.webp',
                'Precisión en cada trazo',
                "El láser marca la superficie siguiendo tu diseño: nombres, fechas, logotipos o ilustraciones. Es una forma precisa de personalizar regalos, identificar piezas y llevar tu marca a objetos de uso diario.\n\nCuéntanos qué pieza quieres grabar y revisamos juntos el diseño antes de fabricarla.",
                'grabado-laser-detalle.webp',
                true,
                ['maquina-laser.webp' => 'Equipo de grabado láser', 'grabado-laser-detalle.webp' => 'Detalle de un grabado', 'personalizacion-pieza.webp' => 'Pieza personalizada'],
                'Grabado láser en KREA LAB: textos, logotipos e ilustraciones grabados con precisión para personalizar piezas.',
            ),
            'personalizacion' => [
                'seo_descripcion' => 'Piezas personalizadas con tu nombre, tu diseño o tu idea, fabricadas con impresión 3D y grabado láser.',
                'secciones' => [
                    self::heroServicio($medio, 'Personalización', 'Piezas con tu nombre, tu diseño o tu idea, hechas una por una.', null),
                    self::seccionPersonalizacion($medio, $cotizar, $explorar),
                    self::textoMedio($medio, 'Tu idea, en una pieza real', "Partimos de lo que imaginas: un boceto, una fotografía de referencia, un texto o un logotipo. Con eso definimos si conviene imprimir la pieza en 3D, grabarla con láser o combinar ambos procesos.\n\nAntes de fabricar revisas la propuesta, para que el resultado sea el que esperas.", 'diseno-boceto.webp', false, 'medio_izquierda'),
                    self::llamado('Empecemos por tu idea', 'Cuéntanos qué te gustaría personalizar.', $cotizar, $explorar),
                ],
            ],
            'prototipos-y-piezas-funcionales' => self::servicio(
                $medio,
                'Prototipos y piezas funcionales',
                'Convierte un diseño en una pieza física para probarla, ajustarla y mejorarla.',
                'impresion-piezas.webp',
                'Probar antes de producir',
                "Un prototipo impreso permite revisar forma, tamaño y ensamble antes de invertir en una producción mayor. También fabricamos piezas funcionales a partir de tu modelo digital.\n\nComparte tu archivo o tu idea y revisamos contigo la mejor forma de fabricarla.",
                'impresion-capas.webp',
                false,
                [],
                'Prototipos y piezas funcionales impresos en 3D a partir de tu diseño, para probar, ajustar y mejorar.',
            ),
            'articulos-con-tu-marca' => self::servicio(
                $medio,
                'Artículos con tu marca',
                'Tu logotipo grabado o impreso en piezas para tu negocio, tu equipo o tus clientes.',
                'grabado-laser-detalle.webp',
                'Tu marca en objetos reales',
                "Llevamos tu identidad a piezas personalizadas: artículos para regalar a clientes, detalles para eventos o elementos para tu espacio de trabajo.\n\nTrabajamos con el archivo de tu logotipo y revisamos contigo cómo se verá antes de fabricar.",
                'personalizacion-pieza.webp',
                true,
                [],
                'Artículos personalizados con tu logotipo, grabados con láser o impresos en 3D para tu negocio, tu equipo o tus clientes.',
            ),
            'regalos' => self::servicio(
                $medio,
                'Regalos',
                'Detalles personalizados para celebrar a alguien con algo hecho especialmente para esa persona.',
                'personalizacion-pieza.webp',
                'Un regalo que solo puede ser suyo',
                "Un nombre, una fecha, una frase o un diseño especial convierten un objeto en un recuerdo.\n\nRevisa el catálogo o cuéntanos tu idea y la hacemos a la medida.",
                'grabado-laser-madera.webp',
                true,
                [],
                'Regalos personalizados con grabado láser e impresión 3D: un nombre, una fecha o un diseño especial.',
            ),
            'decoracion' => self::servicio(
                $medio,
                'Decoración',
                'Piezas decorativas diseñadas para tu espacio, impresas en 3D o grabadas con láser.',
                'impresion-piezas.webp',
                'Objetos para tu espacio',
                "Desde piezas pequeñas para un escritorio hasta detalles para tu casa o tu negocio: diseñamos y fabricamos objetos decorativos a partir de tu idea.\n\nCuéntanos dónde estará la pieza y qué estilo buscas.",
                'impresora-3d.webp',
                false,
                [],
                'Piezas decorativas personalizadas, impresas en 3D o grabadas con láser, para tu casa o tu negocio.',
            ),
            'soluciones-empresariales' => self::servicio(
                $medio,
                'Soluciones empresariales',
                'Fabricación de piezas personalizadas para empresas, equipos y eventos.',
                'maquina-laser.webp',
                'Piezas para tu operación',
                "Prototipos para el desarrollo de producto, artículos con tu marca, identificación de piezas o pedidos para eventos.\n\nCuéntanos qué necesita tu empresa y preparamos una cotización de acuerdo con el proyecto.",
                'impresion-piezas.webp',
                false,
                [],
                'Piezas personalizadas para empresas: prototipos, artículos con tu marca e identificación de piezas con impresión 3D y grabado láser.',
            ),

            'nosotros' => [
                'seo_descripcion' => 'KREA LAB convierte ideas en productos físicos personalizados con impresión 3D y grabado láser.',
                'secciones' => [
                    self::seccion(TipoSeccion::Hero, 'tipografico', SuperficieSeccion::Marino, ['revelado' => true], [
                        'titular' => self::TITULAR,
                        'subtitulo' => null,
                        'eslogan' => self::ESLOGAN,
                        'cta_primario' => null,
                        'cta_secundario' => null,
                        'medio_respaldo_id' => null,
                    ]),
                    self::seccion(TipoSeccion::TextoLargo, 'angosto', SuperficieSeccion::Blanco, ['revelado' => true], [
                        'titulo' => 'Nosotros',
                        'markdown' => "KREA LAB convierte ideas en productos físicos personalizados.\n\nTrabajamos con impresión 3D y grabado láser para fabricar piezas personalizadas, prototipos, regalos y artículos con marca. Cada encargo parte de una idea: la escuchamos, la llevamos a un diseño que se pueda fabricar y la producimos pieza por pieza.",
                    ]),
                    self::seccion(TipoSeccion::IndiceLineas, 'rejilla', SuperficieSeccion::Crema, ['revelado' => true], [
                        'titulo' => 'Lo que hacemos',
                    ]),
                    self::seccion(TipoSeccion::Proceso, 'rejilla', SuperficieSeccion::Blanco, ['revelado' => true], [
                        'titulo' => 'Cómo trabajamos',
                    ]),
                    self::llamado('¿Tienes una idea?', 'Cuéntanos qué quieres crear y te ayudamos a darle forma.', $cotizar, $explorar),
                ],
            ],
            'contacto' => [
                'seo_descripcion' => 'Cuéntanos tu idea y solicita una cotización de impresión 3D o grabado láser.',
                'secciones' => [
                    self::seccion(TipoSeccion::TextoLargo, 'angosto', SuperficieSeccion::Blanco, ['revelado' => true], [
                        'titulo' => 'Cuéntanos tu idea',
                        'markdown' => "Para preparar una cotización nos ayuda saber:\n\n- Qué pieza quieres y para qué la usarás.\n- Medidas aproximadas y cantidad.\n- Bocetos, fotografías, referencias o archivos de diseño, si los tienes.\n- Si la pieza lleva un texto, un nombre o un logotipo.\n\nEscríbenos por los medios de contacto publicados en este sitio.",
                    ]),
                    self::seccionPersonalizacion($medio, null, $explorar),
                ],
            ],
            'envios' => [
                'seo_descripcion' => 'Métodos de envío disponibles en la tienda en línea de KREA LAB.',
                'secciones' => [
                    self::seccion(TipoSeccion::TextoLargo, 'angosto', SuperficieSeccion::Blanco, ['revelado' => true], [
                        'titulo' => 'Cómo recibir tu pedido',
                        'markdown' => "Al finalizar tu compra eliges cómo recibir tu pedido entre los métodos disponibles. El costo de envío se calcula según la dirección de entrega y el contenido del pedido, y se muestra antes de pagar.\n\nPuedes consultar tus pedidos desde tu cuenta.",
                    ]),
                    self::seccion(TipoSeccion::Envios, 'lista', SuperficieSeccion::Crema, ['revelado' => true], [
                        'titulo' => 'Métodos de envío',
                        'texto' => null,
                        'enlace' => ['texto' => 'Ir al catálogo', 'url' => self::URL_CATALOGO],
                    ]),
                ],
            ],
        ];

        $formasPago = self::formasDePago($metodosPago);

        if ($formasPago !== null) {
            $paginas['formas-de-pago'] = $formasPago;
        }

        return $paginas;
    }

    /**
     * Formas de pago: solo describe los métodos habilitados en la pasarela (Openpay). Sin métodos, no hay página.
     *
     * @param  list<MetodoIntentoPago>  $metodos
     * @return PaginaInicial|null
     */
    public static function formasDePago(array $metodos): ?array
    {
        if ($metodos === []) {
            return null;
        }

        $descripciones = [
            MetodoIntentoPago::Tarjeta->value => '**Tarjeta de crédito o débito.** Los datos de la tarjeta se capturan en el formulario seguro de Openpay; KREA LAB no los almacena.',
            MetodoIntentoPago::Tienda->value => '**Efectivo en tiendas de conveniencia.** Al confirmar el pedido recibes una referencia de pago para pagar en tienda.',
            MetodoIntentoPago::Spei->value => '**Transferencia SPEI.** Al confirmar el pedido recibes los datos para hacer la transferencia desde tu banca en línea.',
        ];

        $lista = implode("\n", array_map(fn (MetodoIntentoPago $metodo): string => '- '.$descripciones[$metodo->value], $metodos));

        return [
            'seo_descripcion' => 'Formas de pago en línea disponibles en la tienda de KREA LAB.',
            'secciones' => [
                self::seccion(TipoSeccion::TextoLargo, 'angosto', SuperficieSeccion::Blanco, ['revelado' => true], [
                    'titulo' => 'Pagos en línea',
                    'markdown' => "Los pagos de la tienda en línea se procesan con Openpay. Puedes pagar con:\n\n{$lista}\n\nTu pedido se confirma cuando el pago queda acreditado.",
                ]),
            ],
        ];
    }

    /**
     * Archivos de imagen que usa el contenido inicial.
     *
     * @return list<string>
     */
    public static function archivosUsados(): array
    {
        $archivos = [];
        $registrar = function (string $archivo) use (&$archivos): ?int {
            $archivos[] = $archivo;

            return null;
        };

        self::paginas($registrar, MetodoIntentoPago::cases());

        return array_values(array_unique([...$archivos, ...array_column(self::LINEAS, 'imagen'), ...array_column(self::ESCENAS, 'imagen')]));
    }

    /**
     * @param  Closure(string): ?int  $medio
     * @param  array<string, string>  $galeria  archivo => pie
     * @return PaginaInicial
     */
    private static function servicio(
        Closure $medio,
        string $titulo,
        string $subtitulo,
        string $imagenHero,
        string $tituloTexto,
        string $texto,
        string $imagenTexto,
        bool $barridoLaser,
        array $galeria,
        string $seo,
    ): array {
        $secciones = [
            self::heroServicio($medio, $titulo, $subtitulo, $imagenHero),
            self::textoMedio($medio, $tituloTexto, $texto, $imagenTexto, $barridoLaser),
        ];

        if ($galeria !== []) {
            $secciones[] = self::seccion(TipoSeccion::Galeria, 'franja', SuperficieSeccion::Crema, ['revelado' => true, 'parallax' => true], [
                'titulo' => null,
                'texto' => null,
                'imagenes' => self::imagenes($medio, $galeria),
                'barrido_laser' => $barridoLaser,
            ]);
        }

        $secciones[] = self::seccion(TipoSeccion::Proceso, 'secuencia', SuperficieSeccion::Blanco, ['revelado' => true], [
            'titulo' => 'De la idea a la pieza',
        ]);
        $secciones[] = self::llamado(
            '¿Tienes un proyecto en mente?',
            'Cuéntanos qué necesitas y preparamos una cotización.',
            ['texto' => 'Solicitar cotización', 'url' => self::URL_COTIZAR],
            ['texto' => 'Explorar productos', 'url' => self::URL_CATALOGO],
        );

        return ['seo_descripcion' => $seo, 'secciones' => $secciones];
    }

    /**
     * @param  Closure(string): ?int  $medio
     * @return SeccionInicial
     */
    private static function heroServicio(Closure $medio, string $titulo, string $subtitulo, ?string $imagen): array
    {
        $idImagen = $imagen !== null ? $medio($imagen) : null;

        return self::seccion(TipoSeccion::Hero, $idImagen !== null ? 'imagen' : 'tipografico', SuperficieSeccion::Marino, ['revelado' => true, 'parallax' => $idImagen !== null], [
            'titular' => $titulo,
            'subtitulo' => $subtitulo,
            'eslogan' => self::ESLOGAN,
            'cta_primario' => ['texto' => 'Solicitar cotización', 'url' => self::URL_COTIZAR],
            'cta_secundario' => ['texto' => 'Explorar productos', 'url' => self::URL_CATALOGO],
            'medio_respaldo_id' => $idImagen,
        ]);
    }

    /**
     * @param  Closure(string): ?int  $medio
     * @return SeccionInicial
     */
    private static function textoMedio(Closure $medio, string $titulo, string $texto, string $imagen, bool $barridoLaser, string $variante = 'medio_derecha'): array
    {
        return self::seccion(TipoSeccion::TextoMedio, $variante, SuperficieSeccion::Blanco, ['revelado' => true], [
            'titulo' => $titulo,
            'texto' => $texto,
            'medio_id' => $medio($imagen),
            'enlace' => null,
            'barrido_laser' => $barridoLaser,
        ]);
    }

    /**
     * @param  Closure(string): ?int  $medio
     * @param  array{texto: string, url: string}|null  $primario
     * @param  array{texto: string, url: string}|null  $secundario
     * @return SeccionInicial
     */
    private static function seccionPersonalizacion(Closure $medio, ?array $primario, ?array $secundario): array
    {
        return self::seccion(TipoSeccion::Personalizacion, 'pasos', SuperficieSeccion::Agua, ['revelado' => true], [
            'titulo' => 'Una pieza hecha para ti',
            'texto' => 'Si no encuentras lo que buscas en el catálogo, la hacemos a la medida.',
            'pasos' => [
                ['titulo' => 'Cuéntanos tu idea', 'texto' => 'Descríbenos la pieza y para qué la usarás. Si los tienes, comparte bocetos, medidas o referencias.'],
                ['titulo' => 'Revisamos y cotizamos', 'texto' => 'Definimos si conviene impresión 3D, grabado láser o ambos, y te enviamos una cotización.'],
                ['titulo' => 'Apruebas', 'texto' => 'Revisas la propuesta y, cuando estás de acuerdo, la confirmas.'],
                ['titulo' => 'Fabricamos', 'texto' => 'Producimos tu pieza, revisamos el acabado y la preparamos para la entrega.'],
            ],
            'medio_id' => $medio('personalizacion-pieza.webp'),
            'cta_primario' => $primario,
            'cta_secundario' => $secundario,
        ]);
    }

    /**
     * @param  array{texto: string, url: string}  $primario
     * @param  array{texto: string, url: string}  $secundario
     * @return SeccionInicial
     */
    private static function llamado(string $titulo, string $texto, array $primario, array $secundario): array
    {
        return self::seccion(TipoSeccion::Llamado, 'centrado', SuperficieSeccion::Marino, ['revelado' => true], [
            'titulo' => $titulo,
            'texto' => $texto,
            'cta_primario' => $primario,
            'cta_secundario' => $secundario,
        ]);
    }

    /**
     * @param  Closure(string): ?int  $medio
     * @param  array<string, string>  $archivos  archivo => pie
     * @return list<array{medio_id: int|null, pie: string}>
     */
    private static function imagenes(Closure $medio, array $archivos): array
    {
        $imagenes = [];

        foreach ($archivos as $archivo => $pie) {
            $imagenes[] = ['medio_id' => $medio($archivo), 'pie' => $pie];
        }

        return $imagenes;
    }

    /**
     * @param  array<string, bool>  $efectos
     * @param  array<string, mixed>  $datos
     * @return SeccionInicial
     */
    private static function seccion(TipoSeccion $tipo, string $variante, SuperficieSeccion $superficie, array $efectos, array $datos): array
    {
        return ['tipo' => $tipo, 'variante' => $variante, 'superficie' => $superficie, 'efectos' => $efectos, 'datos' => $datos];
    }
}
