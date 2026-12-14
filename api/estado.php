<?php
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require 'gestor_json.php';

$jugadorId = $_GET['jugador_id'] ?? '';
$datos = leerPartida();

$registrado = false;
foreach ($datos['jugadores'] as $j) {
    if ($j['id'] === $jugadorId) {
        $registrado = true;
        break;
    }
}

if ($registrado) {
    $datos = modificarPartida(function($d) use ($jugadorId) {
        foreach ($d['jugadores'] as &$j) {
            if ($j['id'] === $jugadorId) {
                $j['ultimo_ping'] = time();
            }
        }
        unset($j);
        return $d;
    });
}

$esImpostor = ($jugadorId !== '' && $jugadorId === $datos['impostor_id']);

// Calculamos a quién le toca hablar ahora
$orden = $datos['orden_turnos'] ?? [];
$idx = $datos['indice_turno'] ?? 0;
$turnoActualId = $orden[$idx] ?? null;
$turnoActualNombre = '';

if ($turnoActualId) {
    foreach ($datos['jugadores'] as $j) {
        if ($j['id'] === $turnoActualId) {
            $turnoActualNombre = $j['nombre'];
            break;
        }
    }
}

$nombreImpostor = null;
if ($datos['estado'] === 'FIN_PARTIDA' && !empty($datos['impostor_id'])) {
    foreach ($datos['jugadores'] as $j) {
        if ($j['id'] === $datos['impostor_id']) {
            $nombreImpostor = $j['nombre'];
            break;
        }
    }
}

echo json_encode([
    'registrado' => $registrado,
    'estado' => $datos['estado'],
    'es_impostor' => $esImpostor,
    'palabra' => $esImpostor ? null : $datos['palabra_secreta'],
    'pista' => $esImpostor ? $datos['pista_impostor'] : null,
    'nombre_impostor' => $nombreImpostor,
    'palabra_final' => ($datos['estado'] === 'FIN_PARTIDA') ? $datos['palabra_secreta'] : null,
    'ultimo_expulsado' => $datos['ultimo_expulsado'] ?? null,
    'turno_actual_id' => $turnoActualId,
    'turno_actual_nombre' => $turnoActualNombre,
    'turno_numero' => $idx + 1,
    'total_turnos' => count($orden),
    'total_votos_decision' => count($datos['votos_decision'] ?? []),
    'ya_decidi' => isset($datos['votos_decision'][$jugadorId]),
    'empate_decision' => !empty($datos['empate_decision']),
    'candidatos_desempate' => $datos['candidatos_desempate'] ?? [],
    'resultado_final' => $datos['resultado_final'],
    'jugadores' => $datos['jugadores'],
    'total_votos' => count($datos['votos']),
    'ya_vote' => isset($datos['votos'][$jugadorId])
], JSON_UNESCAPED_UNICODE);