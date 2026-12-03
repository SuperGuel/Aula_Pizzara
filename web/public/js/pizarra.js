// Pizarra del navegador: dibuja en el canvas y habla con el servicio de Rust por WebSocket.
// Los puntos se mandan entre 0 y 1 para que el dibujo se vea igual en cualquier pantalla.
(function () {
    const cfg = window.AULA;
    const canvas = document.getElementById('board');
    const ctx = canvas.getContext('2d');
    const $ = (id) => document.getElementById(id);

    let ws = null;
    let me = null;            // quién soy (lo manda el servidor)
    let pencil = { holder: null, queue: [] };
    let strokes = [];         // trazos ya aceptados
    let current = null;       // trazo que estoy dibujando ahora
    let closedByServer = false;

    // ---------- dibujo ----------
    function drawStroke(s) {
        if (!s.points.length) return;
        ctx.strokeStyle = s.color;
        ctx.fillStyle = s.color;
        ctx.lineWidth = s.width;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        const [x0, y0] = s.points[0];
        if (s.points.length === 1) {
            ctx.beginPath();
            ctx.arc(x0 * canvas.width, y0 * canvas.height, s.width / 2, 0, Math.PI * 2);
            ctx.fill();
            return;
        }
        ctx.beginPath();
        ctx.moveTo(x0 * canvas.width, y0 * canvas.height);
        for (const [x, y] of s.points.slice(1)) ctx.lineTo(x * canvas.width, y * canvas.height);
        ctx.stroke();
    }

    function redraw() {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        strokes.forEach(drawStroke);
        if (current) drawStroke(current);
    }

    // ---------- lápiz ----------
    function iCanDraw() {
        return !!me && (me.teacher || (pencil.holder && pencil.holder.id === me.id));
    }

    function renderPencil() {
        const holding = pencil.holder && me && pencil.holder.id === me.id;
        const queued = me && pencil.queue.some((p) => p.id === me.id);
        $('holder').textContent = pencil.holder ? 'Lo tiene: ' + pencil.holder.name : 'Libre';
        $('btn-request').hidden = holding || queued;
        $('btn-release').hidden = !(holding || queued);
        $('btn-release').textContent = holding ? 'Soltar lápiz' : 'Salir de la cola';
        const q = $('queue');
        q.innerHTML = '';
        pencil.queue.forEach((p) => {
            const li = document.createElement('li');
            li.textContent = p.name;
            q.appendChild(li);
        });
        $('lock').hidden = iCanDraw();
        canvas.style.cursor = iCanDraw() ? 'crosshair' : 'not-allowed';
    }

    // ---------- conexión ----------
    function setConn(text, cls) {
        const el = $('conn');
        el.textContent = text;
        el.className = 'tag ' + (cls || '');
    }

    function say(text) {
        $('msg').textContent = text || '';
    }

    function send(obj) {
        if (ws && ws.readyState === WebSocket.OPEN) ws.send(JSON.stringify(obj));
    }

    async function connect() {
        setConn('conectando…');
        let data;
        try {
            const r = await fetch(cfg.ticketUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (!r.ok) throw new Error((await r.json()).message || 'No se pudo entrar');
            data = await r.json();
        } catch (e) {
            setConn('sin conexión', 'bad');
            say(e.message);
            if (!closedByServer) setTimeout(connect, 4000);
            return;
        }

        ws = new WebSocket(data.ws_url + '?ticket=' + encodeURIComponent(data.ticket));
        ws.onopen = () => { setConn('conectado', 'ok'); say(''); };
        ws.onmessage = (ev) => onMessage(JSON.parse(ev.data));
        ws.onclose = () => {
            if (closedByServer) return;
            setConn('reconectando…', 'bad');
            setTimeout(connect, 2000);
        };
    }

    function onMessage(m) {
        switch (m.type) {
            case 'state':
                me = m.you;
                strokes = m.strokes;
                pencil = m.pencil;
                redraw();
                renderPencil();
                break;
            case 'stroke':
                strokes.push(m.stroke);
                redraw();
                break;
            case 'cleared':
                strokes = [];
                redraw();
                break;
            case 'pencil':
                pencil = { holder: m.holder, queue: m.queue };
                renderPencil();
                break;
            case 'error':
                say(m.message);
                break;
            case 'closed':
                closedByServer = true;
                setConn('clase terminada', 'bad');
                say('El profesor terminó la clase.');
                break;
        }
    }

    // ---------- ratón / dedo ----------
    function pos(ev) {
        const r = canvas.getBoundingClientRect();
        const x = Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width));
        const y = Math.min(1, Math.max(0, (ev.clientY - r.top) / r.height));
        return [Math.round(x * 10000) / 10000, Math.round(y * 10000) / 10000];
    }

    canvas.addEventListener('pointerdown', (ev) => {
        if (!iCanDraw()) { say('Pide el lápiz para poder dibujar.'); return; }
        canvas.setPointerCapture(ev.pointerId);
        current = {
            color: $('eraser').checked ? '#ffffff' : $('color').value,
            width: Number($('width').value) * ($('eraser').checked ? 3 : 1),
            points: [pos(ev)],
        };
        redraw();
    });

    canvas.addEventListener('pointermove', (ev) => {
        if (!current) return;
        if (current.points.length < 5000) current.points.push(pos(ev));
        redraw();
    });

    function finish() {
        if (!current) return;
        const s = current;
        current = null;
        send({ type: 'stroke.commit', client_op_id: uuid(), stroke: s });
    }
    canvas.addEventListener('pointerup', finish);
    canvas.addEventListener('pointercancel', finish);

    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'op-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }

    // ---------- botones ----------
    $('btn-request').onclick = () => send({ type: 'pencil.request' });
    $('btn-release').onclick = () => send({ type: 'pencil.release' });
    if ($('btn-revoke')) $('btn-revoke').onclick = () => send({ type: 'pencil.revoke' });
    if ($('btn-clear')) {
        $('btn-clear').onclick = () => {
            if (confirm('¿Borrar toda la pizarra para todos?')) send({ type: 'board.clear' });
        };
    }

    // Mientras tengo el lápiz, aviso cada 10 s que sigo aquí para que no me lo quiten.
    setInterval(() => {
        if (pencil.holder && me && pencil.holder.id === me.id) send({ type: 'pencil.renew' });
    }, 10000);

    connect();
})();
