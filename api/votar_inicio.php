<?php
header('Content-Type: application/json');
require 'gestor_json.php';

// Leemos el JSON que manda JavaScript (fetch)
$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? '';

modificarPartida(function($datos) use ($jugadorId) {
    // Solo tiene sentido si estamos jugando
    if ($datos['estado'] !== 'JUGANDO') {
        return $datos;
    }

    // Buscamos al jugador y marcamos que quiere votar
    foreach ($datos['jugadores'] as &$j) {
        if ($j['id'] === $jugadorId) {
            $j['quiere_votar'] = true;
        }
    }
    unset($j); // Rompemos la referencia del foreach por seguridad

    // Comprobamos si todos han pulsado el botón
    $total = count($datos['jugadores']);
    $quierenVotar = count(array_filter($datos['jugadores'], fn($j) => $j['quiere_votar']));

    if ($total > 0 && $quierenVotar === $total) {
        $datos['votos'] = [];
        $datos['estado'] = 'VOTACION';
    }

    return $datos;
});

echo json_encode(['ok' => true]);