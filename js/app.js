let miId = localStorage.getItem('jugador_id') || '';
let candidatoSeleccionado = null;
let estadoActual = '';
let enDesempateAnterior = false;
let audioCtx = null;
let audioDesbloqueado = false;
let consultando = false;
let fallosRegistro = 0;
let temporizadorPolling = null;

const params = new URLSearchParams(window.location.search);
if (params.get('admin') === '1') {
    document.querySelector('#btn-admin-reset').classList.remove('oculto');
}

function desbloquearAudio() {
    try {
        if (!audioCtx) {
            const AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;
            audioCtx = new AudioContext();
        }
        if (audioCtx.state === 'suspended') {
            audioCtx.resume();
        }
        if (!audioDesbloqueado && audioCtx.state === 'running') {
            const buffer = audioCtx.createBuffer(1, 1, 22050);
            const source = audioCtx.createBufferSource();
            source.buffer = buffer;
            source.connect(audioCtx.destination);
            source.start(0);
            audioDesbloqueado = true;
        }
    } catch (e) {
        console.warn('No se pudo desbloquear audio:', e);
    }
}

['pointerdown', 'touchstart', 'click', 'keydown'].forEach(ev => {
    document.addEventListener(ev, desbloquearAudio, { passive: true });
});

async function reproducirSonidoVotacion(esDesempate = false) {
    try {
        desbloquearAudio();
        if (!audioCtx) return;
        if (audioCtx.state === 'suspended') {
            await audioCtx.resume();
        }

        const ahora = audioCtx.currentTime;
        const duracionTotal = 3.0;

        const oscBajo = audioCtx.createOscillator();
        const filtroBajo = audioCtx.createBiquadFilter();
        const gainBajo = audioCtx.createGain();

        oscBajo.type = 'sawtooth';
        oscBajo.frequency.setValueAtTime(110, ahora);
        oscBajo.frequency.linearRampToValueAtTime(82.41, ahora + 1.5);
        oscBajo.frequency.linearRampToValueAtTime(73.42, ahora + duracionTotal);

        filtroBajo.type = 'lowpass';
        filtroBajo.frequency.setValueAtTime(420, ahora);

        gainBajo.gain.setValueAtTime(0.001, ahora);
        gainBajo.gain.linearRampToValueAtTime(0.35, ahora + 0.08);
        gainBajo.gain.setValueAtTime(0.28, ahora + 2.2);
        gainBajo.gain.exponentialRampToValueAtTime(0.001, ahora + duracionTotal);

        oscBajo.connect(filtroBajo);
        filtroBajo.connect(gainBajo);
        gainBajo.connect(audioCtx.destination);

        oscBajo.start(ahora);
        oscBajo.stop(ahora + duracionTotal);

        const secuencia = esDesempate
            ? [
                { t: 0.05, f: 440.00, d: 0.45, slide: false },
                { t: 0.55, f: 523.25, d: 0.45, slide: false },
                { t: 1.05, f: 440.00, d: 0.45, slide: false },
                { t: 1.60, f: 587.33, d: 1.30, slide: true }
            ]
            : [
                { t: 0.05, f: 329.63, d: 0.50, slide: false },
                { t: 0.60, f: 392.00, d: 0.50, slide: false },
                { t: 1.15, f: 493.88, d: 0.55, slide: false },
                { t: 1.75, f: 466.16, d: 1.20, slide: true }
            ];

        secuencia.forEach(nota => {
            const inicio = ahora + nota.t;
            const osc = audioCtx.createOscillator();
            const filtro = audioCtx.createBiquadFilter();
            const gain = audioCtx.createGain();

            osc.type = 'square';
            osc.frequency.setValueAtTime(nota.f, inicio);

            if (nota.slide) {
                osc.frequency.exponentialRampToValueAtTime(nota.f * 1.22, inicio + nota.d * 0.85);
            }

            filtro.type = 'lowpass';
            filtro.frequency.setValueAtTime(1400, inicio);

            gain.gain.setValueAtTime(0.001, inicio);
            gain.gain.linearRampToValueAtTime(0.24, inicio + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.001, inicio + nota.d);

            osc.connect(filtro);
            filtro.connect(gain);
            gain.connect(audioCtx.destination);

            osc.start(inicio);
            osc.stop(inicio + nota.d + 0.02);
        });
    } catch (e) {
        console.warn('Error reproduciendo sonido:', e);
    }
}

