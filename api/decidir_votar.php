<?php
header('Content-Type: application/json');
require 'gestor_json.php';

$input = json_decode(file_get_contents('php://input'), true);
$jugadorId = $input['jugador_id'] ?? '';
$opcion = $input['opcion'] ?? ''; // 'VOTAR' o 'PASAR'

modificarPartida(function($datos) use ($jugadorId, $opcion) {
    if ($datos['estado'] !== 'DECISION_VOTAR') return $datos;
    if ($opcion !== 'VOTAR' && $opcion !== 'PASAR') return $datos;

    $vivos = array_values(array_filter($datos['jugadores'], fn($j) => empty($j['eliminado'])));
    $idsVivos = array_column($vivos, 'id');

    if (!in_array($jugadorId, $idsVivos)) return $datos;

    $datos['votos_decision'][$jugadorId] = $opcion;

    // Cuando todos los jugadores vivos han decidido
    if (count($datos['votos_decision']) >= count($vivos)) {
        $votosVotar = 0;
        $votosPasar = 0;

        foreach ($datos['votos_decision'] as $v) {
            if ($v === 'VOTAR') $votosVotar++;
            if ($v === 'PASAR') $votosPasar++;
        }

        if ($votosVotar > $votosPasar) {
            // Más del 50% quiere votar -> pasamos a la pantalla de votación de sospechosos
            $datos['votos_decision'] = [];
            $datos['empate_decision'] = false;
            $datos['votos'] = [];
            $datos['candidatos_desempate'] = [];
            $datos['estado'] = 'VOTACION';
        } elseif ($votosPasar > $votosVotar) {
            // Más del 50% quiere pasar -> nueva ronda de turnos al azar con la misma palabra
            $datos['votos_decision'] = [];
            $datos['empate_decision'] = false;
            $datos['ultimo_expulsado'] = null;
            generarTurnosVivos($datos);
            $datos['estado'] = 'JUGANDO';
        } else {
            // Empate exacto (50% vs 50%) -> repetimos esta votación avisando del empate
            $datos['votos_decision'] = [];
            $datos['empate_decision'] = true;
        }
    }

    return $datos;
});

echo json_encode(['ok' => true]);