<?php
header('Content-Type: application/json');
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

echo json_encode([
    'registrado' => $registrado,
    'estado' => $datos['estado'],
    'es_impostor' => $esImpostor,
    'palabra' => $esImpostor ? null : $datos['palabra_secreta'],
    'pista' => $esImpostor ? $datos['pista_impostor'] : null,
    'ultimo_expulsado' => $datos['ultimo_expulsado'] ?? null,
    'candidatos_desempate' => $datos['candidatos_desempate'] ?? [],
    'resultado_final' => $datos['resultado_final'],
    'jugadores' => $datos['jugadores'],
    'total_votos' => count($datos['votos']),
    'ya_vote' => isset($datos['votos'][$jugadorId])
], JSON_UNESCAPED_UNICODE);