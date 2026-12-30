<?php
require_once __DIR__ . '/config/bootstrap.php';

require_once __DIR__ . '/backend/php/core/conexion.php';

require_once __DIR__ . '/backend/php/core/pedido.php';

$ROOT_DIR = __DIR__;
function base_prefix_root_promos(): string {
    global $basePath;
    return $basePath;
}
function apply_base_prefix_promos(string $webPath): string {
    global $basePath;
    $p = str_replace('\\','/',$webPath);
    if ($p !== '' && $p[0] !== '/') $p = '/'.$p;
    $base = base_prefix_root_promos();
    if ($base && strpos($p, $base . '/') !== 0) $p = $base . $p;
    return $p;
}
function normalize_web_path_promos(string $fsPath, string $rootDir): string {
    $p = str_replace('\\','/',$fsPath);
    $root = str_replace('\\','/',$rootDir);
    if (strpos($p, $root) === 0) { $p = substr($p, strlen($root)); }
    if ($p !== '' && $p[0] !== '/') $p = '/'.$p;
    return apply_base_prefix_promos($p);
}
function promo_image_src(array $row, string $rootDir): string {
    $fallback = '/static/images/image.png';
    $val = isset($row['imagen']) ? trim((string)$row['imagen']) : '';
    if ($val === '') return $fallback;
    // Absoluta http(s)
    if (preg_match('#^https?://#i', $val)) return $val;
    // Normalizar separadores
    $val = str_replace('\\','/',$val);
    // Si contiene 'static/images'
    $pos = strpos($val, 'static/images');
    if ($pos !== false) {
        $rel = substr($val, $pos); // 'static/images/...'
        $fs = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (file_exists($fs)) return apply_base_prefix_promos('/'.$rel);
    }
    // Si comienza con '/', comprobar en disco relativo a raíz del proyecto
    if ($val[0] === '/') {
        $fs = $rootDir . DIRECTORY_SEPARATOR . ltrim(str_replace('/','\\',$val),'\\');
        if (file_exists($fs)) return apply_base_prefix_promos($val);
    }
    // Probar por nombre de archivo en directorios conocidos
    $base = basename($val);
    $try1 = $rootDir . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'products' . DIRECTORY_SEPARATOR . $base;
    $try2 = $rootDir . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . $base;
    if (file_exists($try1)) return normalize_web_path_promos($try1, $rootDir);
    if (file_exists($try2)) return normalize_web_path_promos($try2, $rootDir);
    // Fallback por categoría o genérico (simple: usar genérico)
    return apply_base_prefix_promos($fallback);
}

// Misma búsqueda de foto por nombre que usa el catálogo, para productos sin foto guardada
function promo_foto_por_nombre(string $nombre, string $rootDir): ?string {
    static $indice = null;
    $limpio = fn($t) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($t));
    if ($indice === null) {
        $indice = [];
        foreach (['static/images/products', 'static/images'] as $d) {
            foreach (glob($rootDir . '/' . $d . '/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) ?: [] as $f) {
                $indice += [$limpio(pathinfo($f, PATHINFO_FILENAME)) => $f];
            }
        }
    }
    $n = $limpio($nombre);
    if ($n === '') return null;
    foreach ($indice as $k => $f) {
        if ($k === $n || strpos((string)$k, $n) !== false) return normalize_web_path_promos($f, $rootDir);
    }
    return null;
}

