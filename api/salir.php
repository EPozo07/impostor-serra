<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? ($_GET['jugador_id'] ?? '');

if ($jugadorId !== '') {
    modificarPartida(function($datos) use ($jugadorId) {
        return expulsarJugador($datos, $jugadorId);
    });
}

echo json_encode(['ok' => true]);