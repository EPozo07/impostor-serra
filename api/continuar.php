<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? '';

modificarPartida(function($datos) use ($jugadorId) {
    if ($datos['estado'] !== 'FIN_PARTIDA') {
        return $datos;
    }

    foreach ($datos['jugadores'] as &$j) {
        if ($j['id'] === $jugadorId) {
            $j['continuar'] = true;
        }
    }
    unset($j);

    $total = count($datos['jugadores']);
    $quierenSeguir = count(array_filter($datos['jugadores'], fn($j) => $j['continuar']));

    // Al pulsar todos "Continuar", arranca la siguiente ronda automáticamente
    if ($total >= 3 && $quierenSeguir === $total) {
        $datos = iniciarNuevaRonda($datos);
    }

    return $datos;
});

echo json_encode(['ok' => true]);