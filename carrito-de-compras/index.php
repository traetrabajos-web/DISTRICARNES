<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.1/css/all.min.css" integrity="sha512-MV7K8+y+gLIBoVD59lQIYicR65iaqukzvf/nwasF0nqhPay5w/9lJmVM2hMDcnK1OnMGCdVK+iQrJ7lzPJQd1w==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <title>Carrito de Compras - DISTRICARNES</title>
    <link rel="stylesheet" href="../static/css/nav_pills.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/cart.css?v=20261229">
    <!-- Estilos globales del sitio para header unificado -->
    <link rel="stylesheet" href="../static/css/header_en_general.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/base.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/theme.css?v=20261229" />
    <link rel="stylesheet" href="../static/css/chatbot.css?v=20261230c" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../static/css/responsive.css?v=20261229" />
    <script src="../static/js/auth_utils.js?v=20261229"></script>
    <script src="../static/js/theme.js?v=20261229"></script>
    <script src="../static/js/primera_visita.js?v=20261230c"></script>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700&display=swap" rel="stylesheet" />
    <!-- app.js antiguo deshabilitado en la nueva vista CRUD -->
    <link rel="icon" type="image/x-icon" href="../assets/icon/image-removebg-preview sin fondo (1).ico" />

    <link rel="stylesheet" href="../static/css/ajustes.css?v=20261229">
</head>

<body class="">
    <!-- Header compartido del sitio (igual al de las demás páginas) -->
    <?php
    if (!isset($basePath)) {
        require_once __DIR__ . '/../config/bootstrap.php';
    }
    include __DIR__ . '/../includes/header.php';
    include __DIR__ . '/../includes/header-scripts.php';
    ?>

    <main class="cart-page" id="main-content">
        <div class="cart-head">
            <h2 class="cart-head-title">
                <i class="bi bi-cart-fill"></i>
                <span>Tu Carrito</span>
                <span class="cart-head-count" id="cartPageCount">0</span>
            </h2>
            <button id="btnClearHead" class="cart-clear-link" type="button">
                <i class="fas fa-trash-alt"></i> Vaciar carrito
            </button>
        </div>

        <div class="cart-layout">
            <section class="cart-list">
                <!-- Progreso hacia envío gratis -->
                <div class="shipping-progress" id="shippingBarWrap">
                    <div class="shipping-progress-label" id="shippingGoalMsg"></div>
                    <div class="shipping-progress-track">
                        <div class="shipping-progress-fill" id="shippingBarFill"></div>
                    </div>
                </div>

                <p class="cart-problem" id="cartProblem" role="alert" style="display:none"></p>
                <div id="cartRows"></div>

                <div class="empty-cart" id="emptyCart" style="display:none;">
                    <i class="bi bi-cart-x"></i>
                    <h3>Tu carrito está vacío</h3>
                    <p>Explora nuestros cortes premium y ofertas exclusivas de la semana.</p>
                    <a class="btn-primary" href="../productos.php">Ver productos</a>
                </div>

                <!-- Guardados para después -->
                <div class="saved-section" id="savedSection" style="display:none;">
                    <h3 class="saved-title"><i class="bi bi-bookmark-heart"></i> Guardados para después</h3>
                    <div id="savedRows"></div>
                </div>
            </section>

            <aside class="cart-summary">
                <div class="summary-title"><i class="bi bi-receipt"></i> Resumen del pedido</div>
                <div class="session-info hidden" id="sessionInfo">No has iniciado sesión.</div>
                <div class="promo-box">
                    <input id="promoInput" type="text" placeholder="Código de descuento" autocomplete="off" />
                    <button id="applyPromo" type="button">Aplicar</button>
                </div>
                <div class="promo-status" id="promoStatus"></div>
                <div class="summary-row"><span>Subtotal</span><span id="subtotal">$0</span></div>
                <div class="summary-row"><span>Envío estimado</span><span id="shipping">$0</span></div>
                <div id="freeShippingMsg" class="free-ship-msg" style="display:none;">¡Envío gratis aplicado!</div>
                <div class="summary-row" id="discountRow" style="display:none;"><span>Descuento</span><span id="discount">-$0</span></div>
                <div class="summary-row summary-total"><span>Total</span><span id="total">$0</span></div>
                <button id="btnCheckout" class="btn-primary" type="button">Continuar compra</button>
                <?php require_once __DIR__ . '/../backend/php/core/payu_config.php'; if (payu_is_configured()): ?>
                <button id="btnPayUQuick" class="btn-paypal" type="button"><i class="fas fa-credit-card"></i> Pagar con PayU</button>
                <?php endif; ?>
                <button id="btnClear" class="btn-secondary" type="button"><i class="fas fa-trash-alt"></i> Vaciar carrito</button>
                <div class="summary-trust">
                    <span><i class="fas fa-lock"></i> Pago seguro</span>
                    <span><i class="fas fa-truck"></i> Envío a domicilio</span>
                    <span><i class="fas fa-headset"></i> Soporte 24/7</span>
                </div>
            </aside>
        </div>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <!-- SweetAlert para feedback -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Scripts del carrito CRUD -->
    <script src="../static/js/cart_utils.js?v=20261229"></script>
    <script src="../static/js/cart_page.js?v=20261230"></script>
    <!-- Scripts del header -->
    <script src="../static/js/header_actions.js?v=20261229"></script>
    <script src="../static/js/auth_modal.js?v=<?= filemtime(__DIR__ . '/../static/js/auth_modal.js') ?>"></script>
    <script src="../js/auth.js?v=20261229"></script>
    <script src="../static/js/index.js?v=20261229"></script>
    <script src="../static/js/chatbot.js?v=20261230c"></script>
    <script src="../static/js/cart_badge.js?v=20261229"></script>
    <script src="../static/js/history_favorites.js?v=20261229"></script>
    <script src="../static/js/loader.js?v=20261229" defer></script>
    <script src="../static/js/session_guard.js?v=20261229" defer></script>
    <script src="../static/js/network_guard.js?v=20261229" defer></script>
    <script src="../static/js/public_tour.js?v=20261230c"></script>
</body>

</html>