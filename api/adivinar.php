<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$votanteId = $input['votante_id'] ?? '';
$votadoId  = $input['votado_id'] ?? '';

modificarPartida(function($datos) use ($votanteId, $votadoId) {
    if ($datos['estado'] !== 'VOTACION') {
        return $datos;
    }

    // Comprobamos que tanto quien vota como el votado existen en la partida
    $ids = array_column($datos['jugadores'], 'id');
    if (!in_array($votanteId, $ids) || !in_array($votadoId, $ids)) {
        return $datos;
    }

    // Guardamos el voto (al usar $votanteId como clave, evita votar dos veces)
    $datos['votos'][$votanteId] = $votadoId;

    // Cuando han votado todos los jugadores, hacemos el recuento
    if (count($datos['votos']) >= count($datos['jugadores'])) {
        $conteo = array_count_values($datos['votos']); // Cuenta votos por ID
        arsort($conteo);                                // Ordena de mayor a menor
        $masVotadoId = array_key_first($conteo);        // ID con más votos

        if ($masVotadoId === $datos['impostor_id']) {
            // Han cazado al impostor: última oportunidad para adivinar la palabra
            $datos['estado'] = 'ULTIMA_OPORTUNIDAD';
        } else {
            // Han fallado o empatado: gana el impostor
            $datos['resultado_final'] = 'GANA_IMPOSTOR_INOCENTE_VOTADO';
            $datos['estado'] = 'FIN_PARTIDA';
        }
    }

    return $datos;
});

echo json_encode(['ok' => true]);