async function postJSON(url, body = {}) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    });
    return res.json();
}

function mostrarVista(idVista) {
    document.querySelectorAll('main section').forEach(sec => sec.classList.add('oculto'));
    document.querySelector(`#${idVista}`).classList.remove('oculto');

    const btnSalir = document.querySelector('#btn-salir-sala');
    if (btnSalir) {
        if (idVista === 'vista-login') {
            btnSalir.classList.add('oculto');
        } else {
            btnSalir.classList.remove('oculto');
        }
    }
}

function mostrarErrorLogin(mensaje) {
    let cajaError = document.querySelector('#error-login');
    if (!cajaError) {
        cajaError = document.createElement('p');
        cajaError.id = 'error-login';
        cajaError.style.cssText = 'background:#c62828;color:#fff;padding:10px;border-radius:8px;margin:10px 14px 4px;font-weight:bold;text-align:center;';
        document.querySelector('#vista-login').appendChild(cajaError);
    }
    cajaError.textContent = mensaje;
    cajaError.classList.remove('oculto');
}

document.querySelector('#btn-unirse').addEventListener('click', async () => {
    desbloquearAudio();
    const nombre = document.querySelector('#input-nombre').value.trim();
    if (!nombre) return mostrarErrorLogin('⚠️ Escribe tu nombre para entrar.');

    const res = await postJSON('api/unirse.php', { nombre });
    if (res.ok) {
        const cajaError = document.querySelector('#error-login');
        if (cajaError) cajaError.classList.add('oculto');
        miId = res.jugador_id;
        fallosRegistro = 0;
        localStorage.setItem('jugador_id', miId);
        consultarEstado();
    } else {
        mostrarErrorLogin(res.error || '⛔ No puedes entrar: la partida ya ha comenzado.');
    }
});

document.querySelector('#btn-salir-sala').addEventListener('click', async () => {
    if (!miId) return;
    const idSalir = miId;
    miId = '';
    localStorage.removeItem('jugador_id');
    mostrarVista('vista-login');
    await postJSON('api/salir.php', { jugador_id: idSalir });
});

document.querySelector('#btn-listo').addEventListener('click', async (e) => {
    desbloquearAudio();
    e.target.disabled = true;
    e.target.textContent = 'Esperando al resto...';
    await postJSON('api/listo.php', { jugador_id: miId });
    consultarEstado();
});

document.querySelector('#btn-terminar-turno').addEventListener('click', async (e) => {
    desbloquearAudio();
    e.target.disabled = true;
    e.target.textContent = 'Pasando turno...';
    await postJSON('api/siguiente_turno.php', { jugador_id: miId });
    consultarEstado();
});

document.querySelector('#btn-decidir-votar').addEventListener('click', async () => {
    desbloquearAudio();
    document.querySelector('#btn-decidir-votar').disabled = true;
    document.querySelector('#btn-decidir-pasar').disabled = true;
    await postJSON('api/decidir_votar.php', { jugador_id: miId, opcion: 'VOTAR' });
    consultarEstado();
});

document.querySelector('#btn-decidir-pasar').addEventListener('click', async () => {
    desbloquearAudio();
    document.querySelector('#btn-decidir-votar').disabled = true;
    document.querySelector('#btn-decidir-pasar').disabled = true;
    await postJSON('api/decidir_votar.php', { jugador_id: miId, opcion: 'PASAR' });
    consultarEstado();
});

document.querySelector('#btn-confirmar-voto').addEventListener('click', async (e) => {
    if (!candidatoSeleccionado) return;
    desbloquearAudio();
    e.target.disabled = true;
    e.target.textContent = 'Voto enviado...';
    await postJSON('api/votar.php', { votante_id: miId, votado_id: candidatoSeleccionado });
    consultarEstado();
});

document.querySelector('#btn-enviar-palabra').addEventListener('click', async (e) => {
    const palabra = document.querySelector('#input-adivinar').value.trim();
    if (!palabra) return;
    e.target.disabled = true;
    await postJSON('api/adivinar.php', { jugador_id: miId, palabra });
    consultarEstado();
});

