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

try { $ofertas = dc_ofertas_vigentes($conexion); } catch (Throwable $e) { error_log('promociones.php: ' . $e->getMessage()); $ofertas = []; }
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

        .promo-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 2rem;
        }

        @media (min-width: 1600px) {
            .promo-grid {
                grid-template-columns: repeat(4, 1fr);
                gap: 2.5rem;
            }
            .promo-info {
                padding: 1.25rem;
            }
            .promo-title {
                font-size: 1.15rem;
            }
            .promo-desc {
                font-size: 0.85rem;
            }
            .new-price {
                font-size: 1.4rem;
            }
        }

        @media (min-width: 1200px) and (max-width: 1599px) {
            .promo-grid {
                grid-template-columns: repeat(3, 1fr);
            }
            .promo-title {
                font-size: 1.3rem;
            }
            .new-price {
                font-size: 1.6rem;
            }
        }

        @media (max-width: 767px) {
            .promo-grid {
                gap: 1.25rem;
            }
        }

        @media (max-width: 480px) {
            .promo-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            .promo-title {
                font-size: 1.5rem;
            }
            .new-price {
                font-size: 2rem;
            }
        }

        /* Nueva Tarjeta de Promoción */
        .promo-card {
            background: #111111;
            border-radius: 8px;
            overflow: hidden;
            transition: all 0.3s ease;
            border: 1px solid #333;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .promo-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(184, 7, 7, 0.25);
            border-color: var(--palette-red);
        }

        .promo-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--palette-red);
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.3s ease;
            z-index: 6;
        }

        .promo-card:hover::before {
            transform: scaleX(1);
        }

        .promo-img {
            aspect-ratio: 4 / 3;
            height: auto;
            overflow: hidden;
            position: relative;
        }

        .promo-img::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(to top, rgba(0, 0, 0, 0.5), transparent 60%);
            opacity: 0;
            transition: opacity 0.3s ease;
            pointer-events: none;
        }

        .promo-card:hover .promo-img::after {
            opacity: 1;
        }

        .promo-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s ease;
        }

        .promo-card:hover .promo-img img {
            transform: scale(1.1);
        }

        .promo-tag {
            position: absolute;
            top: 15px;
            right: 15px;
            background: var(--palette-red);
            color: var(--palette-white);
            padding: 0.5rem 1rem;
            border-radius: 30px;
            font-weight: 800;
            font-size: 1rem;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
            z-index: 2;
        }

        .stock-badge {
            position: absolute;
            bottom: 15px;
            left: 15px;
            background: rgba(0, 0, 0, 0.8);
            color: #4ade80;
            padding: 0.25rem 0.75rem;
            border-radius: 5px;
            font-size: 0.85rem;
            font-weight: 600;
            border: 1px solid #4ade80;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .stock-badge::before {
            content: '●';
            font-size: 0.8rem;
        }

        .product-rating {
            display: flex;
            align-items: center;
            gap: 5px;
            color: #ffc107;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .rating-number {
            color: #888;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .promo-info {
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            flex-grow: 1;
        }

        .promo-title {
            font-size: 1.4rem;
            color: var(--palette-white);
            margin-bottom: 0.5rem;
            font-weight: 700;
            line-height: 1.3;
        }

        .promo-desc {
            color: #aaaaaa;
            margin-bottom: 1rem;
            font-size: 0.95rem;
            line-height: 1.5;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .product-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 1rem;
            font-size: 0.85rem;
            color: #888;
        }

        .product-meta span {
            background: #1a1a1a;
            padding: 4px 10px;
            border-radius: 4px;
            border: 1px solid #333;
        }

        .promo-price {
            display: flex;
            align-items: baseline;
            gap: 1rem;
            margin-bottom: 1.5rem;
            margin-top: auto;
        }

        .old-price {
            color: #666;
            text-decoration: line-through;
            font-size: 1rem;
        }

        .new-price {
            color: var(--palette-red);
            font-size: 1.8rem;
            font-weight: 800;
        }

        .quantity-selector {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1a1a1a;
            border-radius: 8px;
            border: 1px solid #333;
            margin-bottom: 1rem;
            padding: 5px;
            max-width: 150px;
        }

        .qty-btn {
            background: none;
            border: none;
            color: #ffffff;
            font-size: 1.2rem;
            width: 30px;
            height: 30px;
            cursor: pointer;
            transition: color 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qty-btn:hover {
            color: var(--palette-red);
        }

        .quantity-selector input {
            background: none;
            border: none;
            color: #ffffff;
            text-align: center;
            width: 40px;
            font-weight: bold;
            font-size: 1rem;
            -moz-appearance: textfield;
        }
        
        .quantity-selector input::-webkit-outer-spin-button,
        .quantity-selector input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        .promo-btn {
            background: var(--palette-red);
            color: var(--palette-white);
            border: none;
            padding: 1rem;
            width: 100%;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .promo-btn:hover {
            background: #950505;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(184, 7, 7, 0.35);
        }
        
        .promo-btn:active {
            transform: translateY(0);
        }

        .view-details {
            display: block;
            text-align: center;
            color: #888;
            margin-top: 1rem;
            text-decoration: none;
            font-size: 0.9rem;
            transition: color 0.3s;
        }

        .view-details:hover {
            color: var(--palette-red);
        }

        /* Ofertas Especiales */
        .ofertas-especiales {
            background: #111111;
            padding: 4rem 5%;
            border-top: 3px solid var(--palette-red);
            border-bottom: 3px solid var(--palette-red);
        }

        .oferta-container {
            max-width: 1400px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }

        .oferta-item {
            text-align: center;
            padding: 2rem;
            background: #000000;
            border-radius: 10px;
            border: 1px solid #333;
            transition: border-color 0.3s;
        }

        .oferta-item:hover {
            border-color: var(--palette-red);
        }

        .oferta-icon {
            font-size: 3rem;
            color: var(--palette-red);
            margin-bottom: 1rem;
        }

        .oferta-item h3 {
            color: var(--palette-red);
            margin-bottom: 0.5rem;
            font-weight: bold;
            font-size: 1.3rem;
        }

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
            </div>
        </section>

        <section class="promociones-section">
            <h2 class="section-title-promo">Promociones de la Semana</h2>

            <div class="promo-grid">
                <?php if (count($ofertas) > 0): ?>
                    <?php foreach ($ofertas as $of):
                        $prod = $of['producto'];
                        $img = promo_image_src(trim((string)$of['oferta']['imagen']) !== '' ? $of['oferta'] : ['imagen' => $prod['imagen_producto']], $ROOT_DIR);
                        $antes = (float)$prod['precio_venta'];
                        $dinero = fn($n) => '$' . number_format($n, 0, ',', '.');
                    ?>
                        <div class="promo-card">
                            <div class="promo-img">
                                <img src="<?php echo htmlspecialchars($img); ?>" alt="<?php echo htmlspecialchars($prod['nombre']); ?>" loading="lazy">
                                <span class="promo-tag"><?php echo htmlspecialchars($of['etiqueta']); ?></span>
                            </div>
                            <div class="promo-content">
                                <h3 class="promo-title"><?php echo htmlspecialchars($prod['nombre']); ?></h3>
                                <p class="promo-desc"><?php echo $of['entrega'] > 1 ? 'Lleva dos y paga uno.' : 'Precio por kilo con el descuento aplicado.'; ?></p>
                                <div class="promo-price">
                                    <?php if ($of['precio'] < $antes): ?>
                                        <span class="old-price"><?php echo $dinero($antes); ?></span>
                                    <?php endif; ?>
                                    <span class="new-price"><?php echo $dinero($of['precio']); ?></span>
                                </div>
                                <div class="quantity-selector">
                                    <button type="button" class="qty-btn minus" onclick="updateQty(this, -1)" aria-label="Menos">-</button>
                                    <input type="number" class="quantity-input" value="1" min="1" max="10" readonly aria-label="Cantidad">
                                    <button type="button" class="qty-btn plus" onclick="updateQty(this, 1)" aria-label="Más">+</button>
                                </div>
                                <button type="button" class="promo-btn add-to-cart-btn"
                                        data-id="<?php echo htmlspecialchars($of['clave']); ?>"
                                        data-title="<?php echo htmlspecialchars($prod['nombre'] . ' (' . $of['etiqueta'] . ')'); ?>"
                                        data-price="<?php echo $of['precio']; ?>"
                                        data-image="<?php echo htmlspecialchars($img); ?>">
                                    <i class="fas fa-shopping-cart"></i> Agregar al carrito
                                </button>
                                <a href="./detalle_producto.php?id=<?php echo (int)$prod['id_producto']; ?>" class="view-details">Ver el producto</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-span-full text-center">
                        <p class="text-xl">Hoy no hay ofertas publicadas. Mira los cortes disponibles en <a href="./productos.php">Productos</a>.</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Script para manejar la cantidad localmente antes de añadir al carrito -->
        <script>
            function updateQty(btn, change) {
                const container = btn.closest('.quantity-selector');
                const input = container.querySelector('.quantity-input');
                let val = parseInt(input.value);
                val += change;
                if (val < 1) val = 1;
                if (val > 10) val = 10;
                input.value = val;
                
                // Actualizar el data-qty del botón de añadir al carrito correspondiente
                const card = btn.closest('.promo-card');
                const addBtn = card.querySelector('.add-to-cart-btn');
                if(addBtn) {
                    addBtn.dataset.qty = val;
                }
            }
        </script>


        <section class="cta-section">
            <div class="cta-content">
                <h2>¡No te pierdas estas ofertas!</h2>
                <p>Suscríbete a nuestro newsletter y recibe promociones exclusivas directamente en tu correo</p>
                <button class="cta-btn">Suscribirme</button>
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
