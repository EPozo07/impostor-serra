let miId = sessionStorage.getItem('jugador_id') || '';
let candidatoSeleccionado = null;
let estadoActual = '';
let enDesempateAnterior = false;
let audioCtx = null;

const params = new URLSearchParams(window.location.search);
if (params.get('admin') === '1') {
    document.querySelector('#btn-admin-reset').classList.remove('oculto');
}

// Desbloquea el audio en móviles tras cualquier toque del usuario
function desbloquearAudio() {
    if (!audioCtx) {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (AudioContext) {
            audioCtx = new AudioContext();
        }
    }
    if (audioCtx && audioCtx.state === 'suspended') {
        audioCtx.resume();
    }
}

document.addEventListener('click', desbloquearAudio, { passive: true });
document.addEventListener('touchstart', desbloquearAudio, { passive: true });

// Sonido de tensión / interrogación estilo Impostor al empezar la votación
function reproducirSonidoVotacion(esDesempate = false) {
    try {
        desbloquearAudio();
        if (!audioCtx) return;

        const ahora = audioCtx.currentTime;

        // Golpe grave de impacto inicial ("¡DUN!")
        const oscGrave = audioCtx.createOscillator();
        const gainGrave = audioCtx.createGain();
        oscGrave.type = 'sawtooth';
        oscGrave.frequency.setValueAtTime(110, ahora);
        oscGrave.frequency.exponentialRampToValueAtTime(55, ahora + 0.45);

        gainGrave.gain.setValueAtTime(0.28, ahora);
        gainGrave.gain.exponentialRampToValueAtTime(0.001, ahora + 0.5);

        oscGrave.connect(gainGrave);
        gainGrave.connect(audioCtx.destination);
        oscGrave.start(ahora);
        oscGrave.stop(ahora + 0.5);

        // Notas de intriga / interrogación ascendentes
        const notas = esDesempate ? [440, 523.25, 659.25] : [329.63, 392.00, 493.88, 622.25];
        notas.forEach((freq, i) => {
            const inicio = ahora + 0.12 + i * 0.14;
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();

            osc.type = 'triangle';
            osc.frequency.setValueAtTime(freq, inicio);
            // Ligero deslizamiento hacia arriba en la última nota para dar tono de pregunta ("¿?")
            if (i === notas.length - 1) {
                osc.frequency.exponentialRampToValueAtTime(freq * 1.12, inicio + 0.35);
            }

            gain.gain.setValueAtTime(0.001, inicio);
            gain.gain.linearRampToValueAtTime(0.22, inicio + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.001, inicio + 0.38);

            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(inicio);
            osc.stop(inicio + 0.4);
        });
    } catch (e) {
        console.warn('Audio bloqueado por el navegador:', e);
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
}

function mostrarErrorLogin(mensaje) {
    let cajaError = document.querySelector('#error-login');
    if (!cajaError) {
        cajaError = document.createElement('p');
        cajaError.id = 'error-login';
        cajaError.style.cssText = 'background:#c62828;color:#fff;padding:10px;border-radius:8px;margin-top:12px;font-weight:bold;text-align:center;';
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
        sessionStorage.setItem('jugador_id', miId);
        consultarEstado();
    } else {
        mostrarErrorLogin(res.error || '⛔ No puedes entrar: la partida ya ha comenzado.');
    }
});

document.querySelector('#btn-listo').addEventListener('click', async (e) => {
    desbloquearAudio();
    e.target.disabled = true;
    e.target.textContent = 'Esperando al resto...';
    await postJSON('api/listo.php', { jugador_id: miId });
    consultarEstado();
});

document.querySelector('#btn-hora-votar').addEventListener('click', async (e) => {
    desbloquearAudio();
    e.target.disabled = true;
    await postJSON('api/votar_inicio.php', { jugador_id: miId });
    consultarEstado();
});

document.querySelector('#btn-confirmar-voto').addEventListener('click', async (e) => {
    if (!candidatoSeleccionado) return;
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
        sessionStorage.removeItem('jugador_id');
        location.reload();
    }
});

async function consultarEstado() {
    if (!miId) {
        mostrarVista('vista-login');
        return;
    }

    try {
        const res = await fetch(`api/estado.php?jugador_id=${encodeURIComponent(miId)}`);
        const datos = await res.json();

        if (!datos.registrado) {
            sessionStorage.removeItem('jugador_id');
            miId = '';
            mostrarVista('vista-login');
            return;
        }

        renderizar(datos);
    } catch (err) {
        console.error('Error de conexión:', err);
    }
}

function renderizar(datos) {
    const yo = datos.jugadores.find(j => j.id === miId);
    const vivos = datos.jugadores.filter(j => !j.eliminado);

    // Si fui eliminado, espero mientras la partida siga activa; al llegar a FIN_PARTIDA paso al resultado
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

    // 2. JUGANDO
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

        const quierenVotar = vivos.filter(j => j.quiere_votar).length;
        const btnVotar = document.querySelector('#btn-hora-votar');

        if (yo && yo.quiere_votar) {
            btnVotar.disabled = true;
            btnVotar.textContent = `⏳ Esperando votación (${quierenVotar}/${vivos.length})`;
        } else {
            btnVotar.disabled = false;
            btnVotar.textContent = `🗳️ Hora de votar (${quierenVotar}/${vivos.length})`;
        }
    }

    // 3. VOTACIÓN (Suena interrogación al entrar o al saltar desempate)
    else if (datos.estado === 'VOTACION') {
        mostrarVista('vista-votacion');

        const empatadosIds = datos.candidatos_desempate || [];
        const esDesempate = empatadosIds.length > 0;

        // Dispara el sonido una sola vez al empezar la votación o al empezar el desempate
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
    candidatoSeleccionado = id;
    document.querySelector('#btn-confirmar-voto').disabled = false;
    consultarEstado();
};

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && miId) {
        consultarEstado();
    }
});

window.addEventListener('pagehide', () => {
    if (miId) {
        navigator.sendBeacon(`api/salir.php?jugador_id=${encodeURIComponent(miId)}`);
    }
});

consultarEstado();
setInterval(consultarEstado, 1500);