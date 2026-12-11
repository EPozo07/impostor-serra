<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? '';
$intento = $input['palabra'] ?? '';

modificarPartida(function($datos) use ($jugadorId, $intento) {
    if ($datos['estado'] !== 'ULTIMA_OPORTUNIDAD' || $jugadorId !== $datos['impostor_id']) {
        return $datos;
    }

    if (normalizarTexto($intento) === normalizarTexto($datos['palabra_secreta'])) {
        $datos['resultado_final'] = 'GANA_IMPOSTOR_PALABRA';
    } else {
        $datos['resultado_final'] = 'GANAN_JUGADORES';
    }
    $datos['estado'] = 'FIN_PARTIDA';
    return $datos;
});

echo json_encode(['ok' => true]);