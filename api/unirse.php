<?php
header('Content-Type: application/json');
require 'gestor_json.php';

// Recibimos el nombre enviado por JS en formato JSON
$input = json_decode(file_get_contents('php://input'), true);
$nombre = trim($input['nombre'] ?? '');

if ($nombre === '') {
    echo json_encode(['ok' => false, 'error' => 'Escribe tu nombre']);
    exit;
}

// Generamos un ID único para este móvil (ej: jug_674e21a)
$nuevoId = uniqid('jug_');

modificarPartida(function($datos) use ($nuevoId, $nombre) {
    $datos['jugadores'][] = [
        'id' => $nuevoId,
        'nombre' => htmlspecialchars(mb_substr($nombre, 0, 20)), // Evita inyección HTML y limita a 20 letras
        'listo' => false,
        'quiere_votar' => false,
        'continuar' => false
    ];
    return $datos;
});

echo json_encode(['ok' => true, 'jugador_id' => $nuevoId]);
