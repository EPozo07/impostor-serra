<?php
// Rutas absolutas hacia los archivos JSON
define('RUTA_PARTIDA', __DIR__ . '/../data/partida.json');
define('RUTA_PALABRAS', __DIR__ . '/../data/palabras.json');

// Devuelve la estructura vacía de una sala nueva
function estadoInicial() {
    return [
        "estado" => "LOBBY", // Posibles: LOBBY, JUGANDO, VOTACION, ULTIMA_OPORTUNIDAD, FIN_PARTIDA
        "palabra_secreta" => null,
        "pista_impostor" => null,
        "impostor_id" => null,
        "resultado_final" => null,
        "jugadores" => [],
        "votos" => []
    ];
}

// Lee el JSON de forma segura (para estado.php)
function leerPartida() {
    if (!file_exists(RUTA_PARTIDA)) {
        return estadoInicial();
    }
    $fp = fopen(RUTA_PARTIDA, 'r');
    flock($fp, LOCK_SH); // Bloqueo compartido: deja leer a varios a la vez, pero no escribir
    $contenido = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return json_decode($contenido, true) ?? estadoInicial();
}

// Modifica el JSON de forma exclusiva (para cuando alguien pulsa un botón)
function modificarPartida(callable $callback) {
    if (!is_dir(__DIR__ . '/../data')) {
        mkdir(__DIR__ . '/../data', 0775, true);
    }
    if (!file_exists(RUTA_PARTIDA)) {
        file_put_contents(RUTA_PARTIDA, json_encode(estadoInicial(), JSON_PRETTY_PRINT));
    }
    $fp = fopen(RUTA_PARTIDA, 'c+');
    flock($fp, LOCK_EX); // Bloqueo exclusivo: nadie más entra hasta que termine este turno
    $contenido = stream_get_contents($fp);
    $datos = json_decode($contenido, true) ?? estadoInicial();

    // Ejecuta los cambios que le pase cada archivo PHP
    $datos = $callback($datos);

    // Borra el contenido viejo y escribe el nuevo JSON limpio
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $datos;
}

// Sortea impostor y palabra nueva, y reinicia los botones de todos los jugadores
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

// Quita tildes y pasa a mayúsculas para que el impostor no pierda por un acento (la usará Persona 5)
function normalizarTexto($texto) {
    $texto = trim($texto);
    $texto = str_replace(
        ['á', 'é', 'í', 'ó', 'ú', 'ü', 'ñ', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ü', 'Ñ'],
        ['A', 'E', 'I', 'O', 'U', 'U', 'N', 'A', 'E', 'I', 'O', 'U', 'U', 'N'],
        $texto
    );
    return strtoupper($texto);
}
