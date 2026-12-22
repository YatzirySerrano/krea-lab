import {
    ACESFilmicToneMapping,
    BufferAttribute,
    CatmullRomCurve3,
    Color,
    ConeGeometry,
    CylinderGeometry,
    DirectionalLight,
    Group,
    HemisphereLight,
    Mesh,
    MeshStandardMaterial,
    PerspectiveCamera,
    Scene,
    SRGBColorSpace,
    TubeGeometry,
    Vector3,
    WebGLRenderer,
} from 'three';
import type { BufferGeometry, Material } from 'three';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';

/**
 * Escena del hero: una pieza geométrica ORIGINAL (vasija torcida de seis lóbulos)
 * que se construye capa por capa como una impresión 3D por deposición de filamento.
 * Cada capa es un cordón (tubo) cerrado; un shader descarta lo aún no depositado y
 * calienta (crema) el filamento recién extruido. No representa el logotipo.
 *
 * Módulo cargado con import() dinámico: three nunca entra al bundle inicial.
 */
export type ColoresEscena = {
    filamento: string;
    acento: string;
    caliente: string;
    profundo: string;
    cama: string;
    luz: string;
};

export type OpcionesEscena = {
    lienzo: HTMLCanvasElement;
    contenedor: HTMLElement;
    colores: ColoresEscena;
    calidad: 'alta' | 'baja';
    /** Renderiza la pieza terminada una sola vez (móvil). */
    estatica: boolean;
};

export type ControlEscena = {
    reanudar: () => void;
    pausar: () => void;
    /** 0–1 a lo largo del recorrido fijado del hero (cámara y salida). */
    establecerProgresoScroll: (progreso: number) => void;
    /** Coordenadas normalizadas −1…1 del puntero sobre el hero. */
    establecerPuntero: (x: number, y: number) => void;
    destruir: () => void;
};

const ALTURA_CAPA = 0.045;
const DURACION_CONSTRUCCION = 4.8;

export function webglDisponible(): boolean {
    try {
        const lienzo = document.createElement('canvas');

        return Boolean(
            lienzo.getContext('webgl2') ?? lienzo.getContext('webgl'),
        );
    } catch {
        return false;
    }
}

function perfil(t: number): number {
    // Vasija: base amplia, cintura y boca ligeramente abierta.
    return 0.95 + 0.32 * Math.sin(Math.PI * (0.15 + t * 0.85)) - 0.18 * t;
}

function puntosCapa(
    indice: number,
    total: number,
    segmentos: number,
): Vector3[] {
    const t = indice / Math.max(1, total - 1);
    const radio = perfil(t);
    const giro = t * Math.PI * 0.75;
    const y = indice * ALTURA_CAPA;
    const puntos: Vector3[] = [];

    for (let s = 0; s < segmentos; s++) {
        const angulo = (s / segmentos) * Math.PI * 2;
        const lobulo = 1 + 0.085 * Math.cos(6 * angulo + giro);

        puntos.push(
            new Vector3(
                Math.cos(angulo) * radio * lobulo,
                y,
                Math.sin(angulo) * radio * lobulo,
            ),
        );
    }

    return puntos;
}

function suavizar(t: number): number {
    return 1 - Math.pow(1 - t, 3);
}