try { $ofertas = dc_ofertas_vigentes($conexion); } catch (Throwable $e) { error_log('promociones.php: ' . $e->getMessage()); $ofertas = []; }
$dinero = fn($n) => '$' . number_format((float)$n, 0, ',', '.');
foreach ($ofertas as &$of) {
    // En el 2x1 se paga un kilo y se entregan dos: el valor normal es el de los dos
    $of['antes'] = (float)$of['producto']['precio_venta'] * $of['entrega'];
    $of['ahorro'] = $of['antes'] - $of['precio'];
    $of['porcentaje'] = $of['antes'] > 0 ? (int)round($of['ahorro'] * 100 / $of['antes']) : 0;
}
unset($of);
usort($ofertas, fn($x, $y) => $y['porcentaje'] <=> $x['porcentaje']);
$cierres = array_filter(array_column(array_column($ofertas, 'oferta'), 'segundos'), fn($v) => $v !== null);
$envioGratis = 0;
try { $envioGratis = (float)dc_config($conexion)['envio_gratis_desde']; } catch (Throwable $e) { /* sin dato: no se anuncia */ }
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>DISTRICARNES - Promociones</title>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/nav_pills.css?v=20261229" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700&display=swap" rel="stylesheet" />
    <link rel="shortcut icon" href="<?php echo $basePath; ?>/assets/icon/image-removebg-preview sin fondo (1).ico" type="image/x-icon">
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/header_en_general.css?v=20261229" />
    <!-- <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/promociones.css?v=20261229" />  Comentado para usar los nuevos estilos -->
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/base.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/chatbot.css?v=20261229" />
    <!-- <link rel="stylesheet" href="<?php echo $basePath; ?>/css/ofertas.css?v=20261229"> Comentado para evitar conflictos -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- SweetAlert2 CDN -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/responsive.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/tailwind.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/theme.css?v=20261229" />
    <script src="<?php echo $basePath; ?>/static/js/theme.js?v=20261229"></script>


    <!-- Nuevos Estilos Integrados -->
    <style>
        :root{
            --palette-red:#B80707;
            --palette-white:#FFFFFF;
            --palette-black:#050304;
        }
        /* Estilos específicos para la sección de promociones nueva */
        .promociones-page-content {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--palette-white);
            line-height: 1.6;
        }

        /* Hero Section */
        .hero-promo {
            background: linear-gradient(rgba(0,0,0,0.8), rgba(0,0,0,0.8)), url('https://images.unsplash.com/photo-1607623814075-e51df1bdc82f?ixlib=rb-1.2.1&auto=format&fit=crop&w=1350&q=80');
            background-size: cover;
            background-position: center;
            height: 400px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            border-bottom: 3px solid var(--palette-red);
            margin-top: 0; 
        }

        .hero-content h1 {
            font-size: 3.5rem;
            margin-bottom: 1rem;
            color: var(--palette-red);
            text-shadow: 2px 2px 4px rgba(0,0,0,0.5);
            font-weight: bold;
        }

        .hero-content p {
            font-size: 1.2rem;
            margin-bottom: 2rem;
        }

        /* Promociones Section */
        .promociones-section {
            padding: 4rem 5%;
            margin: 0 auto;
        }

        .section-title-promo {
            text-align: center;
            font-size: 2.5rem;
            margin-bottom: 3rem;
            position: relative;
            color: var(--palette-white);
        }

        .section-title-promo::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 100px;
            height: 3px;
            background: var(--palette-red);
        }

        /* Tarjetas del mismo tamaño que las de Productos. Allí el catálogo tiene al lado un
           panel de 312 px; aquí no hay panel, así que se descuenta para que el ancho coincida. */
        .promociones-section { max-width: 1800px; padding: 3rem 16px 4rem !important; }
        .promo-marco { container-type: inline-size; }
        .promo-grid {
            --n: 2; --hueco: 32px; --panel: 312px;
            display: grid;
            gap: var(--hueco);
            grid-template-columns: repeat(auto-fill, calc((100% - var(--panel) - (var(--n) - 1) * var(--hueco)) / var(--n)));
            justify-content: center;
        }
        @container (min-width: 1051px) { .promo-grid { --n: 3; } }
        @container (min-width: 1308px) { .promo-grid { --n: 4; } }
        @container (min-width: 1565px) { .promo-grid { --n: 5; } }
        @media (max-width: 991px) { .promo-grid { --hueco: 20px; } }
        @media (max-width: 768px) { .promo-grid { --panel: 0px; } }
        @media (max-width: 480px) {
            .promo-grid { grid-template-columns: 1fr; }
        }

        .promo-grid .product-card { width: auto; min-width: 0; max-width: none; margin: 0; }
        .promo-grid .product-image { height: auto; min-height: 0; max-height: none; }
        .product-card { display: flex; flex-direction: column; height: 100%; position: relative; overflow: hidden; transition: border-color .2s, box-shadow .2s; }
        .product-image { position: relative; overflow: hidden; width: 100%; aspect-ratio: 4 / 3; }
        .product-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .product-info { display: flex; flex-direction: column; flex-grow: 1; gap: 6px; }
        .product-name { font-size: 1.15rem; font-weight: 700; line-height: 1.3; margin: 0; }
        .of-nombre { color: inherit; text-decoration: none; }
        .of-nombre:hover { text-decoration: underline; }

        .of-tag { position: absolute; top: 0; left: 0; z-index: 2; padding: 7px 12px 8px; background: var(--dc-primary); color: #fff; font: 700 28px/1 var(--dc-titulo); border-bottom-right-radius: 12px; }
        .of-quedan { position: absolute; top: 10px; right: 10px; z-index: 2; padding: 4px 9px; border-radius: 6px; background: var(--dc-surface); color: var(--dc-warning); border: 1px solid currentColor; font-size: 12.5px; font-weight: 700; }
        .of-tiempo { position: absolute; left: 0; right: 0; bottom: 0; z-index: 2; display: flex; align-items: center; justify-content: center; gap: 7px; padding: 6px 8px; background: rgba(27, 26, 28, .88); color: #fff; font-size: 13px; font-weight: 600; font-variant-numeric: tabular-nums; }
        .of-tiempo.urge { background: var(--dc-primary); }
        .of-motivo { font-size: 13px; line-height: 1.35; color: var(--dc-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .of-precio { display: flex; align-items: baseline; flex-wrap: wrap; gap: 0 8px; margin-top: auto; }
        .of-precio .new-price { font-size: 1.6rem; font-weight: 800; line-height: 1.2; }
        .of-precio .old-price { font-size: 14px; }
        .of-ahorro { margin: 0; padding: 5px 8px; border-radius: 6px; background: color-mix(in srgb, var(--dc-success) 13%, transparent); color: var(--dc-success); font-size: 13px; font-weight: 700; line-height: 1.35; }
        .of-compra { display: flex; gap: 8px; margin-top: 4px; }
        .of-kilos { display: flex; flex: 0 0 auto; border: 1px solid var(--dc-border-strong); border-radius: 8px; overflow: hidden; }
        .of-kilos button, .promo-grid .of-kilos input.quantity-input { width: 28px; height: 40px; padding: 0 !important; margin: 0; border: 0 !important; border-radius: 0 !important; background: transparent !important; color: var(--dc-text) !important; font: 700 15px/1 inherit; text-align: center; box-shadow: none !important; appearance: textfield; -moz-appearance: textfield; }
        html[data-theme] .promo-grid .of-kilos input.quantity-input { background: transparent !important; border: 0 !important; }
        .of-kilos button { cursor: pointer; font-size: 18px; }
        .of-kilos button:hover:not(:disabled) { background: var(--dc-surface-2) !important; }
        .of-kilos button:disabled { opacity: .35; cursor: default; }
        .of-kilos input::-webkit-inner-spin-button, .of-kilos input::-webkit-outer-spin-button { appearance: none; margin: 0; }
        .of-agregar { flex: 1 1 0; min-width: 0; height: 42px; padding: 0 6px !important; display: flex; align-items: center; justify-content: center; gap: 7px; font-size: 14px; cursor: pointer; }
        .of-detalle { display: flex; align-items: center; justify-content: center; min-height: 42px; border: 1px solid var(--dc-border-strong); border-radius: 8px; color: var(--dc-text) !important; text-decoration: none; font-size: 14px; font-weight: 600; margin-top: 2px; }
        .of-detalle:hover { background: var(--dc-surface-2); }

        .of-datos { list-style: none; display: flex; flex-wrap: wrap; justify-content: center; gap: 12px 44px; margin: 26px 0 0; padding: 0; }
        .of-datos li { font-size: 15px; color: var(--dc-text-muted); }
        .of-datos strong { display: block; font: 700 32px/1.1 var(--dc-titulo); color: var(--dc-price); font-variant-numeric: tabular-nums; }
        @media (max-width: 600px) { .of-datos { display: grid; grid-template-columns: 1fr 1fr; gap: 18px 14px; } .of-datos li { font-size: 14px; line-height: 1.35; } .of-datos strong { font-size: 28px; } }
        .hero-content p { margin-bottom: 0; }
        .of-vacio { grid-column: 1 / -1; text-align: center; font-size: 1.15rem; }

        /* CTA Section */
        .cta-section {
            background: linear-gradient(135deg, var(--palette-black) 0%, #1a0000 100%);
            padding: 4rem 5%;
            text-align: center;
        }

        .cta-content {
            max-width: 600px;
            margin: 0 auto;
        }

        .cta-content h2 {
            font-size: 2.5rem;
            color: var(--palette-red);
            margin-bottom: 1rem;
            font-weight: bold;
        }

        .cta-content p {
            margin-bottom: 2rem;
        }

        .cta-btn {
            background: var(--palette-red);
            color: var(--palette-white);
            border: none;
            padding: 1rem 3rem;
            font-size: 1.2rem;
            font-weight: bold;
            border-radius: 5px;
            cursor: pointer;
            transition: background 0.3s, transform 0.2s;
        }

        .cta-btn:hover {
            background: #950505;
            transform: scale(1.05);
        }

        .of-cta { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; }
        .of-cta a { margin: 0; padding: 12px 22px; font-size: 15px; font-weight: 600; line-height: 1.3; border-radius: 8px; text-decoration: none; }
        .of-cta .cta-btn { background: var(--dc-primary); color: #fff !important; }
        .of-cta .cta-btn:hover { background: var(--dc-primary-hover); transform: none; }

        /* Responsive */
        @media (max-width: 768px) {
            .hero-content h1 {
                font-size: 2.5rem;
            }
             
            .section-title-promo {
                font-size: 2rem;
            }
        }
    </style>
    <link rel="stylesheet" href="./static/css/ajustes.css?v=20261229">
</head>

<body class=" bg-black text-white ">
    <!-- Header -->
<?php
$activeNav = 'ofertas';
include __DIR__ . '/includes/header.php';
?>


<?php include __DIR__ . '/includes/header-scripts.php'; ?>
   

    <!-- Contenido Principal - Promociones -->
    <div class="promociones-page-content">
        <section class="hero-promo">
            <div class="hero-content">
                <h1 class="hero-title" style="line-height:1.05;"><span id="typedPromo"></span><span class="typed-caret" aria-hidden="true"></span></h1>
                <p>La mejor calidad al mejor precio, solo por tiempo limitado</p>
                <?php if ($ofertas): ?>
                <ul class="of-datos">
                    <li><strong><?php echo count($ofertas); ?></strong> <?php echo count($ofertas) === 1 ? 'oferta disponible' : 'ofertas disponibles'; ?></li>
                    <li><strong><?php echo max(array_column($ofertas, 'porcentaje')); ?>%</strong> es el mayor descuento de hoy</li>
                    <?php if ($cierres): ?><li><strong data-cierra="<?php echo (int)min($cierres); ?>" data-corto="1">&nbsp;</strong> para que cierre la próxima</li><?php endif; ?>
                    <?php if ($envioGratis > 0): ?><li><strong><?php echo $dinero($envioGratis); ?></strong> y el envío te sale gratis</li><?php endif; ?>
                </ul>
                <?php endif; ?>
            </div>
        </section>

        <section class="promociones-section">
            <h2 class="section-title-promo">Promociones de la Semana</h2>

            <div class="promo-marco"><div class="promo-grid">
                <?php if (count($ofertas) > 0): ?>
                    <?php foreach ($ofertas as $i => $of):
                        $prod = $of['producto']; $o = $of['oferta'];
                        // La foto de la oferta solo sirve si es de un producto; si agrupa varios, cada uno muestra la suya
                        $unico = count(dc_oferta_productos($o['productos_json'])) <= 1;
                        $foto = $unico && trim((string)$o['imagen']) !== '' ? $o['imagen'] : (trim((string)$prod['imagen']) !== '' ? $prod['imagen'] : $prod['imagen_producto']);
                        $img = promo_image_src(['imagen' => $foto], $ROOT_DIR);
                        if (basename($img) === 'image.png') $img = promo_foto_por_nombre($prod['nombre'], $ROOT_DIR) ?? $img;
                        $stock = (int)$prod['stock'];
                        $max = max(1, min(10, intdiv($stock, $of['entrega'])));
                        $motivo = strcasecmp(trim($o['nombre']), trim($prod['nombre'])) !== 0 ? $o['nombre'] : ($prod['nombre_categoria'] ?: 'Oferta especial');
                        if ($i === 0 && count($ofertas) > 1 && $of['porcentaje'] > $ofertas[1]['porcentaje']) $motivo = 'El mayor descuento de hoy';
                        $url = './detalle_producto.php?id=' . (int)$prod['id_producto'];
                    ?>
                        <article class="product-card oferta" data-ahorro="<?php echo $of['ahorro']; ?>" data-entrega="<?php echo $of['entrega']; ?>">
                            <div class="product-image">
                                <a href="<?php echo $url; ?>" tabindex="-1" aria-hidden="true"><img src="<?php echo htmlspecialchars($img); ?>" alt="" loading="lazy"></a>
                                <span class="of-tag"><?php echo $of['entrega'] > 1 ? '2x1' : '-' . max(1, $of['porcentaje']) . '%'; ?></span>
                                <?php if ($stock <= 10): ?><span class="of-quedan"><?php echo $stock === 1 ? 'Queda 1 kg' : 'Quedan ' . $stock . ' kg'; ?></span><?php endif; ?>
                                <span class="of-tiempo"><i class="far fa-clock" aria-hidden="true"></i>
                                    <?php if ($o['segundos'] !== null): ?><span data-cierra="<?php echo (int)$o['segundos']; ?>">Por tiempo limitado</span>
                                    <?php else: ?><span>Hasta agotar existencias</span><?php endif; ?>
                                </span>
                            </div>
                            <div class="product-info">
                                <span class="of-motivo" title="<?php echo htmlspecialchars($motivo); ?>"><?php echo htmlspecialchars($motivo); ?></span>
                                <h3 class="product-name"><a class="of-nombre" href="<?php echo $url; ?>"><?php echo htmlspecialchars($prod['nombre']); ?></a></h3>
                                <div class="of-precio">
                                    <span class="new-price"><?php echo $dinero($of['precio']); ?></span>
                                    <s class="old-price"><span class="sr-only">Antes </span><?php echo $dinero($of['antes']); ?></s>
                                </div>
                                <p class="of-ahorro" aria-live="polite"><?php echo $of['entrega'] > 1 ? 'Pagas 1 kg y llevas 2 kg' : 'Ahorras ' . $dinero($of['ahorro']) . ' por kilo'; ?></p>
                                <div class="of-compra">
                                    <div class="of-kilos">
                                        <button type="button" data-paso="-1" aria-label="Menos kilos" disabled>−</button>
                                        <input type="number" class="quantity-input" value="1" min="1" max="<?php echo $max; ?>" readonly aria-label="Kilos">
                                        <button type="button" data-paso="1" aria-label="Más kilos" <?php echo $max <= 1 ? 'disabled' : ''; ?>>+</button>
                                    </div>
                                    <button type="button" class="of-agregar add-to-cart-btn"
                                            data-id="<?php echo htmlspecialchars($of['clave']); ?>"
                                            data-title="<?php echo htmlspecialchars($prod['nombre'] . ' (' . $of['etiqueta'] . ')'); ?>"
                                            data-price="<?php echo $of['precio']; ?>"
                                            data-image="<?php echo htmlspecialchars($img); ?>">
                                        <i class="fas fa-cart-plus" aria-hidden="true"></i> Agregar
                                    </button>
                                </div>
                                <a href="<?php echo $url; ?>" class="of-detalle">Ver detalles</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="of-vacio">Hoy no hay ofertas publicadas. Mira los cortes disponibles en <a href="./productos.php">Productos</a>.</p>
                <?php endif; ?>
            </div></div>
        </section>

        <script>
            (function () {
                const pesos = n => '$' + Math.round(n).toLocaleString('es-CO');
                // Kilos: actualiza lo que se agrega y lo que se ahorra
                document.querySelectorAll('.oferta').forEach(function (t) {
                    const campo = t.querySelector('.quantity-input'), agregar = t.querySelector('.add-to-cart-btn');
                    const [menos, mas] = t.querySelectorAll('.of-kilos button');
                    const ahorro = Number(t.dataset.ahorro), entrega = Number(t.dataset.entrega);
                    t.querySelector('.of-kilos').addEventListener('click', function (e) {
                        const b = e.target.closest('button'); if (!b) return;
                        const n = Math.min(Number(campo.max), Math.max(1, Number(campo.value) + Number(b.dataset.paso)));
                        campo.value = n; agregar.dataset.qty = n;
                        menos.disabled = n <= 1; mas.disabled = n >= Number(campo.max);
                        t.querySelector('.of-ahorro').textContent = entrega > 1
                            ? 'Pagas ' + n + ' kg y llevas ' + n * entrega + ' kg'
                            : 'Ahorras ' + pesos(ahorro * n) + (n > 1 ? ' en ' + n + ' kg' : ' por kilo');
                    });
                });
                // Cuenta regresiva con la hora de cierre que tiene la oferta en el panel
                const relojes = [...document.querySelectorAll('[data-cierra]')], inicio = Date.now();
                const dos = n => String(n).padStart(2, '0');
                function tic() {
                    const pasados = Math.floor((Date.now() - inicio) / 1000);
                    relojes.forEach(function (r) {
                        const s = Number(r.dataset.cierra) - pasados, corto = r.dataset.corto, dias = Math.floor(s / 86400);
                        const hora = dos(Math.floor(s / 3600)) + ':' + dos(Math.floor(s / 60) % 60) + ':' + dos(s % 60);
                        const t = r.closest('.oferta');
                        if (s <= 0) {
                            r.textContent = corto ? '00:00:00' : 'Oferta terminada';
                            if (t) t.querySelectorAll('button').forEach(b => { b.disabled = true; });
                            return;
                        }
                        const falta = s >= 172800 ? dias + ' días' : hora;
                        r.textContent = corto ? falta : 'Termina en ' + falta;
                        if (t) r.parentElement.classList.toggle('urge', s < 172800);
                    });
                }
                tic(); if (relojes.length) setInterval(tic, 1000);
            })();
        </script>

        <section class="cta-section">
            <div class="cta-content">
                <h2>¿Buscas otro corte?</h2>
                <p>Mira todo el catálogo o escríbenos y te decimos qué hay fresco hoy.</p>
                <div class="of-cta">
                    <a class="cta-btn" href="./productos.php">Ver todos los productos</a>
                    <a class="of-detalle" href="https://wa.me/573015210177" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i>&nbsp; Escribir por WhatsApp</a>
                </div>
            </div>
        </section>
    </div>


    <!--Footer Original-->
    <?php include __DIR__ . '/includes/footer.php'; ?>

    <!-- CHAT BOT -->
    <div class="chatbot-toggle" onclick="toggleChatbot()" title="Abrir chat DISTRICARNES" aria-label="Abrir chat DISTRICARNES">
        <i class="fas fa-robot"></i>
    </div>
    <div class="chatbot-container">
        <div class="chatbot-header">
            <div class="header-info">
                <div class="bot-avatar"><i class="fas fa-robot"></i></div>
                <h3>DISTRICARNES HERMANOS NAVARRO</h3>
                <p>Asistente Virtual</p>
                <p>Tu especialista en carnes premium</p>
            </div>
            <button class="close-btn" onclick="toggleChatbot()" aria-label="Cerrar chat">
          <i class="fas fa-times"></i>
        </button>
        </div>
        <div class="chatbot-messages" id="chatBox">
            <div class="message bot-message">
                ¡Hola! 🥩 Soy tu asistente de DISTRICARNES. ¿En qué puedo ayudarte hoy?
                <div class="menu-options">
                    <div class="menu-option">
                        <i class="fas fa-drumstick-bite"></i> Ver productos cárnicos
                    </div>
                    <div class="menu-option">
                        <i class="fas fa-cut"></i> Tipos de cortes
                    </div>
                    <div class="menu-option">
                        <i class="fas fa-clock"></i> Horarios y ubicación
                    </div>
                    <div class="menu-option">
                        <i class="fas fa-tags"></i> Precios y ofertas
                    </div>
                    <div class="menu-option">
                        <i class="fas fa-info-circle"></i> Sobre nosotros
                    </div>
                    <div class="menu-option">
                        <i class="fas fa-phone"></i> Contactar
                    </div>
                </div>
                <div class="message-timestamp">10:01 AM</div>
            </div>
        </div>
        <div class="chatbot-input">
            <div class="input-container">
                <input type="text" class="chat-input" id="userInput" placeholder="¿Qué deseas saber sobre nuestras carnes?" onkeypress="handleKeyPress(event)" autocomplete="off" />
                <button class="voice-btn" title="Entrada de voz (No implementado)">
            <i class="fas fa-microphone"></i>
          </button>
                <button class="send-btn" onclick="sendMessage()">
            <i class="fas fa-paper-plane"></i>
          </button>
            </div>
            <div class="quick-actions">
                <button class="quick-action" onclick="handleQuickAction('productos')">
            <i class="fas fa-drumstick-bite"></i> Ver Productos
          </button>
                <button class="quick-action" onclick="handleQuickAction('horarios')">
            <i class="fas fa-clock"></i> Horarios
          </button>
                <button class="quick-action" onclick="handleQuickAction('contacto')">
            <i class="fas fa-phone"></i> Contacto
          </button>
            </div>
        </div>
    </div>

    <!-- Script de autenticación global -->
    <script src="./static/js/header_actions.js?v=20261229"></script>
    <script src="./static/js/auth_modal.js?v=<?= filemtime(__DIR__ . '/static/js/auth_modal.js') ?>"></script>
    <script src="./js/auth.js?v=20261229"></script>
    <script src="./static/js/cart_badge.js?v=20261229"></script>
    <script src="./static/js/history_favorites.js?v=20261229"></script>
    <script src="./static/js/index.js?v=20261229"></script>
    <script src="./static/js/chatbot.js?v=20261229"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.AuthSystem && typeof AuthSystem.checkUserSession === 'function') {
                AuthSystem.checkUserSession();
            }
        });
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var toggle = document.querySelector('.chatbot-toggle');
            var container = document.querySelector('.chatbot-container');
            if (!toggle || !container) return;
            function openClose(e) {
                if (e) { e.preventDefault(); e.stopPropagation(); }
                container.classList.toggle('active');
                if (container.classList.contains('active')) {
                    setTimeout(function () {
                        var input = document.getElementById('userInput') || document.querySelector('.chat-input');
                        if (input) input.focus();
                    }, 200);
                }
            }
            toggle.addEventListener('click', openClose);
            toggle.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') openClose(e);
            });
        });
    </script>
    <script src="./static/js/cart_utils.js?v=20261229"></script>
    <script src="./static/js/loader.js?v=20261229" defer></script>
    <script src="./static/js/session_guard.js?v=20261229" defer></script>
    <script src="./static/js/network_guard.js?v=20261229" defer>
    </script>
    <!-- Global Auth Utilities -->
    <script src="./static/js/auth_utils.js?v=20261229" defer></script>

    <!-- NOTA: Ya no necesitamos promociones.js para cargar las ofertas porque las cargamos con PHP -->
    <!-- <script src="./static/js/promociones.js?v=20261229" defer></script> -->
    <!-- Java script para las animaciones del carrusel de las imagenes -->
    <script>
      (function(){
        const el = document.getElementById('typedPromo');
        if(!el) return;
        const phrases = [
          '¡PROMOCIONES IMPERDIBLES!',
          'DESCUENTOS REALES EN CORTES SELECCIONADOS',
          'APROVECHA HOY: STOCK LIMITADO'
        ];
        const typeSpeed = 48, deleteSpeed = 32, hold = 1200;
        function colorize(text){
          const parts = text.split(/(\s+)/); let i=0;
          return parts.map(p=>/\s+/.test(p)?p:'<span class="'+((i++%2===0)?'typed-word-white':'typed-word-red')+'">'+p+'</span>').join('');
        }
        let pi=0, ci=0, typing=true;
        (function tick(){
          const ph = phrases[pi];
          if(typing){
            ci = Math.min(ci+1, ph.length);
            el.innerHTML = colorize(ph.slice(0,ci));
            if(ci===ph.length){ typing=false; return setTimeout(tick, hold); }
            return setTimeout(tick, typeSpeed);
          } else {
            ci = Math.max(0, ci-1);
            el.innerHTML = colorize(ph.slice(0,ci));
            if(ci===0){ typing=true; pi=(pi+1)%phrases.length; return setTimeout(tick, typeSpeed); }
            return setTimeout(tick, deleteSpeed);
          }
        })();
      })();
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
