// Fondo de la portada: puntos rojos unidos por líneas. Se juntan donde está el cursor
// y se separan al hacer clic.
(function () {
    'use strict';
    var lienzo = document.getElementById('fondoPuntos');
    if (!lienzo || !lienzo.getContext) return;
    var c = lienzo.getContext('2d'), zona = lienzo.parentElement;
    var UNION = 150;                 // distancia a la que dos puntos se unen con una línea
    var quieto = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    var W = 0, H = 0, alcance = 0, puntos = [], brillo = {}, visible = true, cuadro = 0, antes = 0;
    var raton = { x: 0, y: 0, dentro: false, suelta: 0 };
    var azar = function (a, b) { return a + Math.random() * (b - a); };

    function medir() {
        var r = zona.getBoundingClientRect(), dpr = Math.min(window.devicePixelRatio || 1, 2), w0 = W, h0 = H;
        W = Math.max(1, r.width); H = Math.max(1, r.height);
        alcance = Math.max(260, Math.min(560, W * .3));
        lienzo.width = W * dpr; lienzo.height = H * dpr; c.setTransform(dpr, 0, 0, dpr, 0, 0);
        var n = Math.round(Math.max(40, Math.min(150, W * H / 11500)));
        while (puntos.length > n) puntos.pop();
        // Al cambiar el tamaño de la ventana los puntos se reparten en el nuevo espacio
        if (w0) puntos.forEach(function (p) { p.x *= W / w0; p.y *= H / h0; });
        while (puntos.length < n) {
            var a = azar(0, Math.PI * 2), v = quieto ? 0 : azar(.12, .4);
            puntos.push({ x: azar(0, W), y: azar(0, H), bx: Math.cos(a) * v, by: Math.sin(a) * v, vx: 0, vy: 0, t: azar(2, 3.6), g: 1 });
        }
    }
    // El halo se dibuja una vez y se reutiliza: así no pesa en equipos lentos
    function halo(rgb) {
        if (brillo[rgb]) return brillo[rgb];
        var s = document.createElement('canvas'), k = s.getContext('2d'), g = k.createRadialGradient(32, 32, 0, 32, 32, 32);
        s.width = s.height = 64;
        g.addColorStop(0, 'rgba(' + rgb + ',.75)'); g.addColorStop(.5, 'rgba(' + rgb + ',.25)'); g.addColorStop(1, 'rgba(' + rgb + ',0)');
        k.fillStyle = g; k.fillRect(0, 0, 64, 64);
        return brillo[rgb] = s;
    }

    function mover(dt) {
        if (raton.suelta > 0) raton.suelta -= dt;
        var atrae = raton.dentro && raton.suelta <= 0, roce = Math.pow(.92, dt), i, j, p, o, dx, dy, d, f;
        for (i = 0; i < puntos.length; i++) {
            p = puntos[i]; f = 0;
            if (atrae) {
                dx = raton.x - p.x; dy = raton.y - p.y; d = Math.sqrt(dx * dx + dy * dy) || 1;
                if (d < alcance) {
                    f = 1 - d / alcance;
                    var fuerza = (.12 + f * .4) * Math.min(1, d / 60) * dt;
                    p.vx += dx / d * fuerza; p.vy += dy / d * fuerza;
                }
            }
            p.g += ((1 + f * .7) - p.g) * Math.min(1, .1 * dt);
            // Los puntos no se enciman; sin cursor, además, vuelven a repartirse
            var lejos = atrae ? 46 : 85, empuje = atrae ? .34 : .035;
            for (j = i + 1; j < puntos.length; j++) {
                o = puntos[j]; dx = p.x - o.x; dy = p.y - o.y; d = Math.sqrt(dx * dx + dy * dy) || .01;
                if (d < lejos) { f = (1 - d / lejos) * empuje * dt / d; p.vx += dx * f; p.vy += dy * f; o.vx -= dx * f; o.vy -= dy * f; }
            }
        }
        for (i = 0; i < puntos.length; i++) {
            p = puntos[i]; p.vx *= roce; p.vy *= roce;
            p.x += (p.bx + p.vx) * dt; p.y += (p.by + p.vy) * dt;
            if (p.x < 0) { p.x = 0; p.bx = Math.abs(p.bx); p.vx = Math.abs(p.vx) * .6; } else if (p.x > W) { p.x = W; p.bx = -Math.abs(p.bx); p.vx = -Math.abs(p.vx) * .6; }
            if (p.y < 0) { p.y = 0; p.by = Math.abs(p.by); p.vy = Math.abs(p.vy) * .6; } else if (p.y > H) { p.y = H; p.by = -Math.abs(p.by); p.vy = -Math.abs(p.vy) * .6; }
        }
    }

    function pintar() {
        var claro = document.documentElement.getAttribute('data-theme') === 'light', rgb = claro ? '200,16,32' : '255,51,51', h = halo(rgb), i, j, p, o, dx, dy, d;
        c.clearRect(0, 0, W, H);
        var linea = function (x1, y1, x2, y2, a, w) { c.strokeStyle = 'rgba(' + rgb + ',' + a.toFixed(2) + ')'; c.lineWidth = w; c.beginPath(); c.moveTo(x1, y1); c.lineTo(x2, y2); c.stroke(); };
        for (i = 0; i < puntos.length; i++) {
            p = puntos[i];
            for (j = i + 1; j < puntos.length; j++) {
                o = puntos[j]; dx = p.x - o.x; dy = p.y - o.y;
                if (dx > UNION || dx < -UNION || dy > UNION || dy < -UNION) continue;
                d = dx * dx + dy * dy;
                if (d < UNION * UNION) { d = 1 - Math.sqrt(d) / UNION; if (d > .04) linea(p.x, p.y, o.x, o.y, d * .55, .4 + d * .8); }
            }
            if (raton.dentro && raton.suelta <= 0) {
                dx = p.x - raton.x; dy = p.y - raton.y; d = 1 - Math.sqrt(dx * dx + dy * dy) / (UNION * 1.5);
                if (d > .04) linea(p.x, p.y, raton.x, raton.y, d * .6, 1.1);
            }
        }
        for (i = 0; i < puntos.length; i++) {
            p = puntos[i]; d = p.t * p.g;
            c.drawImage(h, p.x - d * 4, p.y - d * 4, d * 8, d * 8);
            c.fillStyle = 'rgb(' + rgb + ')'; c.beginPath(); c.arc(p.x, p.y, d, 0, 6.2832); c.fill();
            c.fillStyle = 'rgba(255,255,255,.85)'; c.beginPath(); c.arc(p.x - d * .3, p.y - d * .3, d * .36, 0, 6.2832); c.fill();
        }
    }

    function ciclo(t) {
        // El paso depende del tiempo real: se mueve igual en pantallas de 60 y de 144 Hz
        var dt = antes ? Math.min(3, (t - antes) / 16.67) : 1; antes = t;
        mover(dt); pintar(); cuadro = requestAnimationFrame(ciclo);
    }
    function activar() {
        var debe = visible && !document.hidden;
        if (debe && !cuadro) { antes = 0; cuadro = requestAnimationFrame(ciclo); }
        else if (!debe && cuadro) { cancelAnimationFrame(cuadro); cuadro = 0; }
    }
    function ubicar(e) {
        var r = lienzo.getBoundingClientRect();
        raton.x = e.clientX - r.left; raton.y = e.clientY - r.top;
        return raton.dentro = raton.x >= 0 && raton.x <= W && raton.y >= 0 && raton.y <= H;
    }
    function separar(e) {
        if (!ubicar(e)) return;
        raton.suelta = 75; // algo más de un segundo sin atraer, para que se alcancen a separar
        puntos.forEach(function (p) {
            var dx = p.x - raton.x, dy = p.y - raton.y, d = Math.sqrt(dx * dx + dy * dy), a = d > 4 ? Math.atan2(dy, dx) + azar(-.35, .35) : azar(0, Math.PI * 2);
            if (d < alcance * 1.15) { var f = azar(12, 34) * (1 - d / (alcance * 1.3)); p.vx += Math.cos(a) * f; p.vy += Math.sin(a) * f; }
        });
    }

    zona.addEventListener('pointermove', ubicar);
    zona.addEventListener('pointerdown', separar);
    zona.addEventListener('pointerleave', function () { raton.dentro = false; });
    zona.addEventListener('pointerup', function (e) { if (e.pointerType !== 'mouse') raton.dentro = false; });
    zona.addEventListener('pointercancel', function () { raton.dentro = false; });
    document.addEventListener('visibilitychange', activar);
    if ('ResizeObserver' in window) new ResizeObserver(medir).observe(zona); else window.addEventListener('resize', medir);
    // Fuera de la pantalla no gasta batería
    if ('IntersectionObserver' in window) new IntersectionObserver(function (x) { visible = x[x.length - 1].isIntersecting; activar(); }).observe(zona);
    medir(); activar();

})();
