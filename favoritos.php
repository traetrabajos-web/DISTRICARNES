<?php
require_once __DIR__ . '/config/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>DISTRICARNES - Mis favoritos</title>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/nav_pills.css?v=20261229" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/header_en_general.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/base.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/chatbot.css?v=20261230c" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="shortcut icon" href="<?php echo $basePath; ?>/assets/icon/image-removebg-preview sin fondo (1).ico" type="image/x-icon">
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/responsive.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/theme.css?v=20261229" />
    <script src="<?php echo $basePath; ?>/static/js/theme.js?v=20261229"></script>
    <script src="<?php echo $basePath; ?>/static/js/primera_visita.js?v=20261230c"></script>
    <script src="<?php echo $basePath; ?>/static/js/auth_utils.js?v=20261229"></script>
    <link rel="stylesheet" href="./static/css/ajustes.css?v=20261229">
</head>
<body class="">
    <!-- Header -->
<?php
$activeNav = '';
include __DIR__ . '/includes/header.php';
?>


<?php include __DIR__ . '/includes/header-scripts.php'; ?>
  

    <main class="container" style="max-width:1000px;margin:30px auto;padding:0 16px;" id="main-content">
        <h1 style="font-size:1.8rem;margin-bottom:16px;">Mis favoritos</h1>
        <div id="favoritesList" class="grid" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));">
            <!-- Favorites render here -->
        </div>
        <div id="emptyFavorites" class="empty-state" style="display:none;">
            <i class="bi bi-heart"></i>
            <h3>No tienes favoritos aún</h3>
            <p>Explora nuestro catálogo y guarda tus productos preferidos para verlos aquí.</p>
            <a class="btn-primary" href="../productos.php">Ver productos</a>
        </div>
    </main>

    <!--footer-->
    <?php include __DIR__ . '/includes/footer.php'; ?>


    <!-- SweetAlert2 para confirmación y feedback de cierre de sesión -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="./static/js/header_actions.js?v=20261229"></script>
    <script src="./static/js/auth_modal.js?v=<?= filemtime(__DIR__ . '/static/js/auth_modal.js') ?>"></script>
    <script src="./js/auth.js?v=20261229"></script>
    <script src="./static/js/history_favorites.js?v=20261229"></script>
    <script src="./static/js/cart_badge.js?v=20261229"></script>
    <script src="./static/js/index.js?v=20261229"></script>
    <script src="./static/js/chatbot.js?v=20261230c"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.AuthSystem && typeof AuthSystem.checkUserSession === 'function') {
                AuthSystem.checkUserSession();
            }
            const container = document.getElementById('favoritesList');
            // Verificar sesión: sin sesión no se muestran favoritos
            let hasSession = false;
            try {
                const rawStr = localStorage.getItem('userData') || sessionStorage.getItem('currentSession');
                if (rawStr) {
                    const raw = JSON.parse(rawStr);
                    const user = raw && raw.user ? raw.user : raw;
                    hasSession = Boolean((user && (user.correo_electronico || user.email)) || (user && (user.id_usuario || user.id)));
                }
            } catch (e) {
                hasSession = false;
            }

            if (!hasSession) {
                container.innerHTML = '<p>Inicia sesión para ver tu lista de favoritos.</p>';
                return;
            }

            const favorites = (window.FavoritesStore && FavoritesStore.all()) || [];
            if (!favorites.length) {
                container.innerHTML = '<p>No tienes favoritos aún.</p>';
                return;
            }
            container.innerHTML = favorites.map(item => `
        <div class="card" style="background:var(--dc-surface);border:1px solid var(--dc-border);border-radius:10px;overflow:hidden;">
          <img src="${item.image || './assets/icon/LOGO-DISTRICARNES.png'}" alt="${item.name || 'Producto'}" style="width:100%;height:160px;object-fit:cover;" />
          <div class="card-body" style="padding:12px;">
            <h3 style="margin:0 0 6px;">${item.name || 'Producto'}</h3>
            <p style="opacity:.8;margin:0 0 10px;color:var(--dc-price);font-weight:700;">${item.price ? ('$' + item.price) : ''}</p>
            <small style="opacity:.7;">Agregado: ${item.addedAt ? new Date(item.addedAt).toLocaleString() : ''}</small>
          </div>
          <div class="card-actions" style="padding:12px;display:flex;gap:8px;">
            <button class="btn-remove" data-id="${item.id}" style="background:var(--dc-surface-2);color:var(--dc-text);border:1px solid var(--dc-border-strong);border-radius:8px;padding:8px 10px;cursor:pointer;">Quitar</button>
          </div>
        </div>
      `).join('');
            container.addEventListener('click', function(e) {
                const btn = e.target.closest('.btn-remove');
                if (!btn) return;
                FavoritesStore.remove(btn.dataset.id);
                location.reload();
            });
        });
    </script>
    <script src="./static/js/session_guard.js?v=20261229" defer></script>
</body>

</html>
