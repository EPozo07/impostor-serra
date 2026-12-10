<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$nombre = trim($input['nombre'] ?? '');

if ($nombre === '') {
    echo json_encode(['ok' => false, 'error' => 'Escribe tu nombre']);
    exit;
}

$nuevoId = uniqid('jug_');

modificarPartida(function($datos) use ($nuevoId, $nombre) {
    $datos['jugadores'][] = [
        'id' => $nuevoId,
        'nombre' => htmlspecialchars(mb_substr($nombre, 0, 18)),
        'listo' => false,
        'quiere_votar' => false,
        'continuar' => false,
        'ultimo_ping' => time()
    ];
    return $datos;
});

echo json_encode(['ok' => true, 'jugador_id' => $nuevoId]);