<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? '';

modificarPartida(function($datos) use ($jugadorId) {
    if ($datos['estado'] !== 'JUGANDO') return $datos;

    foreach ($datos['jugadores'] as &$j) {
        if ($j['id'] === $jugadorId && empty($j['eliminado'])) {
            $j['quiere_votar'] = true;
        }
    }
    unset($j);

    $vivos = array_filter($datos['jugadores'], fn($j) => empty($j['eliminado']));
    $totalVivos = count($vivos);
    $quierenVotar = count(array_filter($vivos, fn($j) => $j['quiere_votar']));

    if ($totalVivos > 0 && $quierenVotar === $totalVivos) {
        $datos['votos'] = [];
        $datos['estado'] = 'VOTACION';
    }

    return $datos;
});

echo json_encode(['ok' => true]);