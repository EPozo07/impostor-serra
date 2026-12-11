<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$nombre = trim($input['nombre'] ?? '');

if ($nombre === '') {
    echo json_encode(['ok' => false, 'error' => 'Escribe tu nombre para entrar.']);
    exit;
}

$nuevoId = uniqid('jug_');
$permitido = false;

modificarPartida(function($datos) use ($nuevoId, $nombre, &$permitido) {
    if ($datos['estado'] !== 'LOBBY' && $datos['estado'] !== 'FIN_PARTIDA') {
        $permitido = false;
        return $datos;
    }

    $permitido = true;
    $datos['jugadores'][] = [
        'id' => $nuevoId,
        'nombre' => htmlspecialchars(mb_substr($nombre, 0, 18)),
        'listo' => false,
        'quiere_votar' => false,
        'continuar' => false,
        'eliminado' => false,
        'ultimo_ping' => time()
    ];
    return $datos;
});

if (!$permitido) {
    echo json_encode([
        'ok' => false,
        'error' => '⛔ No puedes entrar: hay una partida en curso. Espera a que termine.'
    ]);
    exit;
}

echo json_encode(['ok' => true, 'jugador_id' => $nuevoId]);