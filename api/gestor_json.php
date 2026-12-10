<?php
define('RUTA_PARTIDA', __DIR__ . '/../data/partida.json');
define('RUTA_PALABRAS', __DIR__ . '/../data/palabras.json');
define('TIEMPO_CADUCIDAD', 900); // 15 min sala inactiva
define('TIMEOUT_JUGADOR', 8);    // 8 seg sin conexión = se ha ido

function estadoInicial() {
    return [
        "ultima_actividad" => time(),
        "estado" => "LOBBY",
        "palabra_secreta" => null,
        "pista_impostor" => null,
        "impostor_id" => null,
        "resultado_final" => null,
        "jugadores" => [],
        "votos" => []
    ];
}

function haCaducado($datos) {
    if (!isset($datos['ultima_actividad'])) return true;
    return (time() - $datos['ultima_actividad']) > TIEMPO_CADUCIDAD;
}

// Elimina a un jugador y comprueba si la partida puede seguir o vuelve a LOBBY
function expulsarJugador($datos, $jugadorId) {
    $datos['jugadores'] = array_values(array_filter(
        $datos['jugadores'],
        fn($j) => $j['id'] !== $jugadorId
    ));
    unset($datos['votos'][$jugadorId]);

    // Si estaba en mitad de una partida y quedan menos de 3 o se fue el impostor, volvemos a LOBBY
    if ($datos['estado'] !== 'LOBBY') {
        if (count($datos['jugadores']) < 3 || $jugadorId === $datos['impostor_id']) {
            $datos['estado'] = 'LOBBY';
            $datos['palabra_secreta'] = null;
            $datos['pista_impostor'] = null;
            $datos['impostor_id'] = null;
            $datos['resultado_final'] = null;
            $datos['votos'] = [];
            foreach ($datos['jugadores'] as &$j) {
                $j['listo'] = false;
                $j['quiere_votar'] = false;
                $j['continuar'] = false;
            }
            unset($j);
        }
    }
    return $datos;
}

function leerPartida() {
    if (!file_exists(RUTA_PARTIDA)) return estadoInicial();

    $fp = fopen(RUTA_PARTIDA, 'r');
    flock($fp, LOCK_SH);
    $contenido = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    $datos = json_decode($contenido, true) ?? estadoInicial();

    if (haCaducado($datos) && !empty($datos['jugadores'])) {
        return modificarPartida(fn() => estadoInicial());
    }

    // Comprobar si algún jugador lleva más de 8 segundos sin hacer polling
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
    $datos = json_decode(stream_get_contents($fp), true) ?? estadoInicial();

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
        $j['quiere_votar'] = false;
        $j['continuar'] = false;
    }
    unset($j);

    $datos['palabra_secreta'] = $elegida['palabra'];
    $datos['pista_impostor'] = $elegida['pista'];
    $datos['impostor_id'] = $impostor['id'];
    $datos['resultado_final'] = null;
    $datos['votos'] = [];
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