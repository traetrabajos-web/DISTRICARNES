<?php
require_once __DIR__ . '/config/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>DISTRICARNES - Perfil</title>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/nav_pills.css?v=20261229" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/header_en_general.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/base.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/chatbot.css?v=20261230c" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="shortcut icon" href="<?php echo $basePath; ?>/assets/icon/image-removebg-preview sin fondo (1).ico" type="image/x-icon">
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/responsive.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/perfil.css?v=20261229"/>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/theme.css?v=20261229" />
    <script src="<?php echo $basePath; ?>/static/js/theme.js?v=20261229"></script>
    <script src="<?php echo $basePath; ?>/static/js/primera_visita.js?v=20261230c"></script>
    <script src="<?php echo $basePath; ?>/static/js/auth_utils.js?v=20261229"></script>
    <script src="<?php echo $basePath; ?>/static/js/header_actions.js?v=20261229"></script>
    <script src="<?php echo $basePath; ?>/static/js/auth_modal.js?v=<?= filemtime(__DIR__ . '/static/js/auth_modal.js') ?>"></script>
    <link rel="stylesheet" href="./static/css/ajustes.css?v=20261229">
</head>

<body class="">
    <!-- Header -->
<?php
$activeNav = '';
$headerExtra = '<style>.user-name,.user-details h4{text-transform:none!important}</style>';
include __DIR__ . '/includes/header.php';
?>


<?php include __DIR__ . '/includes/header-scripts.php'; ?>


    <!-- perfl del usuario-->
    <div style="text-align: center; margin-top: 3rem; margin-bottom: 2rem;">
        <h1 style="font-size: 2.5rem; font-weight: 800; font-family: 'Montserrat', sans-serif;">Mi perfil
        </h1>
    </div>

    <div class="page-wrap">

        <div class="tabs">
            <button data-tab="overview" class="active">Resumen</button>
            <button data-tab="edit">Editar Perfil</button>
            <button data-tab="password">Cambiar Contraseña</button>
            <button data-tab="settings">Configuración</button>
        </div>
        <div class="card">
            <div id="tab-overview" class="content active">
                <div class="grid">
                    <div>
                        <label>Foto de perfil</label>
                        <div id="avatarPreviewOverview" class="avatar-preview"
                            style="width:72px;height:72px;font-size:1.2rem;">
                            <span id="profileInitial"></span>
                        </div>
                    </div>
                    <div>
                        <label>Nombre completo</label>
                        <div id="ovName" class="note"></div>
                    </div>
                    <div>
                        <label>Correo electrónico</label>
                        <div id="ovEmail" class="note"></div>
                    </div>
                    <div>
                        <label>Rol</label>
                        <div id="ovRole" class="note"></div>
                    </div>
                </div>
            </div>
            <div id="tab-edit" class="content">
                <div class="grid">
                    <div>
                        <label>Foto de perfil</label>
                        <div id="avatarPreview" class="avatar-preview" title="Vista previa"></div>
                        <div class="photo-actions">
                            <label for="profilePhoto" class="btn-inline">Seleccionar imagen</label>
                            <input type="file" id="profilePhoto" accept="image/*">
                            <button id="uploadPhoto" class="btn-inline primary">Cambiar foto</button>
                        </div>
                        <div class="note">JPG/PNG/WEBP, máximo 2MB.</div>
                    </div>
                    <div>
                        <label for="fullName">Nombre completo</label>
                        <input type="text" id="fullName" placeholder="Tu nombre" />
                    </div>
                    <div>
                        <label for="email">Correo</label>
                        <input type="email" id="email" placeholder="tu@correo.com" />
                    </div>
                </div>
                <div class="actions">
                    <button id="saveProfile" class="btn">Guardar cambios</button>
                    <button id="resetProfile" class="btn secondary">Restablecer</button>
                </div>
                <div id="editAlert" class="note"></div>
            </div>
            <div id="tab-password" class="content">
                <div class="grid">
                    <div>
                        <label for="currentPassword">Contraseña actual</label>
                        <div class="password-wrapper">
                            <input type="password" id="currentPassword" placeholder="Contraseña actual" />
                            <button type="button" class="password-toggle" data-target="currentPassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div>
                        <label for="newPassword">Nueva contraseña</label>
                        <div class="password-wrapper">
                            <input type="password" id="newPassword" placeholder="Nueva contraseña (mín. 8)" />
                            <button type="button" class="password-toggle" data-target="newPassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div>
                        <label for="confirmPassword">Confirmar nueva contraseña</label>
                        <div class="password-wrapper">
                            <input type="password" id="confirmPassword" placeholder="Repite la nueva contraseña" />
                            <button type="button" class="password-toggle" data-target="confirmPassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="actions">
                    <button id="changePassword" class="btn">Actualizar contraseña</button>
                </div>
                <div id="passAlert" class="note"></div>
            </div>
            <div id="tab-settings" class="content">
                <div class="settings-list">
                    <div class="setting-item">
                        <div>
                            <div style="font-weight:700;color:#fff;">Notificaciones por correo</div>
                            <div class="note">Recibir avisos de ofertas y estado de pedidos</div>
                        </div>
                        <label><input type="checkbox" id="stEmailNotifs"> Activar</label>
                    </div>
                    <div class="setting-item">
                        <div>
                            <div style="font-weight:700;color:#fff;">Recordar favoritos</div>
                            <div class="note">Guardarlos en este dispositivo</div>
                        </div>
                        <label><input type="checkbox" id="stRememberFavs"> Activar</label>
                    </div>
                </div>
                <div class="actions">
                    <button id="saveSettings" class="btn">Guardar configuración</button>
                </div>
                <div id="settingsAlert" class="note"></div>
            </div>
        </div>
    </div>

     <!--footer-->
    <?php include __DIR__ . '/includes/footer.php'; ?>

    <!-- Script de autenticación global -->
    <script src="./static/js/user_profile.js?v=20261229"></script>
    <script src="./js/auth.js?v=20261229"></script>
    <script src="./static/js/cart_badge.js?v=20261229"></script>
    <script src="./static/js/history_favorites.js?v=20261229"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Ultra Modern Sobre Nosotros JavaScript -->
    <script src="./js/sobre_nosotros.js?v=20261229"></script>
    <script src="./static/js/index.js?v=20261229"></script>
    <script src="./static/js/chatbot.js?v=20261230c"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.AuthSystem && typeof AuthSystem.checkUserSession === 'function') {
                AuthSystem.checkUserSession();
            }
        });
    </script>
    <script src="./static/js/loader.js?v=20261229" defer></script>
    <script src="./static/js/session_guard.js?v=20261229" defer></script>
    <script src="./static/js/network_guard.js?v=20261229" defer></script>
</body>

</html>
