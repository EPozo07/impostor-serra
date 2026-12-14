<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? '';

modificarPartida(function($datos) use ($jugadorId) {
    if ($datos['estado'] !== 'JUGANDO') return $datos;

    $orden = $datos['orden_turnos'] ?? [];
    $idx = $datos['indice_turno'] ?? 0;

    // Solo puede pasar turno el jugador al que le toca ahora mismo
    if (!isset($orden[$idx]) || $orden[$idx] !== $jugadorId) {
        return $datos;
    }

    $datos['indice_turno'] = $idx + 1;

    // Si ya han hablado todos los jugadores vivos, pasamos a decidir si votar o seguir
    if ($datos['indice_turno'] >= count($orden)) {
        $datos['votos_decision'] = [];
        $datos['empate_decision'] = false;
        $datos['estado'] = 'DECISION_VOTAR';
    }

    return $datos;
});

echo json_encode(['ok' => true]);