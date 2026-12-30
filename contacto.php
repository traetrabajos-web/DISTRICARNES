<?php require_once __DIR__ . '/config/bootstrap.php'; ?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>DISTRICARNES - Contacto</title>
    <link rel="stylesheet" href="<?php echo asset_url('static/css/nav_pills.css'); ?>" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700&display=swap" rel="stylesheet" />
    <link rel="shortcut icon" href="./assets/icon/image-removebg-preview sin fondo (1).ico" type="image/x-icon">
    <link rel="stylesheet" href="<?php echo asset_url('static/css/header_en_general.css'); ?>" />
    <link rel="stylesheet" href="<?php echo asset_url('static/css/contacto.css'); ?>" />
    <link rel="stylesheet" href="<?php echo asset_url('static/css/base.css'); ?>" />
    <link rel="stylesheet" href="<?php echo asset_url('static/css/chatbot.css'); ?>" />

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- SweetAlert2 CDN -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="<?php echo asset_url('static/css/responsive.css'); ?>" />
    <link rel="stylesheet" href="<?php echo asset_url('static/css/tailwind.css'); ?>" />
    <link rel="stylesheet" href="<?php echo asset_url('static/css/theme.css'); ?>" />
    <script src="<?php echo asset_url('static/js/theme.js'); ?>"></script>
    <script src="<?php echo asset_url('static/js/primera_visita.js'); ?>"></script>
    <script src="<?php echo asset_url('static/js/auth_utils.js'); ?>"></script>

    <link rel="stylesheet" href="./static/css/ajustes.css?v=20261229">
</head>

<body class="">
    <!-- Header -->
<?php
$activeNav = 'contacto';
include __DIR__ . '/includes/header.php';
?>


<?php include __DIR__ . '/includes/header-scripts.php'; ?>
    

    <!--Contactano -->
    <div class="contact-section">
        <div class="contact-info">

            <h1 class="text-white font-extrabold text-lg mb-4 contact-title" style="color: red; ">
                CONTÁCTENOS</h1>

            <p>En <strong>DistriCarnes Hermanos Navarro</strong>, nos apasiona ofrecer cortes de carne frescos, selectos y de máxima calidad. Desde hace más de 15 años, servimos a familias y chefs con productos que cumplen con los más altos estándares de sabor,
                origen y ética animal.</p>

            <p>¿Tienes dudas sobre nuestros productos, horarios, delivery o necesitas un pedido especial? ¡Estamos aquí para ayudarte!</p>

            <div class="tagline">“Porque cada bocado merece lo mejor.”</div>

            <a href="#" class="learn-more">APRENDE MÁS</a>

            <div class="footer-info">
                <p><strong>Horario:</strong> <?php require_once __DIR__ . '/config/negocio.php'; echo DC_HORARIO; ?></p>
                <p><strong>Ubicación:</strong> Olaya Herrera #34-71A-60, Cartagena de Indias</p>
                <p><strong>Teléfono:</strong> 301 5210177</p>
                <p><em>Imágenes de Freepik</em></p>
            </div>
        </div>

        <div class="contact-form">
            <h2>Envíanos un mensaje</h2>

            <form id="contactForm" action="https://formspree.io/f/mnjbandn" method="POST" autocomplete="on">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" placeholder="Ingresa un correo válido" aria-label="Email" required>
                </div>

                <div class="form-group">
                    <label for="name">Nombre</label>
                    <input type="text" id="name" name="name" placeholder="Ingresa tu nombre" aria-label="Nombre" required>
                </div>

                <div class="form-group">
                    <label for="address">Dirección</label>
                    <input type="text" id="address" name="address" placeholder="Ingresa tu dirección" aria-label="Dirección" required>
                </div>

                <div class="form-group">
                    <label for="message">Mensaje</label>
                    <textarea id="message" name="message" placeholder="Escribe tu mensaje aquí..." aria-label="Mensaje" required></textarea>
                </div>

                <div class="form-actions">
                    <button class="btn-submit" type="submit">ENVIAR</button>
                </div>
            </form>
        </div>
    </div>

    <!--footer-->
    <?php include __DIR__ . '/includes/footer.php'; ?>

    <!-- Script de autenticación global -->
    <script src="./static/js/header_actions.js?v=20261229"></script>
    <script src="./static/js/auth_modal.js?v=<?= filemtime(__DIR__ . '/static/js/auth_modal.js') ?>"></script>
    <script src="./js/auth.js?v=20261229"></script>
    <script src="./static/js/cart_badge.js?v=20261229"></script>
    <script src="./static/js/history_favorites.js?v=20261229"></script>
    <script src="./static/js/index.js?v=20261229"></script>
    <script src="./static/js/chatbot.js?v=20261230c"></script>
    <script src="./static/js/loader.js?v=20261229" defer></script>
    <script src="./static/js/session_guard.js?v=20261229" defer></script>
    <script src="./static/js/network_guard.js?v=20261229" defer></script>
    <script>
        const contactForm = document.getElementById('contactForm');
        contactForm.addEventListener('submit', function(event) {
            event.preventDefault();

            const formData = new FormData(contactForm);
            const action = contactForm.getAttribute('action');

            Swal.fire({
                title: 'Enviando...',
                text: 'Por favor, espera un momento.',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            fetch(action, {
                method: 'POST',
                body: formData,
                headers: {
                    'Accept': 'application/json'
                }
            }).then(response => {
                if (response.ok) {
                    Swal.fire(
                        '¡Gracias!',
                        'Tu mensaje ha sido enviado con éxito.',
                        'success'
                    );
                    contactForm.reset();
                } else {
                    response.json().then(data => {
                        let errorMessage = 'Ocurrió un error al enviar tu mensaje.';
                        if (data && data.errors) {
                            errorMessage = data.errors.map(error => error.message).join(', ');
                        }
                        Swal.fire(
                            'Error',
                            errorMessage,
                            'error'
                        );
                    })
                }
            }).catch(error => {
                Swal.fire(
                    'Error',
                    'No se pudo enviar el mensaje. Inténtalo de nuevo más tarde.',
                    'error'
                );
            });
        });
    </script>

</body>

</html>
