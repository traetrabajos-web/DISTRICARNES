<?php
require_once __DIR__ . '/config/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>DISTRICARNES - Juego de Naves</title>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/nav_pills.css?v=20261229" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700&display=swap" rel="stylesheet" />
    <link rel="shortcut icon" href="<?php echo $basePath; ?>/assets/icon/image-removebg-preview sin fondo (1).ico" type="image/x-icon">
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/header_en_general.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/base.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/chatbot.css?v=20261230c" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/responsive.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/tailwind.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/static/css/theme.css?v=20261229" />
    <link rel="stylesheet" href="<?php echo $basePath; ?>/css/navegame.css?v=20261229" />
    <script src="<?php echo $basePath; ?>/static/js/theme.js?v=20261229"></script>
    <script src="<?php echo $basePath; ?>/static/js/primera_visita.js?v=20261230c"></script>
    <script src="<?php echo $basePath; ?>/static/js/auth_utils.js?v=20261229"></script>
    <link rel="stylesheet" href="./static/css/ajustes.css?v=20261229">
</head>

<body class="navegame-body bg-black text-white">
    <?php
    $activeNav = 'navegame';
    include __DIR__ . '/includes/header.php';
    ?>

    <?php include __DIR__ . '/includes/header-scripts.php'; ?>

    <main style="background-color: #000000;" class="main-content" id="main-content">
        <div class="game-page-wrapper">
            <div class="game-header-title">
                <div class="game-badge">
                    <i class="fas fa-rocket"></i>
                    <span>Minijuego</span>
                </div>
                <h1>Misión <span>Espacial</span></h1>
                <p>Pilotea tu nave y defiende a DISTRICARNES del ataque de los meteoritos.</p>
            </div>

            <div class="game-container">
                <div class="game-canvas-wrap">
                    <canvas id="naveCanvas" width="800" height="560"></canvas>

                    <!-- Menú inicial -->
                    <div class="game-overlay" id="startOverlay">
                        <h2>Misión <span>Espacial</span></h2>
                        <p class="overlay-sub">Pilotea tu nave, esquiva los meteoritos y dispara para lograr la máxima puntuación.</p>
                        <div class="controls-hint">
                            <span><kbd>←</kbd> <kbd>→</kbd> <kbd>↑</kbd> <kbd>↓</kbd> Mover</span>
                            <span><kbd>W</kbd> <kbd>A</kbd> <kbd>S</kbd> <kbd>D</kbd> Mover</span>
                            <span><kbd>Espacio</kbd> Disparar</span>
                            <span><kbd>P</kbd> Pausa</span>
                        </div>
                        <button class="btn-game" id="btnStart"><i class="fas fa-play"></i> Iniciar Juego</button>
                    </div>

                    <!-- Pausa -->
                    <div class="game-overlay hidden" id="pauseOverlay">
                        <h2>Juego en <span>Pausa</span></h2>
                        <p class="overlay-sub">Pulsa P o vuelve a hacer clic para continuar.</p>
                        <button class="btn-game" id="btnResume"><i class="fas fa-play"></i> Continuar</button>
                        <button class="btn-game btn-secondary" id="btnMenu"><i class="fas fa-home"></i> Menú</button>
                    </div>

                    <!-- Game Over -->
                    <div class="game-overlay hidden" id="gameOverOverlay">
                        <h2>Game <span>Over</span></h2>
                        <p class="overlay-sub" id="gameOverMsg">Tu nave fue destruida. ¡Inténtalo de nuevo, piloto!</p>
                        <div class="game-hud" style="width: 100%; max-width: 320px; border: 1px solid #1f1f1f; border-radius: 12px; margin-bottom: 1rem;">
                            <div class="hud-stat"><i class="fas fa-star"></i> Puntos: <span class="hud-value" id="finalScore">0</span></div>
                            <div class="hud-stat"><i class="fas fa-trophy"></i> Récord: <span class="hud-value" id="finalBest">0</span></div>
                        </div>
                        <button class="btn-game" id="btnRestart"><i class="fas fa-redo"></i> Reintentar</button>
                        <button class="btn-game btn-secondary" id="btnMenu2"><i class="fas fa-home"></i> Menú</button>
                    </div>
                </div>

                <!-- HUD -->
                <div class="game-hud">
                    <div class="hud-stat"><i class="fas fa-star"></i> Puntos: <span class="hud-value" id="hudScore">0</span></div>
                    <div class="hud-stat"><i class="fas fa-heart"></i> Vidas: <span class="hud-value" id="hudLives">3</span></div>
                    <div class="hud-stat"><i class="fas fa-level-up-alt"></i> Nivel: <span class="hud-value" id="hudLevel">1</span></div>
                    <button class="btn-game btn-secondary" id="btnPause" style="padding: 0.4rem 1.2rem; font-size: 0.85rem;"><i class="fas fa-pause"></i> Pausa</button>
                </div>

                <!-- Panel de información -->
                <div class="game-panel">
                    <div class="game-card">
                        <h3><i class="fas fa-gamepad"></i> Cómo jugar</h3>
                        <ul>
                            <li><i class="fas fa-arrows-alt"></i> Muévete con las flechas o WASD.</li>
                            <li><i class="fas fa-mouse-pointer"></i> En PC también puedes mover la nave con el ratón.</li>
                            <li><i class="fas fa-space-shuttle"></i> Dispara con ESPACIO o clic sostenido.</li>
                            <li><i class="fas fa-crosshairs"></i> Destruye meteoritos para sumar puntos.</li>
                            <li><i class="fas fa-shield-alt"></i> No dejes que impacten contra tu nave.</li>
                        </ul>
                    </div>
                    <div class="game-card">
                        <h3><i class="fas fa-trophy"></i> Récords</h3>
                        <div class="records-list">
                            <div class="record-item">
                                <span class="record-label">Mejor puntuación</span>
                                <span class="record-score best" id="bestScore">0</span>
                            </div>
                            <div class="record-item">
                                <span class="record-label">Última partida</span>
                                <span class="record-score" id="lastScore">0</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/includes/footer.php'; ?>

    <script src="./static/js/header_actions.js?v=20261229"></script>
    <script src="./static/js/auth_modal.js?v=<?= filemtime(__DIR__ . '/static/js/auth_modal.js') ?>"></script>
    <script src="./js/auth.js?v=20261229"></script>
    <script src="./static/js/cart_badge.js?v=20261229"></script>
    <script src="./static/js/history_favorites.js?v=20261229"></script>
    <script src="./static/js/index.js?v=20261229"></script>
    <script src="./static/js/chatbot.js?v=20261230c"></script>
    <script src="./js/navegame.js?v=20261229"></script>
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