export function crearEscenaFabricacion(
    opciones: OpcionesEscena,
): ControlEscena {
    const { lienzo, contenedor, colores, calidad, estatica } = opciones;
    const totalCapas = calidad === 'alta' ? 72 : 44;
    const segmentosTubo = calidad === 'alta' ? 160 : 80;
    const segmentosRadiales = calidad === 'alta' ? 6 : 4;

    const renderer = new WebGLRenderer({
        canvas: lienzo,
        antialias: calidad === 'alta',
        alpha: true,
        powerPreference: 'high-performance',
    });
    renderer.setPixelRatio(
        Math.min(window.devicePixelRatio || 1, calidad === 'alta' ? 1.75 : 1.5),
    );
    renderer.outputColorSpace = SRGBColorSpace;
    renderer.toneMapping = ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.05;
    renderer.setClearColor(0x000000, 0);

    const escena = new Scene();
    const camara = new PerspectiveCamera(30, 1, 0.1, 60);
    const pieza = new Group();
    escena.add(pieza);

    // Iluminación: cielo crema / suelo profundo, luz principal cálida y contraluz verde agua.
    escena.add(
        new HemisphereLight(
            new Color(colores.luz),
            new Color(colores.profundo),
            0.9,
        ),
    );
    const principal = new DirectionalLight(new Color(colores.luz), 2.4);
    principal.position.set(3.5, 6, 4.5);
    escena.add(principal);
    const contraluz = new DirectionalLight(new Color(colores.acento), 1.6);
    contraluz.position.set(-4, 2.5, -3.5);
    escena.add(contraluz);

    // Capas de filamento.
    const curvas: CatmullRomCurve3[] = [];
    const tubos: BufferGeometry[] = [];
    const tonoFilamento = new Color(colores.filamento);
    const tonoAcento = new Color(colores.acento);
    const tonoProfundo = new Color(colores.profundo).lerp(tonoFilamento, 0.55);

    for (let i = 0; i < totalCapas; i++) {
        const curva = new CatmullRomCurve3(
            puntosCapa(i, totalCapas, 72),
            true,
            'catmullrom',
            0.5,
        );
        curvas.push(curva);

        const tubo = new TubeGeometry(
            curva,
            segmentosTubo,
            ALTURA_CAPA * 0.52,
            segmentosRadiales,
            true,
        );
        const uv = tubo.getAttribute('uv');
        const cantidad = uv.count;
        const orden = new Float32Array(cantidad);
        const color = new Float32Array(cantidad * 3);
        // Primeras capas más profundas y una franja de cambio de filamento.
        const tono =
            i < 4 ? tonoProfundo : i % 18 === 9 ? tonoAcento : tonoFilamento;

        for (let v = 0; v < cantidad; v++) {
            orden[v] = i + uv.getX(v);
            color[v * 3] = tono.r;
            color[v * 3 + 1] = tono.g;
            color[v * 3 + 2] = tono.b;
        }

        tubo.setAttribute('aOrden', new BufferAttribute(orden, 1));
        tubo.setAttribute('color', new BufferAttribute(color, 3));
        tubos.push(tubo);
    }

    const geometriaPieza = mergeGeometries(tubos);
    tubos.forEach((tubo) => tubo.dispose());

    const uniformes = {
        uProgreso: { value: estatica ? totalCapas + 1 : 0 },
        uCaliente: { value: new Color(colores.caliente) },
    };

    const materialPieza = new MeshStandardMaterial({
        vertexColors: true,
        roughness: 0.38,
        metalness: 0.04,
    });
    materialPieza.onBeforeCompile = (shader): void => {
        shader.uniforms.uProgreso = uniformes.uProgreso;
        shader.uniforms.uCaliente = uniformes.uCaliente;
        shader.vertexShader = `attribute float aOrden;\nvarying float vOrden;\n${shader.vertexShader.replace(
            '#include <begin_vertex>',
            '#include <begin_vertex>\nvOrden = aOrden;',
        )}`;
        shader.fragmentShader = `uniform float uProgreso;\nuniform vec3 uCaliente;\nvarying float vOrden;\n${shader.fragmentShader
            .replace(
                'void main() {',
                'void main() {\n  if (vOrden > uProgreso) discard;',
            )
            .replace(
                '#include <color_fragment>',
                '#include <color_fragment>\n  diffuseColor.rgb = mix(diffuseColor.rgb, uCaliente, smoothstep(0.9, 0.0, uProgreso - vOrden) * 0.75);',
            )}`;
    };

    const mallaPieza = new Mesh(geometriaPieza, materialPieza);
    pieza.add(mallaPieza);

    // Cama de impresión.
    const geometriaCama = new CylinderGeometry(1.85, 1.85, 0.05, 72);
    const materialCama = new MeshStandardMaterial({
        color: new Color(colores.cama),
        roughness: 0.85,
        metalness: 0.1,
    });
    const cama = new Mesh(geometriaCama, materialCama);
    cama.position.y = -ALTURA_CAPA;
    pieza.add(cama);

    // Boquilla.
    const geometriaBoquilla = new ConeGeometry(0.075, 0.2, 20);
    geometriaBoquilla.rotateX(Math.PI);
    const materialBoquilla = new MeshStandardMaterial({
        color: new Color(colores.caliente),
        roughness: 0.3,
        metalness: 0.6,
    });
    const boquilla = new Mesh(geometriaBoquilla, materialBoquilla);
    boquilla.visible = !estatica;
    pieza.add(boquilla);

    const alturaPieza = totalCapas * ALTURA_CAPA;
    const objetivo = new Vector3(0, alturaPieza * 0.45, 0);

    let progresoScroll = 0;
    let punteroX = 0;
    let punteroY = 0;
    let inclinacionX = 0;
    let inclinacionY = 0;
    let rotacion = -0.6;
    let tiempoConstruccion = 0;
    let ultimo = 0;
    let corriendo = false;

    function colocarCamara(): void {
        const distancia = 7.6 + progresoScroll * 1.6;
        const altura = alturaPieza * 0.75 + progresoScroll * 2.4;

        camara.position.set(0, altura, distancia);
        camara.lookAt(
            objetivo.x,
            objetivo.y + progresoScroll * 0.6,
            objetivo.z,
        );
    }

    function redimensionar(): void {
        const ancho = Math.max(1, contenedor.clientWidth);
        const alto = Math.max(1, contenedor.clientHeight);

        renderer.setSize(ancho, alto, false);
        camara.aspect = ancho / alto;
        camara.updateProjectionMatrix();
        renderizar();
    }

    function renderizar(): void {
        colocarCamara();
        renderer.render(escena, camara);
    }

    function cuadro(ahora: number): void {
        const delta =
            ultimo === 0 ? 0 : Math.min(0.05, (ahora - ultimo) / 1000);
        ultimo = ahora;

        if (tiempoConstruccion < DURACION_CONSTRUCCION) {
            tiempoConstruccion += delta;
            const avance = suavizar(
                Math.min(1, tiempoConstruccion / DURACION_CONSTRUCCION),
            );
            const capas = avance * totalCapas;
            uniformes.uProgreso.value = capas;

            const indice = Math.min(totalCapas - 1, Math.floor(capas));
            const curva = curvas[indice];

            if (curva) {
                const punto = curva.getPointAt(Math.min(0.999, capas - indice));
                boquilla.position.set(punto.x, punto.y + 0.13, punto.z);
            }
        } else {
            uniformes.uProgreso.value = totalCapas + 1;
            boquilla.position.y +=
                (alturaPieza + 0.9 - boquilla.position.y) * 0.04;
        }

        rotacion += delta * 0.14;
        inclinacionX += (punteroY * 0.16 - inclinacionX) * 0.05;
        inclinacionY += (punteroX * 0.28 - inclinacionY) * 0.05;
        pieza.rotation.set(
            inclinacionX,
            rotacion + inclinacionY + progresoScroll * 0.8,
            0,
        );

        renderizar();
    }

    const observador = new ResizeObserver(() => redimensionar());
    observador.observe(contenedor);
    redimensionar();

    function reanudar(): void {
        if (estatica || corriendo) {
            return;
        }

        corriendo = true;
        ultimo = 0;
        renderer.setAnimationLoop(cuadro);
    }

    function pausar(): void {
        corriendo = false;
        renderer.setAnimationLoop(null);
    }

    if (estatica) {
        pieza.rotation.set(0, rotacion + 0.9, 0);
        renderizar();
    }

    return {
        reanudar,
        pausar,
        establecerProgresoScroll(progreso: number): void {
            progresoScroll = Math.min(1, Math.max(0, progreso));

            if (!corriendo) {
                renderizar();
            }
        },
        establecerPuntero(x: number, y: number): void {
            punteroX = x;
            punteroY = y;
        },
        destruir(): void {
            pausar();
            observador.disconnect();
            escena.traverse((objeto) => {
                if (objeto instanceof Mesh) {
                    (objeto.geometry as BufferGeometry).dispose();
                    const materiales = Array.isArray(objeto.material)
                        ? (objeto.material as Material[])
                        : [objeto.material as Material];
                    materiales.forEach((material) => material.dispose());
                }
            });
            renderer.dispose();
            renderer.forceContextLoss();
        },
    };
}
