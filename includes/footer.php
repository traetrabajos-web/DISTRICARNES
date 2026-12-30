<?php
// includes/footer.php — pie de página único para todo el sitio.
if (!isset($basePath)) {
    require_once __DIR__ . '/../config/bootstrap.php';
}
require_once __DIR__ . '/../config/negocio.php';
$bp = $basePath;
?>
    <footer class="footer dc-footer">
        <div class="footer-container">
            <div class="footer-column">
                <h4>DistriCarnes Hermanos Navarro</h4>
                <p><?= DC_DIRECCION ?></p>
                <p><?= DC_HORARIO ?></p>
                <p><a href="tel:+573015210177">301 521 0177</a></p>
                <p><a href="mailto:districarneshermanosnavarro@gmail.com">districarneshermanosnavarro@gmail.com</a></p>
            </div>
            <div class="footer-column">
                <h4>Comprar</h4>
                <ul>
                    <li><a href="<?= $bp ?>/productos.php">Productos</a></li>
                    <li><a href="<?= $bp ?>/promociones.php">Ofertas</a></li>
                    <li><a href="<?= $bp ?>/carrito-de-compras/">Carrito</a></li>
                    <li><a href="<?= $bp ?>/contacto.php">Contacto</a></li>
                </ul>
            </div>
            <div class="footer-column">
                <h4>Mi cuenta</h4>
                <ul>
                    <li><a href="<?= $bp ?>/perfil.php">Mi perfil</a></li>
                    <li><a href="<?= $bp ?>/historial.php">Mis pedidos</a></li>
                    <li><a href="<?= $bp ?>/favoritos.php">Favoritos</a></li>
                </ul>
            </div>
            <div class="footer-column">
                <h4>¿Prefieres pedir por WhatsApp?</h4>
                <p>Escríbenos qué corte buscas y cuántos kilos necesitas.</p>
                <a class="dc-wa" href="https://wa.me/573015210177" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> Escribir por WhatsApp</a>
            </div>
        </div>
        <div class="dc-footer-legal">
            <span>&copy; <?= date('Y') ?> DistriCarnes Hermanos Navarro</span>
            <a href="<?= $bp ?>/politica-de-privacidad.php">Política de privacidad</a>
            <a href="<?= $bp ?>/terminos-y-condiciones.php">Términos y condiciones</a>
        </div>
    </footer>
    <script>window.DC_HORARIO = <?= json_encode(DC_HORARIO, JSON_UNESCAPED_UNICODE) ?>;</script>
