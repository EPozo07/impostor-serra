<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$votanteId = $input['votante_id'] ?? '';
$votadoId = $input['votado_id'] ?? '';

modificarPartida(function($datos) use ($votanteId, $votadoId) {
    if ($datos['estado'] !== 'VOTACION') return $datos;

    // Filtramos solo los jugadores que siguen vivos
    $vivos = array_filter($datos['jugadores'], fn($j) => empty($j['eliminado']));
    $idsVivos = array_column($vivos, 'id');
    $candidatosValidos = !empty($datos['candidatos_desempate']) ? $datos['candidatos_desempate'] : $idsVivos;

    if (!in_array($votanteId, $idsVivos) || !in_array($votadoId, $candidatosValidos)) {
        return $datos;
    }

    $datos['votos'][$votanteId] = $votadoId;

    // Cuando todos los jugadores vivos han votado
    if (count($datos['votos']) >= count($vivos)) {
        $conteo = array_count_values($datos['votos']);
        $maxVotos = max($conteo);
        $empatados = array_keys($conteo, $maxVotos);

        // Empate: repetimos votación solo entre los empatados
        if (count($empatados) > 1) {
            $datos['candidatos_desempate'] = $empatados;
            $datos['votos'] = [];
            return $datos;
        }

        $masVotadoId = $empatados[0];
        $datos['candidatos_desempate'] = [];

        if ($masVotadoId === $datos['impostor_id']) {
            $datos['estado'] = 'ULTIMA_OPORTUNIDAD';
        } else {
            // Marcamos al inocente votado como eliminado (sin borrarlo del JSON)
            $nombreExpulsado = '';
            foreach ($datos['jugadores'] as &$j) {
                if ($j['id'] === $masVotadoId) {
                    $j['eliminado'] = true;
                    $nombreExpulsado = $j['nombre'];
                }
            }
            unset($j);

            $datos['votos'] = [];
            $vivosRestantes = array_filter($datos['jugadores'], fn($j) => empty($j['eliminado']));

            if (count($vivosRestantes) >= 3) {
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