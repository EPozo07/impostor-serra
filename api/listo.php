<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? '';

modificarPartida(function($datos) use ($jugadorId) {
    foreach ($datos['jugadores'] as &$j) {
        if ($j['id'] === $jugadorId) {
            $j['listo'] = true;
        }
    }
    unset($j);

    $total = count($datos['jugadores']);
    $listos = count(array_filter($datos['jugadores'], fn($j) => $j['listo']));

    // Mínimo 3 jugadores y todos con listo = true
    if ($total >= 3 && $listos === $total && $datos['estado'] === 'LOBBY') {
        $datos = iniciarNuevaRonda($datos);
    }
    return $datos;
});

echo json_encode(['ok' => true]);
