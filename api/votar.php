<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$votanteId = $input['votante_id'] ?? '';
$votadoId = $input['votado_id'] ?? '';

modificarPartida(function($datos) use ($votanteId, $votadoId) {
    if ($datos['estado'] !== 'VOTACION') return $datos;

    $idsVivos = array_column($datos['jugadores'], 'id');
    // Si estamos en desempate, solo se puede votar a los que empataron
    $candidatosValidos = !empty($datos['candidatos_desempate']) ? $datos['candidatos_desempate'] : $idsVivos;

    if (!in_array($votanteId, $idsVivos) || !in_array($votadoId, $candidatosValidos)) {
        return $datos;
    }

    $datos['votos'][$votanteId] = $votadoId;

    // Cuando todos los jugadores vivos han votado
    if (count($datos['votos']) >= count($datos['jugadores'])) {
        $conteo = array_count_values($datos['votos']);
        $maxVotos = max($conteo);

        // Sacamos todos los IDs que hayan alcanzado el máximo de votos
        $empatados = array_keys($conteo, $maxVotos);

        // CASO A: Hay empate (2 o más jugadores con el mismo máximo de votos)
        if (count($empatados) > 1) {
            $datos['candidatos_desempate'] = $empatados;
            $datos['votos'] = [];
            return $datos;
        }

        // CASO B: Hay un único ganador de la votación
        $masVotadoId = $empatados[0];
        $datos['candidatos_desempate'] = [];

        if ($masVotadoId === $datos['impostor_id']) {
            $datos['estado'] = 'ULTIMA_OPORTUNIDAD';
        } else {
            $nombreExpulsado = '';
            foreach ($datos['jugadores'] as $j) {
                if ($j['id'] === $masVotadoId) {
                    $nombreExpulsado = $j['nombre'];
                    break;
                }
            }

            $datos['jugadores'] = array_values(array_filter(
                $datos['jugadores'],
                fn($j) => $j['id'] !== $masVotadoId
            ));
            $datos['votos'] = [];

            if (count($datos['jugadores']) >= 3) {
                foreach ($datos['jugadores'] as &$j) {
                    $j['quiere_votar'] = false;
                }
                unset($j);

                $datos['ultimo_expulsado'] = $nombreExpulsado;
                $datos['estado'] = 'JUGANDO';
            } else {
                $datos['ultimo_expulsado'] = null;
                $datos['resultado_final'] = 'GANA_IMPOSTOR_INOCENTE_VOTADO';
                $datos['estado'] = 'FIN_PARTIDA';
            }
        }
    }

    return $datos;
});

echo json_encode(['ok' => true]);