document.querySelector('#btn-continuar').addEventListener('click', async (e) => {
    desbloquearAudio();
    e.target.disabled = true;
    e.target.textContent = 'Esperando al resto...';
    await postJSON('api/continuar.php', { jugador_id: miId });
    consultarEstado();
});

document.querySelector('#btn-admin-reset').addEventListener('click', async () => {
    if (confirm('¿Reiniciar sala y expulsar a todos?')) {
        await postJSON('api/reset.php');
        localStorage.removeItem('jugador_id');
        location.reload();
    }
});

function programarSiguienteConsulta() {
    clearTimeout(temporizadorPolling);
    temporizadorPolling = setTimeout(consultarEstado, 1500);
}

async function consultarEstado() {
    if (!miId) {
        mostrarVista('vista-login');
        programarSiguienteConsulta();
        return;
    }

    if (consultando) return;
    consultando = true;

    try {
        const res = await fetch(`api/estado.php?jugador_id=${encodeURIComponent(miId)}&t=${Date.now()}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const datos = await res.json();

        if (!datos.registrado) {
            fallosRegistro++;
            if (fallosRegistro >= 2) {
                localStorage.removeItem('jugador_id');
                miId = '';
                fallosRegistro = 0;
                mostrarVista('vista-login');
            }
        } else {
            fallosRegistro = 0;
            renderizar(datos);
        }
    } catch (err) {
        console.warn('Microcorte de conexión, reintentando...', err);
    } finally {
        consultando = false;
        programarSiguienteConsulta();
    }
}

function renderizar(datos) {
    const yo = datos.jugadores.find(j => j.id === miId);
    const vivos = datos.jugadores.filter(j => !j.eliminado);

    if (yo && yo.eliminado && datos.estado !== 'FIN_PARTIDA' && datos.estado !== 'LOBBY') {
        mostrarVista('vista-resultado');
        const banner = document.querySelector('#banner-resultado');
        banner.className = 'banner-final banner-derrota';
        banner.innerHTML = `
            <h2>¡ELIMINADO!</h2>
            <p>Te han expulsado en la votación y eras inocente. Espera a que termine la partida para jugar la siguiente...</p>
        `;
        document.querySelector('#estado-continuar').textContent = `Jugadores vivos en ronda: ${vivos.length}`;
        document.querySelector('#btn-continuar').classList.add('oculto');
        estadoActual = datos.estado;
        return;
    }

    document.querySelector('#btn-continuar').classList.remove('oculto');

    // 1. LOBBY
    if (datos.estado === 'LOBBY') {
        mostrarVista('vista-lobby');
        document.querySelector('#lista-lobby').innerHTML = datos.jugadores.map(j => `
            <li>
                <span>🎄 ${j.nombre} ${j.id === miId ? '(Tú)' : ''}</span>
                <span>${j.listo ? '✅ Listo' : '⏳ Esperando'}</span>
            </li>
        `).join('');

        const btnListo = document.querySelector('#btn-listo');
        if (yo && !yo.listo) {
            btnListo.disabled = false;
            btnListo.textContent = '✔ Estoy Listo';
        }
    }

    // 2. JUGANDO POR TURNOS AL AZAR
    else if (datos.estado === 'JUGANDO') {
        mostrarVista('vista-juego');
        candidatoSeleccionado = null;
        enDesempateAnterior = false;

        const avisoExpulsado = datos.ultimo_expulsado
            ? `<p style="background:#c62828;color:#fff;padding:8px;border-radius:8px;margin-bottom:10px;font-weight:bold;">❌ ${datos.ultimo_expulsado} era inocente. ¡La partida sigue!</p>`
            : '';

        const caja = document.querySelector('#caja-rol');
        if (datos.es_impostor) {
            caja.className = 'caja-secreta impostor';
            caja.innerHTML = `${avisoExpulsado}<p>🕵️ ¡ERES EL IMPOSTOR!</p><div class="palabra-grande">Pista: ${datos.pista}</div>`;
        } else {
            caja.className = 'caja-secreta';
            caja.innerHTML = `${avisoExpulsado}<p>🎅 Tu palabra secreta es:</p><div class="palabra-grande">${datos.palabra}</div>`;
        }

        const esMiTurno = (datos.turno_actual_id === miId);
        const cajaTurno = document.querySelector('#caja-turno');
        const btnTurno = document.querySelector('#btn-terminar-turno');

        if (esMiTurno) {
            cajaTurno.innerHTML = `
                <p style="color:#ffd54f;font-weight:900;font-size:1.15rem;">🎤 ¡ES TU TURNO! (${datos.turno_numero}/${datos.total_turnos})</p>
                <p style="font-size:0.9rem;margin-top:4px;">Di tu palabra en voz alta y pulsa el botón de abajo.</p>
            `;
            btnTurno.classList.remove('oculto');
            btnTurno.disabled = false;
            btnTurno.textContent = '✔ Ya he dicho mi palabra';
        } else {
            cajaTurno.innerHTML = `
                <p style="font-size:0.95rem;">🗣️ Turno ${datos.turno_numero} de ${datos.total_turnos}:</p>
                <p style="color:#ffd54f;font-weight:900;font-size:1.2rem;margin-top:4px;">${datos.turno_actual_nombre}</p>
                <p style="font-size:0.85rem;opacity:0.85;margin-top:4px;">Estate atento a lo que dice...</p>
            `;
            btnTurno.classList.add('oculto');
        }
    }

    // 2.5. DECISIÓN: VOTAR O PASAR
    else if (datos.estado === 'DECISION_VOTAR') {
        mostrarVista('vista-decision');

        const subDecision = document.querySelector('#subtitulo-decision');
        if (datos.empate_decision) {
            subDecision.innerHTML = '<span style="color:#ffd54f;font-weight:bold;">⚖️ ¡Ha quedado empate! Volved a votar si queréis acusar o pasar:</span>';
        } else {
            subDecision.textContent = 'Todos habéis dicho vuestra palabra. ¿Votamos o seguimos otra ronda?';
        }

        document.querySelector('#estado-decision').textContent = `Votos: ${datos.total_votos_decision} de ${vivos.length}`;

        const btnVotar = document.querySelector('#btn-decidir-votar');
        const btnPasar = document.querySelector('#btn-decidir-pasar');

        if (datos.ya_decidi) {
            btnVotar.disabled = true;
            btnPasar.disabled = true;
        } else {
            btnVotar.disabled = false;
            btnPasar.disabled = false;
        }
    }

    // 3. VOTACIÓN DE SOSPECHOSOS
    else if (datos.estado === 'VOTACION') {
        mostrarVista('vista-votacion');

        const empatadosIds = datos.candidatos_desempate || [];
        const esDesempate = empatadosIds.length > 0;

        if (estadoActual !== 'VOTACION') {
            reproducirSonidoVotacion(false);
        } else if (esDesempate && !enDesempateAnterior) {
            reproducirSonidoVotacion(true);
        }

        if (esDesempate && !enDesempateAnterior) {
            candidatoSeleccionado = null;
        }
        enDesempateAnterior = esDesempate;

        const subtituloVotacion = document.querySelector('#vista-votacion .subtitulo');
        subtituloVotacion.innerHTML = esDesempate
            ? '<span style="color:#ffd54f;font-weight:bold;">⚖️ ¡EMPATE! Volved a votar solo entre los empatados:</span>'
            : '¿Quién crees que es el impostor?';

        document.querySelector('#estado-votos').textContent = `Votos: ${datos.total_votos} de ${vivos.length}`;

        const btnConfirmar = document.querySelector('#btn-confirmar-voto');
        if (datos.ya_vote) {
            btnConfirmar.disabled = true;
            btnConfirmar.textContent = '✔ Voto registrado';
        } else {
            btnConfirmar.textContent = '✔ Votar';
            btnConfirmar.disabled = !candidatoSeleccionado;
        }

        const listaCandidatos = esDesempate
            ? vivos.filter(j => empatadosIds.includes(j.id))
            : vivos;

        document.querySelector('#grid-votacion').innerHTML = listaCandidatos.map(j => `
            <div class="opcion-voto ${candidatoSeleccionado === j.id ? 'seleccionado' : ''}" 
                 onclick="seleccionarVoto('${j.id}', ${datos.ya_vote})">
                <span>🎅 ${j.nombre}</span>
                <span>${candidatoSeleccionado === j.id ? '✅' : '⚪'}</span>
            </div>
        `).join('');
    }

    // 4. ÚLTIMA OPORTUNIDAD DEL IMPOSTOR
    else if (datos.estado === 'ULTIMA_OPORTUNIDAD') {
        mostrarVista('vista-adivinar');
        if (datos.es_impostor) {
            document.querySelector('#panel-impostor-adivina').classList.remove('oculto');
            document.querySelector('#panel-esperando-impostor').classList.add('oculto');
            if (estadoActual !== 'ULTIMA_OPORTUNIDAD') {
                document.querySelector('#input-adivinar').value = '';
                document.querySelector('#btn-enviar-palabra').disabled = false;
            }
        } else {
            document.querySelector('#panel-impostor-adivina').classList.add('oculto');
            document.querySelector('#panel-esperando-impostor').classList.remove('oculto');
        }
    }

    // 5. FIN DE PARTIDA
    else if (datos.estado === 'FIN_PARTIDA') {
        mostrarVista('vista-resultado');
        const banner = document.querySelector('#banner-resultado');
        const res = datos.resultado_final;
        const soyImp = datos.es_impostor;
        const nombreImp = datos.nombre_impostor || 'Desconocido';
        const palabraSecreta = datos.palabra_final || '';

        let titulo = '', subtitulo = '', clase = '';
        let rolTxt = soyImp ? '🕵️ Tú eras el Impostor' : '🎅 Eras inocente';

        if (res === 'GANAN_JUGADORES') {
            clase = soyImp ? 'banner-derrota' : 'banner-victoria';
            titulo = soyImp ? '¡DERROTA!' : '¡VICTORIA!';
            subtitulo = soyImp ? 'Te han descubierto...' : '¡Habéis descubierto al impostor!';
        } else if (res === 'GANA_IMPOSTOR_PALABRA') {
            clase = soyImp ? 'banner-victoria' : 'banner-derrota';
            titulo = soyImp ? '¡VICTORIA!' : '¡DERROTA!';
            subtitulo = soyImp ? '¡Has engañado a todos y has adivinado la palabra!' : 'El impostor ha escapado y ha adivinado la palabra...';
        } else if (res === 'GANA_IMPOSTOR_INOCENTE_VOTADO') {
            clase = soyImp ? 'banner-victoria' : 'banner-derrota';
            titulo = soyImp ? '¡VICTORIA!' : '¡DERROTA!';
            subtitulo = soyImp ? '¡Has engañado a todos y solo quedáis dos!' : 'Solo quedáis dos jugadores: ¡el impostor ha ganado!';
        }

        banner.className = `banner-final ${clase}`;
        banner.innerHTML = `
            <h2>${titulo}</h2>
            <p>${subtitulo}</p>
            <p style="margin-top:10px;font-size:1.1rem;">🕵️ El impostor era: <strong>${nombreImp}</strong></p>
            ${palabraSecreta ? `<p style="margin-top:4px;font-size:1rem;">🎄 La palabra era: <strong>${palabraSecreta}</strong></p>` : ''}
            <span class="etiqueta-rol" style="display:inline-block;margin-top:10px;">${rolTxt}</span>
        `;

        const listosSeguir = datos.jugadores.filter(j => j.continuar).length;
        document.querySelector('#estado-continuar').textContent = `Listos para siguiente partida: ${listosSeguir} de ${datos.jugadores.length}`;

        const btnCont = document.querySelector('#btn-continuar');
        if (yo && !yo.continuar) {
            btnCont.disabled = false;
            btnCont.textContent = 'Continuar';
        }
    }

    estadoActual = datos.estado;
}

window.seleccionarVoto = function(id, yaVote) {
    if (yaVote) return;
    desbloquearAudio();
    candidatoSeleccionado = id;
    document.querySelector('#btn-confirmar-voto').disabled = false;
    consultarEstado();
};

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && miId) {
        desbloquearAudio();
        consultarEstado();
    }
});

// Al cerrar la pestaña o salir de la página en PC/navegador avisa al servidor
window.addEventListener('beforeunload', () => {
    if (miId) {
        navigator.sendBeacon(`api/salir.php?jugador_id=${encodeURIComponent(miId)}`);
    }
});

consultarEstado();