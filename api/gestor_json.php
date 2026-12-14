<?php
define('RUTA_PARTIDA', __DIR__ . '/../data/partida.json');
define('RUTA_PALABRAS', __DIR__ . '/../data/palabras.json');
define('TIEMPO_CADUCIDAD', 900); // 15 mins de sala inactiva
define('TIMEOUT_JUGADOR', 12);   // 12 seg sin conexión -> expulsa automáticamente al que se va

function estadoInicial() {
    return [
        "ultima_actividad" => time(),
        "estado" => "LOBBY",
        "palabra_secreta" => null,
        "pista_impostor" => null,
        "impostor_id" => null,
        "ultimo_expulsado" => null,
        "orden_turnos" => [],
        "indice_turno" => 0,
        "votos_decision" => [],
        "empate_decision" => false,
        "candidatos_desempate" => [],
        "resultado_final" => null,
        "jugadores" => [],
        "votos" => []
    ];
}

function haCaducado($datos) {
    if (!isset($datos['ultima_actividad'])) return true;
    return (time() - $datos['ultima_actividad']) > TIEMPO_CADUCIDAD;
}

function generarTurnosVivos(&$datos) {
    $vivos = array_values(array_filter($datos['jugadores'], fn($j) => empty($j['eliminado'])));
    $ids = array_column($vivos, 'id');
    shuffle($ids);
    $datos['orden_turnos'] = $ids;
    $datos['indice_turno'] = 0;
}

function expulsarJugador($datos, $jugadorId) {
    $datos['jugadores'] = array_values(array_filter(
        $datos['jugadores'],
        fn($j) => $j['id'] !== $jugadorId
    ));
    unset($datos['votos'][$jugadorId]);
    unset($datos['votos_decision'][$jugadorId]);

    if (!empty($datos['orden_turnos'])) {
        $posEliminado = array_search($jugadorId, $datos['orden_turnos']);
        if ($posEliminado !== false) {
            array_splice($datos['orden_turnos'], $posEliminado, 1);
            if ($posEliminado < $datos['indice_turno'] && $datos['indice_turno'] > 0) {
                $datos['indice_turno']--;
            }
            if ($datos['estado'] === 'JUGANDO' && $datos['indice_turno'] >= count($datos['orden_turnos'])) {
                $datos['votos_decision'] = [];
                $datos['empate_decision'] = false;
                $datos['estado'] = 'DECISION_VOTAR';
            }
        }
    }

    if (!empty($datos['candidatos_desempate'])) {
        $datos['candidatos_desempate'] = array_values(array_filter(
            $datos['candidatos_desempate'],
            fn($id) => $id !== $jugadorId
        ));
    }

    if ($datos['estado'] !== 'LOBBY') {
        $vivos = array_filter($datos['jugadores'], fn($j) => empty($j['eliminado']));
        if (count($vivos) < 3 || $jugadorId === $datos['impostor_id']) {
            $datos['estado'] = 'LOBBY';
            $datos['palabra_secreta'] = null;
            $datos['pista_impostor'] = null;
            $datos['impostor_id'] = null;
            $datos['ultimo_expulsado'] = null;
            $datos['orden_turnos'] = [];
            $datos['indice_turno'] = 0;
            $datos['votos_decision'] = [];
            $datos['empate_decision'] = false;
            $datos['candidatos_desempate'] = [];
            $datos['resultado_final'] = null;
            $datos['votos'] = [];
            foreach ($datos['jugadores'] as &$j) {
                $j['listo'] = false;
                $j['continuar'] = false;
                $j['eliminado'] = false;
            }
            unset($j);
        }
    }
    return $datos;
}

function leerPartida() {
    if (!file_exists(RUTA_PARTIDA)) return estadoInicial();

    $fp = fopen(RUTA_PARTIDA, 'c+');
    flock($fp, LOCK_EX);
    $contenido = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if (trim($contenido) === '') return estadoInicial();
    $datos = json_decode($contenido, true);
    if (!is_array($datos)) return estadoInicial();

    if (haCaducado($datos) && !empty($datos['jugadores'])) {
        return modificarPartida(fn() => estadoInicial());
    }

    // Expulsamos a cualquiera que lleve más de TIMEOUT_JUGADOR segundos sin ping (en Lobby o jugando)
    $ahora = time();
    $hayDesconectados = false;
    foreach ($datos['jugadores'] as $j) {
        if (isset($j['ultimo_ping']) && ($ahora - $j['ultimo_ping']) > TIMEOUT_JUGADOR) {
            $hayDesconectados = true;
            break;
        }
    }

    if ($hayDesconectados) {
        return modificarPartida(function($d) use ($ahora) {
            foreach ($d['jugadores'] as $j) {
                if (isset($j['ultimo_ping']) && ($ahora - $j['ultimo_ping']) > TIMEOUT_JUGADOR) {
                    $d = expulsarJugador($d, $j['id']);
                }
            }
            return $d;
        });
    }

    return $datos;
}

function modificarPartida(callable $callback) {
    if (!is_dir(__DIR__ . '/../data')) mkdir(__DIR__ . '/../data', 0775, true);
    if (!file_exists(RUTA_PARTIDA)) file_put_contents(RUTA_PARTIDA, json_encode(estadoInicial(), JSON_PRETTY_PRINT));

    $fp = fopen(RUTA_PARTIDA, 'c+');
    flock($fp, LOCK_EX);
    $contenido = stream_get_contents($fp);
    $datos = ($contenido !== false && trim($contenido) !== '')
        ? (json_decode($contenido, true) ?? estadoInicial())
        : estadoInicial();

    if (haCaducado($datos)) {
        $datos = estadoInicial();
    }

    $datos = $callback($datos);
    $datos['ultima_actividad'] = time();

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    return $datos;
}

function iniciarNuevaRonda($datos) {
    $palabras = json_decode(file_get_contents(RUTA_PALABRAS), true);
    $elegida = $palabras[array_rand($palabras)];
    $impostor = $datos['jugadores'][array_rand($datos['jugadores'])];

    foreach ($datos['jugadores'] as &$j) {
        $j['listo'] = false;
        $j['continuar'] = false;
        $j['eliminado'] = false;
    }
    unset($j);

    $datos['palabra_secreta'] = $elegida['palabra'];
    $datos['pista_impostor'] = $elegida['pista'];
    $datos['impostor_id'] = $impostor['id'];
    $datos['ultimo_expulsado'] = null;
    $datos['votos_decision'] = [];
    $datos['empate_decision'] = false;
    $datos['candidatos_desempate'] = [];
    $datos['resultado_final'] = null;
    $datos['votos'] = [];

    generarTurnosVivos($datos);
    $datos['estado'] = 'JUGANDO';
    return $datos;
}

function normalizarTexto($texto) {
    $texto = trim($texto);
    $texto = str_replace(
        ['á', 'é', 'í', 'ó', 'ú', 'ü', 'ñ', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ü', 'Ñ'],
        ['A', 'E', 'I', 'O', 'U', 'U', 'N', 'A', 'E', 'I', 'O', 'U', 'U', 'N'],
        $texto
    );
    return strtoupper($texto);
}